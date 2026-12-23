<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\LeadImportRow;
use App\Models\User;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\DncService;
use App\Services\GamificationService;
use App\Services\LeadOwnershipService;
use App\Services\NormalizationService;
use App\Services\NotInterestedService;
use App\Services\SpreadsheetImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadImportController extends ApiController
{
    public function __construct(
        protected DncService $dncService,
        protected AlreadyClientService $alreadyClientService,
        protected NotInterestedService $notInterestedService,
        protected LeadOwnershipService $ownershipService,
        protected SpreadsheetImportService $spreadsheetService
    ) {}

    /**
     * List import batches (Bookers see own batches, Admin sees all).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $query = LeadImportBatch::with('user:id,name,email')->orderByDesc('created_at');

        if (!$user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        $perPage = min(100, max(5, (int) $request->integer('per_page', 12)));
        $batches = $query->paginate($perPage);

        return $this->paginated($batches, null, 'Import batches retrieved.', [
            'options' => [
                'allowed_extensions' => SpreadsheetImportService::ALLOWED_EXTENSIONS,
                'source_of_lead_options' => Lead::SOURCE_OF_LEAD_OPTIONS,
                'source_of_person_options' => Lead::SOURCE_OF_PERSON_OPTIONS,
            ],
        ]);
    }

    /**
     * Direct 1-click CSV/XLS/XLSX import with auto-detected columns.
     */
    public function directImport(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $fileKey = $request->hasFile('import_file') ? 'import_file' : 'csv_file';

        $validated = $request->validate([
            $fileKey => ['required', 'file', 'max:15360'],
            'source_of_lead' => ['required', 'string', 'in:' . implode(',', Lead::SOURCE_OF_LEAD_OPTIONS)],
            'source_of_person' => ['required', 'string', 'in:' . implode(',', Lead::SOURCE_OF_PERSON_OPTIONS)],
        ]);

        $file = $request->file($fileKey);
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, SpreadsheetImportService::ALLOWED_EXTENSIONS, true)) {
            return $this->fail("Unsupported file format '.{$ext}'. Please upload a .csv, .xls, or .xlsx file.", 422);
        }

        $path = $file->store('temp_imports');
        $fullPath = Storage::path($path);

        try {
            $format = $this->spreadsheetService->detectFormat($fullPath, $originalName);
            $sheets = $this->spreadsheetService->getSheetNames($fullPath, $format);

            $selectedSheet = null;
            $parsed = null;
            $mapping = [];
            $firstParsedError = null;

            foreach ($sheets as $sheetName) {
                try {
                    $candidate = $this->spreadsheetService->parseSheet($fullPath, $format, $sheetName, null);
                    $candidateMapping = $this->spreadsheetService->autoDetectMapping($candidate['headers']);
                    if (!empty($candidateMapping['col_business_name']) && !empty($candidateMapping['col_phone'])) {
                        $selectedSheet = $sheetName;
                        $parsed = $candidate;
                        $mapping = $candidateMapping;
                        break;
                    }
                    if ($parsed === null) {
                        $selectedSheet = $sheetName;
                        $parsed = $candidate;
                        $mapping = $candidateMapping;
                    }
                } catch (\Throwable $sheetEx) {
                    $firstParsedError ??= $sheetEx->getMessage();
                }
            }

            if ($parsed === null) {
                throw new \RuntimeException($firstParsedError ?: 'No readable rows found in the uploaded spreadsheet.');
            }

            if (empty($mapping['col_business_name']) || empty($mapping['col_phone'])) {
                $missingCols = [];
                if (empty($mapping['col_business_name'])) {
                    $missingCols[] = 'Business Name';
                }
                if (empty($mapping['col_phone'])) {
                    $missingCols[] = 'Phone Number';
                }
                throw new \RuntimeException('Missing required column(s): ' . implode(' and ', $missingCols) . '. Please include headers named Business Name and Phone Number.');
            }
        } catch (\Throwable $e) {
            Storage::delete($path);
            return $this->fail($e->getMessage(), 422);
        }

        $batch = $this->executeImport(
            $user,
            $parsed['rows'],
            $mapping,
            $originalName,
            $format,
            $selectedSheet,
            $validated['source_of_lead'],
            $validated['source_of_person']
        );

        Storage::delete($path);

        return $this->created([
            'batch' => $batch->fresh(),
        ], strtoupper($format) . " Import completed: {$batch->imported_rows} imported, {$batch->duplicate_rows} duplicate, {$batch->error_rows} invalid.");
    }

    /**
     * Stateless Step 1 of multi-sheet import: upload spreadsheet and get an `import_token` + preview rows.
     */
    public function preview(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $fileKey = $request->hasFile('import_file') ? 'import_file' : 'csv_file';

        $request->validate([
            $fileKey => ['required', 'file', 'max:15360'],
            'source_of_lead' => ['nullable', 'string', 'in:' . implode(',', Lead::SOURCE_OF_LEAD_OPTIONS)],
            'source_of_person' => ['nullable', 'string', 'in:' . implode(',', Lead::SOURCE_OF_PERSON_OPTIONS)],
        ]);

        $file = $request->file($fileKey);
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, SpreadsheetImportService::ALLOWED_EXTENSIONS, true)) {
            return $this->fail("Unsupported file format '.{$ext}'. Please upload a .csv, .xls, or .xlsx file.", 422);
        }

        $path = $file->store('temp_imports');
        $fullPath = Storage::path($path);

        try {
            $format = $this->spreadsheetService->detectFormat($fullPath, $originalName);
            $sheets = $this->spreadsheetService->getSheetNames($fullPath, $format);
            $selectedSheet = $sheets[0];
            $parsed = $this->spreadsheetService->parseSheet($fullPath, $format, $selectedSheet, 10);
        } catch (\Throwable $e) {
            Storage::delete($path);
            return $this->fail($e->getMessage(), 422);
        }

        $token = Str::random(40);
        Cache::put("api_import:{$user->id}:{$token}", [
            'temp_path' => $path,
            'original_filename' => $originalName,
            'format' => $format,
            'sheets' => $sheets,
            'selected_sheet' => $selectedSheet,
            'source_of_lead' => $request->input('source_of_lead'),
            'source_of_person' => $request->input('source_of_person'),
        ], now()->addMinutes(30));

        $suggestedMapping = $this->spreadsheetService->autoDetectMapping($parsed['headers']);

        return $this->ok([
            'import_token' => $token,
            'original_filename' => $originalName,
            'format' => $format,
            'sheets' => $sheets,
            'selected_sheet' => $selectedSheet,
            'total_rows' => $parsed['total_rows'],
            'headers' => $parsed['headers'],
            'sample_rows' => $parsed['rows'],
            'suggested_mapping' => $suggestedMapping,
            'preview_stats' => $this->computePreviewStats($parsed['rows'], $suggestedMapping),
        ]);
    }

    /**
     * Stateless Step 2: switch sheet using `import_token`.
     */
    public function selectSheet(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $validated = $request->validate([
            'import_token' => ['required', 'string'],
            'sheet_name' => ['required', 'string'],
        ]);

        $cacheKey = "api_import:{$user->id}:{$validated['import_token']}";
        $state = Cache::get($cacheKey);
        if (!$state || empty($state['temp_path']) || !Storage::exists($state['temp_path'])) {
            return $this->fail('Import session expired or invalid token. Please upload your file again.', 422);
        }

        $sheets = $state['sheets'] ?? [];
        $selectedSheet = in_array($validated['sheet_name'], $sheets, true) ? $validated['sheet_name'] : ($sheets[0] ?? null);

        try {
            $parsed = $this->spreadsheetService->parseSheet(Storage::path($state['temp_path']), $state['format'], $selectedSheet, 10);
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage(), 422);
        }

        $state['selected_sheet'] = $selectedSheet;
        Cache::put($cacheKey, $state, now()->addMinutes(30));

        $suggestedMapping = $this->spreadsheetService->autoDetectMapping($parsed['headers']);

        return $this->ok([
            'import_token' => $validated['import_token'],
            'selected_sheet' => $selectedSheet,
            'sheets' => $sheets,
            'total_rows' => $parsed['total_rows'],
            'headers' => $parsed['headers'],
            'sample_rows' => $parsed['rows'],
            'suggested_mapping' => $suggestedMapping,
            'preview_stats' => $this->computePreviewStats($parsed['rows'], $suggestedMapping),
        ]);
    }

    /**
     * Stateless Step 3: finalize mapped import using `import_token`.
     */
    public function process(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $request->validate([
            'import_token' => ['required', 'string'],
        ]);

        $cacheKey = "api_import:{$user->id}:{$request->input('import_token')}";
        $state = Cache::get($cacheKey);
        if (!$state || empty($state['temp_path']) || !Storage::exists($state['temp_path'])) {
            return $this->fail('Import session expired or invalid token. Please upload your file again.', 422);
        }

        $request->merge([
            'source_of_lead' => $request->input('source_of_lead') ?: ($state['source_of_lead'] ?? null),
            'source_of_person' => $request->input('source_of_person') ?: ($state['source_of_person'] ?? null),
        ]);

        $validated = $request->validate([
            'source_of_lead' => ['required', 'string', 'in:' . implode(',', Lead::SOURCE_OF_LEAD_OPTIONS)],
            'source_of_person' => ['required', 'string', 'in:' . implode(',', Lead::SOURCE_OF_PERSON_OPTIONS)],
            'col_business_name' => ['required', 'string'],
            'col_phone' => ['required', 'string'],
            'col_city' => ['nullable', 'string'],
            'col_location' => ['nullable', 'string'],
            'col_industry' => ['nullable', 'string'],
            'col_country' => ['nullable', 'string'],
            'col_email' => ['nullable', 'string'],
            'col_website' => ['nullable', 'string'],
            'col_client_name' => ['nullable', 'string'],
            'col_notes' => ['nullable', 'string'],
        ]);

        $sheets = $state['sheets'] ?? [];
        $selectedSheet = $request->input('selected_sheet') ?: ($state['selected_sheet'] ?? ($sheets[0] ?? null));
        if (!empty($sheets) && $selectedSheet && !in_array($selectedSheet, $sheets, true)) {
            $selectedSheet = $sheets[0];
        }

        try {
            $parsed = $this->spreadsheetService->parseSheet(Storage::path($state['temp_path']), $state['format'], $selectedSheet, null);
        } catch (\Throwable $e) {
            Storage::delete($state['temp_path']);
            Cache::forget($cacheKey);
            return $this->fail($e->getMessage(), 422);
        }

        $mapping = $request->only([
            'col_business_name', 'col_phone', 'col_city', 'col_location', 'col_industry',
            'col_country', 'col_email', 'col_website', 'col_client_name', 'col_notes',
        ]);

        $batch = $this->executeImport(
            $user,
            $parsed['rows'],
            $mapping,
            $state['original_filename'] ?? ('import.' . $state['format']),
            $state['format'],
            $selectedSheet,
            $validated['source_of_lead'],
            $validated['source_of_person']
        );

        Storage::delete($state['temp_path']);
        Cache::forget($cacheKey);

        return $this->created([
            'batch' => $batch->fresh(),
        ], strtoupper($state['format']) . " Import completed: {$batch->imported_rows} imported, {$batch->duplicate_rows} duplicate, {$batch->error_rows} invalid.");
    }

    public function showBatch(Request $request, LeadImportBatch $batch): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin() && (int) $batch->user_id !== (int) $user->id) {
            return $this->fail('Forbidden.', 403);
        }

        $perPage = min(100, max(5, (int) $request->integer('per_page', 25)));
        $rows = $batch->rows()->orderBy('row_index', 'asc')->paginate($perPage);

        return $this->ok([
            'batch' => $batch->load('user:id,name,email'),
            'rows' => [
                'items' => $rows->items(),
                'pagination' => [
                    'current_page' => $rows->currentPage(),
                    'per_page' => $rows->perPage(),
                    'total' => $rows->total(),
                    'last_page' => $rows->lastPage(),
                ],
            ],
        ]);
    }

    public function downloadSampleExcel(): BinaryFileResponse|JsonResponse
    {
        $path = public_path('samples/sales_crm_demo_leads.xlsx');
        if (!file_exists($path)) {
            return $this->fail('Sample Excel file not found.', 404);
        }

        return response()->download($path, 'sales_crm_demo_leads.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function downloadErrorReport(LeadImportBatch $batch): StreamedResponse|JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->isAdmin() && (int) $batch->user_id !== (int) $user->id) {
            return $this->fail('Forbidden.', 403);
        }

        $failedRows = $batch->rows()->where('status', '!=', 'imported')->orderBy('row_index')->get();
        $filename = "import_batch_{$batch->id}_issues_" . now()->format('Y-m-d') . '.csv';

        AuditService::log('import_error_report_downloaded', $batch, null, [
            'batch_id' => $batch->id,
            'issues_count' => $failedRows->count(),
        ], $user);

        return response()->streamDownload(function () use ($failedRows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Spreadsheet Row #', 'Business Name', 'Phone Number', 'Issue Status', 'Failure Reason']);

            foreach ($failedRows as $row) {
                fputcsv($handle, [
                    $row->row_index,
                    SpreadsheetImportService::escapeForCsvExport($row->business_name),
                    SpreadsheetImportService::escapeForCsvExport($row->phone),
                    strtoupper(str_replace('_', ' ', $row->status)),
                    SpreadsheetImportService::escapeForCsvExport($row->failure_reason),
                ]);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function executeImport(
        User $user,
        array $rows,
        array $mapping,
        string $originalFilename,
        string $format,
        ?string $selectedSheet,
        string $sourceOfLead,
        string $sourceOfPerson
    ): LeadImportBatch {
        $colBusiness = $mapping['col_business_name'] ?? null;
        $colPhone = $mapping['col_phone'] ?? null;
        $colCity = $mapping['col_city'] ?? null;
        $colLocation = $mapping['col_location'] ?? null;
        $colIndustry = $mapping['col_industry'] ?? null;
        $colCountry = $mapping['col_country'] ?? null;
        $colEmail = $mapping['col_email'] ?? null;
        $colWebsite = $mapping['col_website'] ?? null;
        $colClient = $mapping['col_client_name'] ?? null;
        $colNotes = $mapping['col_notes'] ?? null;

        $batch = LeadImportBatch::create([
            'user_id' => $user->id,
            'filename' => $originalFilename,
            'file_format' => strtoupper($format),
            'selected_sheet' => $selectedSheet,
            'source_of_lead' => $sourceOfLead,
            'source_of_person' => $sourceOfPerson,
            'column_mapping' => $mapping,
            'status' => 'pending',
        ]);

        $totalRows = 0;
        $importedCount = 0;
        $dupCount = 0;
        $dncCount = 0;
        $alreadyCount = 0;
        $niCount = 0;
        $errorCount = 0;
        $seenPhones = [];
        $seenEmails = [];
        $seenDomains = [];

        foreach ($rows as $data) {
            $totalRows++;
            $rowIndex = (int) ($data['__row_number'] ?? ($totalRows + 1));

            $businessName = $colBusiness ? trim((string) ($data[$colBusiness] ?? '')) : '';
            $phone = $colPhone ? trim((string) ($data[$colPhone] ?? '')) : '';
            $city = ($colCity && isset($data[$colCity]) && trim((string) $data[$colCity]) !== '') ? trim((string) $data[$colCity]) : null;
            $area = ($colLocation && isset($data[$colLocation]) && trim((string) $data[$colLocation]) !== '') ? trim((string) $data[$colLocation]) : null;
            $category = ($colIndustry && isset($data[$colIndustry]) && trim((string) $data[$colIndustry]) !== '') ? trim((string) $data[$colIndustry]) : null;
            $country = ($colCountry && isset($data[$colCountry]) && trim((string) $data[$colCountry]) !== '') ? trim((string) $data[$colCountry]) : null;
            $email = ($colEmail && isset($data[$colEmail]) && trim((string) $data[$colEmail]) !== '') ? trim((string) $data[$colEmail]) : null;
            $website = ($colWebsite && isset($data[$colWebsite]) && trim((string) $data[$colWebsite]) !== '') ? trim((string) $data[$colWebsite]) : null;
            $clientName = ($colClient && isset($data[$colClient]) && trim((string) $data[$colClient]) !== '') ? trim((string) $data[$colClient]) : null;
            $notes = ($colNotes && isset($data[$colNotes]) && trim((string) $data[$colNotes]) !== '') ? trim((string) $data[$colNotes]) : null;

            $missingFields = [];
            if ($businessName === '') {
                $missingFields[] = 'Business Name';
            }
            if ($phone === '') {
                $missingFields[] = 'Phone Number';
            }

            if (!empty($missingFields)) {
                $errorCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName ?: null,
                    'phone' => $phone ?: null,
                    'status' => 'error',
                    'failure_reason' => 'Missing required field(s): ' . implode(', ', $missingFields) . '.',
                ]);
                continue;
            }

            if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $email = null;
            }
            $emailLower = $email !== null ? strtolower($email) : null;

            $phoneNorm = NormalizationService::normalizePhone($phone);
            if ($phoneNorm === '' || strlen(ltrim($phoneNorm, '+')) < 5) {
                $errorCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'error',
                    'failure_reason' => 'Phone Number must contain a valid telephone number (at least 5 digits).',
                ]);
                continue;
            }

            $phoneVariants = NormalizationService::phoneMatchVariants($phoneNorm);
            $domain = NormalizationService::extractDomain($website);

            $inFileMatchRow = null;
            $inFileMatchReason = null;
            foreach ($phoneVariants as $variant) {
                if (isset($seenPhones[$variant])) {
                    $inFileMatchRow = $seenPhones[$variant];
                    $inFileMatchReason = "Duplicate phone number within uploaded file (matches earlier row #{$inFileMatchRow}).";
                    break;
                }
            }
            if ($inFileMatchRow === null && $emailLower !== null && isset($seenEmails[$emailLower])) {
                $inFileMatchRow = $seenEmails[$emailLower];
                $inFileMatchReason = "Duplicate email address within uploaded file (matches earlier row #{$inFileMatchRow}).";
            }
            if ($inFileMatchRow === null && $domain !== '' && isset($seenDomains[$domain])) {
                $inFileMatchRow = $seenDomains[$domain];
                $inFileMatchReason = "Duplicate website domain within uploaded file (matches earlier row #{$inFileMatchRow}).";
            }

            if ($inFileMatchRow !== null) {
                $dupCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'duplicate',
                    'failure_reason' => $inFileMatchReason,
                ]);
                continue;
            }

            foreach ($phoneVariants as $variant) {
                $seenPhones[$variant] = $rowIndex;
            }
            if ($emailLower !== null) {
                $seenEmails[$emailLower] = $rowIndex;
            }
            if ($domain !== '') {
                $seenDomains[$domain] = $rowIndex;
            }

            if ($dncMatch = $this->dncService->findDncMatch($phoneNorm, $emailLower, $domain)) {
                $dncCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'dnc_blocked',
                    'failure_reason' => 'Blocked: Matched Global DNC Registry. Reason: ' . $dncMatch->reason,
                ]);
                continue;
            }

            if ($alreadyMatch = $this->alreadyClientService->findAlreadyClientMatch($phoneNorm, $emailLower, $domain)) {
                $alreadyCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'already_client_blocked',
                    'failure_reason' => 'Blocked: Already an official CRM Client (' . $alreadyMatch->currency . ' ' . number_format($alreadyMatch->approved_deal_amount, 2) . ').',
                ]);
                continue;
            }

            if ($niMatch = $this->notInterestedService->findActiveRestriction($phoneNorm, $emailLower)) {
                $niCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'not_interested_blocked',
                    'failure_reason' => 'Blocked: Marked Not Interested. Contact restricted until ' . $niMatch->not_interested_expires_at->toFormattedDateString(),
                ]);
                continue;
            }

            $duplicateLead = $this->findDuplicateLead($phoneNorm, $emailLower, $domain, $businessName);
            if ($duplicateLead) {
                $dupCount++;
                $matchedSecondary = !in_array($duplicateLead->phone_normalized, $phoneVariants, true)
                    && $duplicateLead->additionalPhones->contains(fn($p) => in_array($p->phone_normalized, $phoneVariants, true));

                if ($duplicateLead->assignedBooker) {
                    $ownerMsg = $matchedSecondary
                        ? 'Duplicate secondary phone number on lead "' . $duplicateLead->business_name . '" — actively owned by Booker: ' . $duplicateLead->assignedBooker->name . ' (ownership protected).'
                        : 'Actively owned by Booker: ' . $duplicateLead->assignedBooker->name . ' (ownership protected).';
                } else {
                    $ownerMsg = $matchedSecondary
                        ? 'Duplicate phone matches secondary number already saved on "' . $duplicateLead->business_name . '" in the CRM.'
                        : 'Duplicate lead already exists in the CRM (Status: ' . ucfirst(str_replace('_', ' ', $duplicateLead->status)) . ').';
                }

                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'duplicate',
                    'failure_reason' => $ownerMsg,
                    'lead_id' => $duplicateLead->id,
                ]);
                continue;
            }

            try {
                $lead = DB::transaction(function () use (
                    $businessName, $phone, $phoneNorm, $phoneVariants, $clientName, $emailLower, $website, $domain,
                    $country, $city, $area, $category, $notes, $user, $format, $sourceOfLead, $sourceOfPerson
                ) {
                    $raceCheck = Lead::with('assignedBooker')
                        ->whereAnyPhoneMatches($phoneVariants)
                        ->lockForUpdate()
                        ->first();
                    if ($raceCheck) {
                        $ownerName = $raceCheck->assignedBooker?->name;
                        throw new \RuntimeException(
                            $ownerName ? 'Actively owned by Booker: ' . $ownerName : 'Duplicate phone already exists in the CRM.'
                        );
                    }

                    $newLead = Lead::create([
                        'business_name' => $businessName,
                        'phone' => $phone,
                        'phone_normalized' => $phoneNorm,
                        'client_name' => $clientName,
                        'email' => $emailLower,
                        'website' => $website,
                        'website_domain' => $domain ?: null,
                        'country' => $country,
                        'city' => $city,
                        'location' => $area,
                        'industry' => $category,
                        'lead_source' => $sourceOfLead,
                        'source_of_lead' => $sourceOfLead,
                        'source_of_person' => $sourceOfPerson,
                        'notes' => $notes,
                        'status' => 'new',
                        'calling_column_id' => null,
                    ]);

                    $this->ownershipService->assignOwnership($newLead, $user, strtolower($format) . '_import');
                    return $newLead;
                });

                $importedCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'imported',
                    'lead_id' => $lead->id,
                ]);

                app(GamificationService::class)->recordEvent(
                    $user,
                    'lead_imported',
                    "lead_imported:{$lead->id}",
                    "Imported lead: {$lead->business_name}",
                    [
                        'subject_type' => Lead::class,
                        'subject_id' => $lead->id,
                        'lead_id' => $lead->id,
                        'metadata' => ['batch_id' => $batch->id],
                    ],
                    null,
                    false
                );
            } catch (\Throwable $e) {
                $isDupRace = str_contains($e->getMessage(), 'Actively owned') || str_contains($e->getMessage(), 'Duplicate');
                if ($isDupRace) {
                    $dupCount++;
                } else {
                    $errorCount++;
                }
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => $isDupRace ? 'duplicate' : 'error',
                    'failure_reason' => $e->getMessage(),
                ]);
            }
        }

        $batch->update([
            'total_rows' => $totalRows,
            'imported_rows' => $importedCount,
            'duplicate_rows' => $dupCount,
            'dnc_blocked_rows' => $dncCount,
            'already_client_blocked_rows' => $alreadyCount,
            'not_interested_blocked_rows' => $niCount,
            'error_rows' => $errorCount,
            'status' => 'completed',
        ]);

        AuditService::log('spreadsheet_import_completed', $batch, null, [
            'format' => strtoupper($format),
            'sheet' => $selectedSheet,
            'source_of_lead' => $sourceOfLead,
            'source_of_person' => $sourceOfPerson,
            'total' => $totalRows,
            'imported' => $importedCount,
            'duplicate' => $dupCount,
            'dnc_blocked' => $dncCount,
            'already_clients_blocked' => $alreadyCount,
            'errors' => $errorCount,
        ], $user);

        if ($importedCount > 0) {
            app(GamificationService::class)->evaluateUserProgress($user);
        }

        return $batch;
    }

    protected function findDuplicateLead(string $phoneNorm, ?string $email, string $domain, string $businessName): ?Lead
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phoneNorm);

        if (!empty($phoneVariants)) {
            $phoneDuplicate = Lead::with(['assignedBooker', 'additionalPhones'])
                ->whereAnyPhoneMatches($phoneVariants)
                ->first();

            if ($phoneDuplicate) {
                return $phoneDuplicate;
            }
        }

        if (empty($email) && empty($domain) && empty($businessName)) {
            return null;
        }

        return Lead::with(['assignedBooker', 'additionalPhones'])
            ->where(function ($q) use ($email, $domain, $businessName) {
                if (!empty($email)) {
                    $q->orWhere('email', strtolower(trim($email)));
                }
                if (!empty($domain)) {
                    $q->orWhere('website_domain', $domain);
                }
                if (!empty($businessName)) {
                    $q->orWhere(function ($bn) use ($businessName) {
                        $bn->whereRaw('LOWER(business_name) = ?', [strtolower($businessName)])
                            ->whereNotNull('assigned_booker_id');
                    });
                }
            })
            ->where(function ($q) {
                $q->whereNotNull('assigned_booker_id')
                    ->orWhereIn('status', ['closure_pending', 'deal_won']);
            })
            ->first();
    }

    protected function computePreviewStats(array $sampleRows, array $mapping): array
    {
        $stats = ['ready' => 0, 'blocked' => 0, 'missing' => 0];
        $bCol = $mapping['col_business_name'] ?? null;
        $pCol = $mapping['col_phone'] ?? null;

        if (!$bCol || !$pCol) {
            return $stats;
        }

        foreach ($sampleRows as $row) {
            $b = trim((string) ($row[$bCol] ?? ''));
            $p = trim((string) ($row[$pCol] ?? ''));
            if ($b === '' || $p === '') {
                $stats['missing']++;
                continue;
            }
            $pn = NormalizationService::normalizePhone($p);
            if ($this->dncService->findDncMatch($pn) || $this->alreadyClientService->findAlreadyClientMatch($pn) || $this->ownershipService->findLeadByAnyPhone($pn)) {
                $stats['blocked']++;
            } else {
                $stats['ready']++;
            }
        }

        return $stats;
    }
}
