<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\LeadImportRow;
use App\Models\User;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\DncService;
use App\Services\LeadOwnershipService;
use App\Services\NormalizationService;
use App\Services\NotInterestedService;
use App\Services\SpreadsheetImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadImportController extends Controller
{
    public function __construct(
        protected DncService $dncService,
        protected AlreadyClientService $alreadyClientService,
        protected NotInterestedService $notInterestedService,
        protected LeadOwnershipService $ownershipService,
        protected SpreadsheetImportService $spreadsheetService
    ) {}

    public function index(): View
    {
        $user = Auth::user();
        $query = LeadImportBatch::with('user')->orderBy('created_at', 'desc');

        if (!$user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        $batches = $query->paginate(12);

        return view('leads.import', compact('batches'));
    }

    /**
     * Direct 1-Click Import:
     * Auto-recognizes supported headers (only Business Name & Phone Number required),
     * saves Source of Lead & Source of Person on every lead, validates duplicates
     * within the file and across existing primary + secondary numbers, and imports immediately.
     */
    public function directImport(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $fileKey = $request->hasFile('import_file') ? 'import_file' : 'csv_file';

        $validated = $request->validate([
            $fileKey => ['required', 'file', 'max:15360'],
            'source_of_lead' => ['required', 'string', 'in:' . implode(',', Lead::SOURCE_OF_LEAD_OPTIONS)],
            'source_of_person' => ['required', 'string', 'in:' . implode(',', Lead::SOURCE_OF_PERSON_OPTIONS)],
        ], [
            "{$fileKey}.required" => 'Please select a CSV, XLS, or XLSX spreadsheet file to import.',
            "{$fileKey}.max" => 'Maximum allowed spreadsheet file size is 15 MB.',
            'source_of_lead.required' => 'Please select a Source of Lead (Facebook, Instagram, Google, or LinkedIn).',
            'source_of_lead.in' => 'Source of Lead must be one of: Facebook, Instagram, Google, LinkedIn.',
            'source_of_person.required' => 'Please select a Source of Person (Myself, Sales Head, or Owner).',
            'source_of_person.in' => 'Source of Person must be one of: Myself, Sales Head, Owner.',
        ]);

        $file = $request->file($fileKey);
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, SpreadsheetImportService::ALLOWED_EXTENSIONS, true)) {
            return back()->withInput()->withErrors([
                $fileKey => "Unsupported file format '.{$ext}'. Please upload a .csv, .xls, or .xlsx file.",
            ]);
        }

        $path = $file->store('temp_imports');
        $fullPath = Storage::path($path);

        try {
            $format = $this->spreadsheetService->detectFormat($fullPath, $originalName);
            $sheets = $this->spreadsheetService->getSheetNames($fullPath, $format);

            // Auto-select the first worksheet that contains both required headers (Business Name + Phone Number)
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
                    if ($firstParsedError === null) {
                        $firstParsedError = $sheetEx->getMessage();
                    }
                }
            }

            if ($parsed === null) {
                throw new \InvalidArgumentException($firstParsedError ?: 'Unable to read any worksheet from the uploaded spreadsheet.');
            }

            if (empty($mapping['col_business_name']) || empty($mapping['col_phone'])) {
                $missingHeaders = [];
                if (empty($mapping['col_business_name'])) {
                    $missingHeaders[] = 'Business Name';
                }
                if (empty($mapping['col_phone'])) {
                    $missingHeaders[] = 'Phone Number';
                }
                throw new \InvalidArgumentException(
                    'Could not automatically recognize required spreadsheet header(s): ' . implode(' and ', $missingHeaders)
                    . '. Supported headers include "Business Name" and "Phone Number" / "Phone No.".'
                );
            }
        } catch (\Throwable $e) {
            Storage::delete($path);
            return back()->withInput()->withErrors([$fileKey => $e->getMessage()]);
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

        $invalidTotal = $batch->error_rows;
        return redirect()->route('leads.import.batch', $batch->id)
            ->with(
                'success',
                strtoupper($format) . " Import completed: {$batch->imported_rows} imported, {$batch->duplicate_rows} duplicate, {$invalidTotal} invalid"
                . " (of {$batch->total_rows} rows · {$batch->source_of_lead} · {$batch->source_of_person})."
            );
    }

    /**
     * Legacy / Optional Multi-Sheet Preview Route (preserved for backward compatibility)
     */
    public function preview(Request $request): View|RedirectResponse
    {
        $fileKey = $request->hasFile('import_file') ? 'import_file' : 'csv_file';

        $request->validate([
            $fileKey => ['required', 'file', 'max:15360'],
            'source_of_lead' => ['nullable', 'string', 'in:' . implode(',', Lead::SOURCE_OF_LEAD_OPTIONS)],
            'source_of_person' => ['nullable', 'string', 'in:' . implode(',', Lead::SOURCE_OF_PERSON_OPTIONS)],
        ], [
            "{$fileKey}.required" => 'Please select a CSV, XLS, or XLSX spreadsheet file to upload.',
            "{$fileKey}.max" => 'Maximum allowed spreadsheet file size is 15 MB.',
            'source_of_lead.in' => 'Source of Lead must be one of: Facebook, Instagram, Google, LinkedIn.',
            'source_of_person.in' => 'Source of Person must be one of: Myself, Sales Head, Owner.',
        ]);

        $file = $request->file($fileKey);
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, SpreadsheetImportService::ALLOWED_EXTENSIONS, true)) {
            return back()->withErrors([$fileKey => "Unsupported file format '.{$ext}'. Please upload a .csv, .xls, or .xlsx file."]);
        }

        $previousTemp = session('import_temp_path');
        if ($previousTemp && Storage::exists($previousTemp)) {
            Storage::delete($previousTemp);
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
            return back()->withErrors([$fileKey => $e->getMessage()]);
        }

        $sourceOfLead = $request->input('source_of_lead');
        $sourceOfPerson = $request->input('source_of_person');

        session([
            'import_temp_path' => $path,
            'import_original_filename' => $originalName,
            'import_file_format' => $format,
            'import_sheets' => $sheets,
            'import_selected_sheet' => $selectedSheet,
            'import_source_of_lead' => $sourceOfLead,
            'import_source_of_person' => $sourceOfPerson,
        ]);

        $headers = $parsed['headers'];
        $sampleRows = $parsed['rows'];
        $totalRows = $parsed['total_rows'];
        $suggestedMapping = $this->spreadsheetService->autoDetectMapping($headers);
        $previewStats = $this->computePreviewStats($sampleRows, $suggestedMapping);

        return view('leads.import_mapping', compact(
            'headers',
            'sampleRows',
            'totalRows',
            'sheets',
            'selectedSheet',
            'format',
            'originalName',
            'suggestedMapping',
            'previewStats',
            'sourceOfLead',
            'sourceOfPerson'
        ));
    }

    /**
     * Switch worksheet on multi-sheet XLS/XLSX files without re-uploading
     */
    public function selectSheet(Request $request): View|RedirectResponse
    {
        $tempPath = session('import_temp_path');
        $format = session('import_file_format');
        $sheets = session('import_sheets', []);
        $originalName = session('import_original_filename', 'spreadsheet');
        $sourceOfLead = $request->input('source_of_lead', session('import_source_of_lead'));
        $sourceOfPerson = $request->input('source_of_person', session('import_source_of_person'));

        if (!$tempPath || !Storage::exists($tempPath)) {
            return redirect()->route('leads.import')->withErrors(['import_file' => 'Import session expired. Please upload your file again.']);
        }

        $selectedSheet = $request->input('sheet_name', $sheets[0] ?? null);
        if (!in_array($selectedSheet, $sheets, true)) {
            $selectedSheet = $sheets[0] ?? null;
        }

        try {
            $parsed = $this->spreadsheetService->parseSheet(Storage::path($tempPath), $format, $selectedSheet, 10);
        } catch (\Throwable $e) {
            return redirect()->route('leads.import')->withErrors(['import_file' => $e->getMessage()]);
        }

        session([
            'import_selected_sheet' => $selectedSheet,
            'import_source_of_lead' => $sourceOfLead,
            'import_source_of_person' => $sourceOfPerson,
        ]);

        $headers = $parsed['headers'];
        $sampleRows = $parsed['rows'];
        $totalRows = $parsed['total_rows'];
        $suggestedMapping = $this->spreadsheetService->autoDetectMapping($headers);
        $previewStats = $this->computePreviewStats($sampleRows, $suggestedMapping);

        return view('leads.import_mapping', compact(
            'headers',
            'sampleRows',
            'totalRows',
            'sheets',
            'selectedSheet',
            'format',
            'originalName',
            'suggestedMapping',
            'previewStats',
            'sourceOfLead',
            'sourceOfPerson'
        ));
    }

    /**
     * Process mapped import (preserved for backward compatibility; only Business Name & Phone Number required)
     */
    public function process(Request $request): RedirectResponse|View
    {
        $user = Auth::user();
        $tempPath = session('import_temp_path');
        $format = session('import_file_format', 'csv');
        $sheets = session('import_sheets', []);
        $selectedSheet = $request->input('selected_sheet') ?: session('import_selected_sheet');
        if (!empty($sheets) && $selectedSheet && !in_array($selectedSheet, $sheets, true)) {
            $selectedSheet = $sheets[0];
        }

        if (!$tempPath || !Storage::exists($tempPath)) {
            return redirect()->route('leads.import')->withErrors(['import_file' => 'Import session expired. Please upload again.']);
        }

        $request->merge([
            'source_of_lead' => $request->input('source_of_lead') ?: session('import_source_of_lead'),
            'source_of_person' => $request->input('source_of_person') ?: session('import_source_of_person'),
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
        ], [
            'source_of_lead.required' => 'Please select a Source of Lead (Facebook, Instagram, Google, or LinkedIn) before importing.',
            'source_of_person.required' => 'Please select a Source of Person (Myself, Sales Head, or Owner) before importing.',
            'col_business_name.required' => 'Business Name column mapping is required.',
            'col_phone.required' => 'Phone Number column mapping is required.',
        ]);

        try {
            $parsed = $this->spreadsheetService->parseSheet(Storage::path($tempPath), $format, $selectedSheet, null);
        } catch (\Throwable $e) {
            Storage::delete($tempPath);
            session()->forget(['import_temp_path', 'import_original_filename', 'import_file_format', 'import_sheets', 'import_selected_sheet', 'import_source_of_lead', 'import_source_of_person']);
            return redirect()->route('leads.import')->withErrors(['import_file' => $e->getMessage()]);
        }

        $mapping = $request->only([
            'col_business_name', 'col_phone', 'col_city', 'col_location', 'col_industry',
            'col_country', 'col_email', 'col_website', 'col_client_name', 'col_notes',
        ]);

        $batch = $this->executeImport(
            $user,
            $parsed['rows'],
            $mapping,
            session('import_original_filename', 'import.' . $format),
            $format,
            $selectedSheet,
            $validated['source_of_lead'],
            $validated['source_of_person']
        );

        Storage::delete($tempPath);
        session()->forget(['import_temp_path', 'import_original_filename', 'import_file_format', 'import_sheets', 'import_selected_sheet', 'import_source_of_lead', 'import_source_of_person']);

        return redirect()->route('leads.import.batch', $batch->id)
            ->with(
                'success',
                strtoupper($format) . " Import completed: {$batch->imported_rows} imported, {$batch->duplicate_rows} duplicate, {$batch->error_rows} invalid"
                . " (of {$batch->total_rows} rows · {$batch->source_of_lead} · {$batch->source_of_person})."
            );
    }

    /**
     * Shared atomic import processor used by both direct 1-click import and mapped import.
     * Only Business Name and Phone Number are required; all other supported fields are optional.
     */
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

        // Track within-file normalized phones, emails, and domains to catch duplicates inside the same spreadsheet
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

            // Validate ONLY the 2 required spreadsheet fields: Business Name and Phone Number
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

            // Optional email: accept blank; clear non-email placeholder text gracefully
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

            // 0. Check within-file duplicates first (phone variants, email, domain)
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

            // Mark row identifiers as seen within this file
            foreach ($phoneVariants as $variant) {
                $seenPhones[$variant] = $rowIndex;
            }
            if ($emailLower !== null) {
                $seenEmails[$emailLower] = $rowIndex;
            }
            if ($domain !== '') {
                $seenDomains[$domain] = $rowIndex;
            }

            // 1. Check Global DNC Registry (Highest Priority)
            $dncMatch = $this->dncService->findDncMatch($phoneNorm, $emailLower, $domain);
            if ($dncMatch) {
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

            // 2. Check Global Already Clients Registry
            $alreadyMatch = $this->alreadyClientService->findAlreadyClientMatch($phoneNorm, $emailLower, $domain);
            if ($alreadyMatch) {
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

            // 3. Check Not Interested 2-Month Restriction (checks both primary & secondary numbers)
            $niMatch = $this->notInterestedService->findActiveRestriction($phoneNorm, $emailLower);
            if ($niMatch) {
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

            // 4. Duplicate & Active Ownership Check across ALL existing leads (primary + secondary phones, email, domain, business name)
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

            // 5. Eligible Row: Atomic Transaction + Race-Safe Ownership Assignment
            try {
                $lead = DB::transaction(function () use (
                    $businessName, $phone, $phoneNorm, $phoneVariants, $clientName, $emailLower, $website, $domain,
                    $country, $city, $area, $category, $notes, $user, $format, $sourceOfLead, $sourceOfPerson
                ) {
                    // Re-verify inside transaction with row lock for race safety across primary & secondary numbers
                    $raceCheck = Lead::with('assignedBooker')
                        ->whereAnyPhoneMatches($phoneVariants)
                        ->lockForUpdate()
                        ->first();
                    if ($raceCheck) {
                        $ownerName = $raceCheck->assignedBooker?->name;
                        throw new \RuntimeException(
                            $ownerName
                                ? 'Actively owned by Booker: ' . $ownerName
                                : 'Duplicate phone already exists in the CRM.'
                        );
                    }

                    $newLead = Lead::create([
                        'business_name' => $businessName,
                        'phone' => $phone, // Preserved verbatim as text (leading zeros & '+' intact)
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

                app(\App\Services\GamificationService::class)->recordEvent(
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
            app(\App\Services\GamificationService::class)->evaluateUserProgress($user);
        }

        return $batch;
    }

    public function showBatch(LeadImportBatch $batch): View
    {
        $user = Auth::user();
        if (!$user->isAdmin() && $batch->user_id !== $user->id) {
            abort(403);
        }

        $rows = $batch->rows()->orderBy('row_index', 'asc')->paginate(25);
        return view('leads.import_batch_result', compact('batch', 'rows'));
    }

    public function downloadSampleExcel()
    {
        $path = public_path('samples/sales_crm_demo_leads.xlsx');
        if (!file_exists($path)) {
            abort(404, 'Sample Excel file not found.');
        }

        return response()->download($path, 'sales_crm_demo_leads.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Download formula-safe CSV Error Report for skipped/duplicate/blocked/invalid rows
     */
    public function downloadErrorReport(LeadImportBatch $batch): StreamedResponse
    {
        $user = Auth::user();
        if (!$user->isAdmin() && $batch->user_id !== $user->id) {
            abort(403);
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

    /**
     * Check duplicate across ALL existing leads:
     * - Phone matches BOTH primary leads.phone_normalized AND secondary lead_phones.phone_normalized across all Bookers
     * - Email, Website Domain, and active Business Name also checked against protected leads
     */
    protected function findDuplicateLead(string $phoneNorm, ?string $email, string $domain, string $businessName): ?Lead
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phoneNorm);

        // 1. Primary OR Secondary phone match across ALL existing leads in the CRM
        if (!empty($phoneVariants)) {
            $phoneDuplicate = Lead::with(['assignedBooker', 'additionalPhones'])
                ->whereAnyPhoneMatches($phoneVariants)
                ->first();

            if ($phoneDuplicate) {
                return $phoneDuplicate;
            }
        }

        // 2. Email, Website Domain, or active Business Name match on owned/protected leads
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

    /**
     * Run quick diagnostic check on sample preview rows (Business Name + Phone Number required)
     */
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
