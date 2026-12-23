<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class SpreadsheetImportService
{
    public const ALLOWED_EXTENSIONS = ['csv', 'xls', 'xlsx'];

    /**
     * Detect file format safely based on extension and PhpSpreadsheet content inspection
     */
    public function detectFormat(string $fullPath, string $originalFilename): string
    {
        $ext = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidArgumentException("Unsupported file extension '.{$ext}'. Allowed formats: CSV, XLS, XLSX.");
        }

        // Verify actual file content isn't empty or an executable/HTML disguise
        $size = @filesize($fullPath);
        if (!$size || $size === 0) {
            throw new InvalidArgumentException('Uploaded spreadsheet file is empty.');
        }

        // Reject files starting with HTML/PHP tags or binary executables
        $head = file_get_contents($fullPath, false, null, 0, 512);
        if ($head !== false) {
            $trimmedHead = ltrim($head);
            if (preg_match('/^(<\?php|<!DOCTYPE\s+html|<html|<script|MZ\x90\x00)/i', $trimmedHead)) {
                throw new InvalidArgumentException('Invalid or potentially unsafe file content detected.');
            }
        }

        if ($ext === 'xlsx') {
            // Verify ZIP magic bytes PK\x03\x04 for OOXML
            if (substr((string)$head, 0, 2) !== 'PK') {
                throw new InvalidArgumentException('File has .xlsx extension but is not a valid Excel workbook.');
            }
        } elseif ($ext === 'xls') {
            // Verify OLE2 Compound Binary File signature D0 CF 11 E0 (or valid XML SpreadsheetML)
            $oleSig = "\xD0\xCF\x11\xE0";
            if (substr((string)$head, 0, 4) !== $oleSig && !str_contains((string)$head, 'Workbook')) {
                throw new InvalidArgumentException('File has .xls extension but is not a valid Excel 97-2003 workbook.');
            }
        }

        return $ext;
    }

    /**
     * Load workbook safely in read-data-only mode (never evaluates formulas or macros)
     */
    public function loadSpreadsheet(string $fullPath, string $format): Spreadsheet
    {
        $previousBinder = Cell::getValueBinder();
        try {
            if ($format === 'csv') {
                // Keep exact strings in CSV so phone numbers (+1555... or leading zeros 0300...) are never cast to floats!
                Cell::setValueBinder(new StringValueBinder());
                $reader = new CsvReader();
                $reader->setReadDataOnly(true);
                $reader->setReadEmptyCells(false);
                // Detect delimiter automatically (, ; or tab)
                $fh = fopen($fullPath, 'r');
                $firstLine = $fh ? (fgets($fh) ?: '') : '';
                if ($fh) {
                    fclose($fh);
                }
                if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
                    $reader->setDelimiter(';');
                } elseif (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
                    $reader->setDelimiter("\t");
                }
                return $reader->load($fullPath);
            }

            $readerType = $format === 'xlsx' ? 'Xlsx' : 'Xls';
            $reader = IOFactory::createReader($readerType);
            // Keep number formatting metadata so leading-zero phone formats are preserved as text without evaluating formulas
            $reader->setReadDataOnly(false);
            $reader->setReadEmptyCells(false);

            return $reader->load($fullPath);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('Failed to parse spreadsheet file. The file may be corrupted or password-protected: ' . $e->getMessage());
        } finally {
            Cell::setValueBinder($previousBinder ?? new DefaultValueBinder());
        }
    }

    /**
     * Get list of worksheet names from file
     */
    public function getSheetNames(string $fullPath, string $format): array
    {
        if ($format === 'csv') {
            return ['CSV Data'];
        }

        try {
            $readerType = $format === 'xlsx' ? 'Xlsx' : 'Xls';
            $reader = IOFactory::createReader($readerType);
            $reader->setReadDataOnly(true);
            $sheets = $reader->listWorksheetNames($fullPath);
            return !empty($sheets) ? $sheets : ['Sheet1'];
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('Unable to inspect worksheets in this Excel file: ' . $e->getMessage());
        }
    }

    /**
     * Extract headers and sanitized raw rows from a specific sheet without evaluating formulas
     *
     * @return array{headers: array<int, string>, rows: array<int, array<string, string>>, total_rows: int}
     */
    public function parseSheet(string $fullPath, string $format, ?string $sheetName = null, ?int $maxRows = null): array
    {
        $spreadsheet = $this->loadSpreadsheet($fullPath, $format);

        if ($format !== 'csv' && $sheetName && $spreadsheet->sheetNameExists($sheetName)) {
            $worksheet = $spreadsheet->getSheetByName($sheetName);
        } else {
            $worksheet = $spreadsheet->getActiveSheet();
        }

        // Extract rows cell-by-cell without evaluating formulas while preserving phone numbers as text (leading zeros & '+' prefixes)
        $highestRow = $worksheet->getHighestDataRow();
        $highestColumnIndex = Coordinate::columnIndexFromString($worksheet->getHighestDataColumn());
        $rawArray = [];

        for ($r = 1; $r <= $highestRow; $r++) {
            $rowValues = [];
            for ($c = 1; $c <= $highestColumnIndex; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $cell = $worksheet->getCell($colLetter . $r);
                $rowValues[] = $this->extractCellAsSafeText($cell, $format);
            }
            $rawArray[] = $rowValues;
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        if (empty($rawArray)) {
            throw new InvalidArgumentException('Selected worksheet is empty.');
        }

        // Find the first non-empty row as header
        $headerRowIndex = null;
        $headers = [];
        foreach ($rawArray as $idx => $row) {
            $nonEmpty = array_filter($row, fn($v) => trim((string)$v) !== '');
            if (!empty($nonEmpty)) {
                $headerRowIndex = $idx;
                foreach ($row as $colIdx => $cellVal) {
                    $cleanHeader = $this->cleanHeader((string)$cellVal, $colIdx);
                    if ($cleanHeader !== '') {
                        $headers[$colIdx] = $cleanHeader;
                    }
                }
                break;
            }
        }

        if ($headerRowIndex === null || empty($headers)) {
            throw new InvalidArgumentException('No header row found in the selected worksheet.');
        }

        // Deduplicate identical header names safely
        $seen = [];
        foreach ($headers as $colIdx => $name) {
            $key = $name;
            if (isset($seen[$key])) {
                $seen[$key]++;
                $headers[$colIdx] = $name . ' (' . $seen[$key] . ')';
            } else {
                $seen[$key] = 1;
            }
        }

        $rows = [];
        $totalRows = 0;

        for ($i = $headerRowIndex + 1; $i < count($rawArray); $i++) {
            $rawRow = $rawArray[$i];
            $assoc = [];
            $hasAnyValue = false;

            foreach ($headers as $colIdx => $headerName) {
                $val = $rawRow[$colIdx] ?? '';
                $sanitized = $this->sanitizeCellValue($val);
                if ($sanitized !== '') {
                    $hasAnyValue = true;
                }
                $assoc[$headerName] = $sanitized;
            }

            if (!$hasAnyValue) {
                continue;
            }

            $totalRows++;
            if ($maxRows === null || count($rows) < $maxRows) {
                $assoc['__row_number'] = $i + 1; // 1-based spreadsheet row index
                $rows[] = $assoc;
            }
        }

        return [
            'headers' => array_values($headers),
            'rows' => $rows,
            'total_rows' => $totalRows,
        ];
    }

    /**
     * Clean header text (remove UTF-8 BOM and control characters)
     */
    protected function cleanHeader(string $header, int $colIdx): string
    {
        // Strip UTF-8 BOM
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header);
        $header = preg_replace('/[\x00-\x1F\x7F]/u', '', $header);
        $header = trim($header);
        return $this->sanitizeFormulaText($header);
    }

    /**
     * Sanitize spreadsheet cell value against Formula / CSV Injection without corrupting phone numbers
     */
    public function sanitizeCellValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        // Handle Excel numeric phone numbers cleanly (avoid scientific notation where possible)
        if (is_float($value) && floor($value) == $value && abs($value) >= 1e9) {
            $str = number_format($value, 0, '', '');
        } else {
            $str = (string)$value;
        }

        // Remove NULL bytes and non-printable control chars (keep normal spaces)
        $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $str);
        $str = trim($str);

        if ($str === '') {
            return '';
        }

        return $this->sanitizeFormulaText($str);
    }

    /**
     * Neutralize spreadsheet formula payloads (=CMD, =SUM, @SUM, +CMD, -1+1) while keeping valid international phone numbers (+1 555...)
     */
    public function sanitizeFormulaText(string $value): string
    {
        if ($value === '') {
            return '';
        }

        // Check for valid international phone format like "+1 (555) 123-4567" or "+447700900077"
        if (preg_match('/^\+[\d\s\-\(\)\.]{5,25}$/', $value)) {
            return $value;
        }

        // Strip leading formula execution characters: =, @, or dangerous +/- formulas (e.g. +cmd|, =HYPERLINK, -2+3)
        if (preg_match('/^[=@]/', $value)) {
            $value = ltrim($value, "=@ \t\r\n");
        } elseif (preg_match('/^[\+\-]/', $value)) {
            // If it starts with + or - followed by letters, pipes, parens, quotes, or math expressions -> strip!
            if (preg_match('/^[\+\-]\s*([a-zA-Z]|[\d\.]+[\+\-\*\/]|[\(\|!])/', $value)) {
                $value = ltrim($value, "+- \t\r\n");
            }
        }

        // Also guard against embedded DDE commands
        $value = str_ireplace(['cmd|', 'powershell|', 'DDE(', 'HYPERLINK('], '', $value);

        return trim($value);
    }

    /**
     * Escape a cell value safely when exporting CSV files (prevents Excel formula execution on download)
     */
    public static function escapeForCsvExport(?string $value): string
    {
        $val = (string)$value;
        if ($val === '') {
            return '';
        }

        if (preg_match('/^[=\+\-@\t\r]/', $val)) {
            return "'" . $val;
        }

        return $val;
    }

    /**
     * Extract a single spreadsheet cell as text without evaluating formulas,
     * preserving leading zeros (via text cells or zero-padded Excel number formats) and '+' prefixes.
     */
    protected function extractCellAsSafeText(Cell $cell, string $format): mixed
    {
        $dataType = $cell->getDataType();
        $rawValue = $cell->getValue();

        if ($rawValue === null || $rawValue === '') {
            return '';
        }

        // Never evaluate formulas; return raw formula string for downstream neutralization
        if ($dataType === DataType::TYPE_FORMULA) {
            return (string) $rawValue;
        }

        // Preserve string / rich text cells verbatim
        if ($dataType === DataType::TYPE_STRING || $dataType === DataType::TYPE_INLINE) {
            return (string) $rawValue;
        }

        // For numeric cells in Excel (XLS/XLSX), check custom zero-padded formats (e.g., 00000000000 or +00 000...)
        if ($format !== 'csv' && $dataType === DataType::TYPE_NUMERIC && is_numeric($rawValue)) {
            $formatCode = (string) $cell->getStyle()->getNumberFormat()->getFormatCode();
            if ($formatCode !== '' && strtoupper($formatCode) !== 'GENERAL' && preg_match('/^[\+\(\s\-]*0{4,}/', $formatCode)) {
                return (string) $cell->getFormattedValue();
            }
            if (is_float($rawValue) && floor($rawValue) == $rawValue) {
                return number_format($rawValue, 0, '', '');
            }
            return (string) $rawValue;
        }

        return (string) $rawValue;
    }

    /**
     * Auto-detect best Day-Shift column mappings from spreadsheet headers.
     * Compulsory: Company Name, Contact Number, Lead Name
     * Optional: Designation, Birthday, Email Address (+ Website, City, Area, Country, Industry, Source, Service, Notes)
     */
    public function autoDetectMapping(array $headers): array
    {
        $patterns = [
            'col_business_name' => ['company name', 'business name', 'bussiness name', 'company', 'business', 'organization', 'account', 'firm', 'client company', 'store'],
            'col_phone' => ['contact number', 'phone no.', 'phone no', 'phone number', 'mobile number', 'business number', 'whatsapp number', 'phone', 'mobile', 'tel', 'cell', 'whatsapp', 'number'],
            'col_client_name' => ['lead name', 'contact person', 'client name', 'person name', 'full name', 'decision maker', 'contact name', 'owner', 'person', 'name'],
            'col_designation' => ['designation', 'job title', 'title', 'position', 'role', 'post'],
            'col_birthday' => ['birthday', 'birth date', 'date of birth', 'dob', 'bday'],
            'col_email' => ['email address', 'e-mail address', 'email', 'e-mail', 'mail'],
            'col_source_of_lead' => ['lead source', 'source of lead', 'ad source', 'channel', 'source'],
            'col_service' => ['service', 'interested service', 'product', 'package'],
            'col_website' => ['website link', 'website', 'url', 'web', 'domain', 'site'],
            'col_city' => ['city', 'town', 'municipality'],
            'col_location' => ['area', 'location', 'neighborhood', 'district', 'zone', 'address', 'street', 'office'],
            'col_industry' => ['campaign/category', 'campaign', 'category', 'industry', 'sector', 'niche', 'vertical'],
            'col_country' => ['country', 'nation', 'region'],
            'col_notes' => ['notes', 'comment', 'remark', 'description'],
        ];

        $mapping = [];
        $usedHeaders = [];

        foreach ($patterns as $field => $keywords) {
            foreach ($headers as $header) {
                if (in_array($header, $usedHeaders, true)) {
                    continue;
                }
                $lower = strtolower(trim($header));
                foreach ($keywords as $kw) {
                    if ($lower === $kw || str_contains($lower, $kw)) {
                        if ($field === 'col_business_name' && (str_contains($lower, 'number') || str_contains($lower, 'phone') || str_contains($lower, 'mobile') || str_contains($lower, 'tel'))) {
                            continue;
                        }
                        if ($field === 'col_client_name' && (str_contains($lower, 'business') || str_contains($lower, 'bussiness') || str_contains($lower, 'company') || str_contains($lower, 'number') || str_contains($lower, 'phone'))) {
                            continue;
                        }
                        if ($field === 'col_phone' && str_contains($lower, 'contact person')) {
                            continue;
                        }
                        $mapping[$field] = $header;
                        $usedHeaders[] = $header;
                        break 2;
                    }
                }
            }
        }

        return $mapping;
    }

    /**
     * Safely parse birthday date values from CSV strings or Excel serial date numbers.
     */
    public function parseDateValue(?string $raw): ?string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return null;
        }

        // Excel serial date (e.g. 34521 -> 1994-07-06)
        if (is_numeric($val) && (float) $val > 1000 && (float) $val < 90000) {
            try {
                $dt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $val);
                return $dt->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }
        }

        try {
            return \Carbon\Carbon::parse($val)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
