<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Models\LeadImportRow;
use App\Models\Service;
use App\Models\User;
use App\Services\AlreadyClientService;
use App\Services\AuditService;
use App\Services\DncService;
use App\Services\LeadDistributionService;
use App\Services\LeadOwnershipService;
use App\Services\NormalizationService;
use App\Services\NotificationService;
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
        protected SpreadsheetImportService $spreadsheetService,
        protected LeadDistributionService $distributionService,
        protected NotificationService $notificationService
    ) {}

    public function index(): View
    {
        $user = Auth::user();
        $query = LeadImportBatch::with('user')->orderBy('created_at', 'desc');

        if (!$user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        $batches = $query->paginate(12);
        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->where('status', 'active')->orderBy('name')->get()
            : collect();
        $leadSources = Lead::LEAD_SOURCES;

        return view('leads.import', compact('batches', 'salesPersons', 'leadSources'));
    }

    /**
     * Direct 1-Click Day-Shift Import:
     * Compulsory columns: Company Name, Contact Number, Lead Name
     * Optional columns: Designation, Birthday, Email Address (+ Website, City, Area, Country, Industry, Source, Service, Notes)
     */
    public function directImport(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $fileKey = $request->hasFile('import_file') ? 'import_file' : 'csv_file';

        $validated = $request->validate([
            $fileKey => ['required', 'file', 'max:15360'],
            'source_of_lead' => ['required', 'string', 'max:100'],
            'source_of_person' => ['nullable', 'string', 'max:100'],
            'assignment_mode' => ['nullable', 'in:self,pool,equal_split,specific'],
            'assigned_user_ids' => ['nullable', 'array'],
            'assigned_user_ids.*' => ['integer', 'exists:users,id'],
            'specific_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ], [
            "{$fileKey}.required" => 'Please select a CSV, XLS, or XLSX spreadsheet file to import.',
            'source_of_lead.required' => 'Please select the Source of Leads (e.g. Facebook Ads, Google Ads, CSV Import).',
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

            $selectedSheet = null;
            $parsed = null;
            $mapping = [];
            $firstParsedError = null;

            foreach ($sheets as $sheetName) {
                try {
                    $candidate = $this->spreadsheetService->parseSheet($fullPath, $format, $sheetName, null);
                    $candidateMapping = $this->spreadsheetService->autoDetectMapping($candidate['headers']);
                    if (!empty($candidateMapping['col_business_name']) && !empty($candidateMapping['col_phone']) && !empty($candidateMapping['col_client_name'])) {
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

            $missingHeaders = [];
            if (empty($mapping['col_business_name'])) {
                $missingHeaders[] = 'Company Name';
            }
            if (empty($mapping['col_phone'])) {
                $missingHeaders[] = 'Contact Number';
            }
            if (empty($mapping['col_client_name'])) {
                $missingHeaders[] = 'Lead Name';
            }

            if (!empty($missingHeaders)) {
                throw new \InvalidArgumentException(
                    'Could not recognize compulsory Day-Shift header(s): ' . implode(', ', $missingHeaders)
                    . '. Required columns are: Company Name, Contact Number, Lead Name.'
                );
            }
        } catch (\Throwable $e) {
            Storage::delete($path);
            return back()->withInput()->withErrors([$fileKey => $e->getMessage()]);
        }

        $assignmentMode = $user->isAdmin()
            ? ($validated['assignment_mode'] ?? 'pool')
            : 'self';

        $assignedUserIds = [];
        if ($assignmentMode === 'equal_split') {
            $assignedUserIds = array_map('intval', $validated['assigned_user_ids'] ?? []);
            if (empty($assignedUserIds)) {
                $assignedUserIds = User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))
                    ->where('status', 'active')
                    ->pluck('id')
                    ->all();
            }
        } elseif ($assignmentMode === 'specific' && !empty($validated['specific_user_id'])) {
            $assignedUserIds = [(int) $validated['specific_user_id']];
        }

        $batch = $this->executeImport(
            $user,
            $parsed['rows'],
            $mapping,
            $originalName,
            $format,
            $selectedSheet,
            $validated['source_of_lead'],
            ($validated['source_of_person'] ?? null) ?: ($user->isAdmin() ? 'Sales Head' : 'Myself'),
            $assignmentMode,
            $assignedUserIds
        );

        Storage::delete($path);

        return redirect()->route('leads.import.batch', $batch->id)
            ->with(
                'success',
                strtoupper($format) . " Import completed: {$batch->imported_rows} imported, {$batch->duplicate_rows} duplicate, {$batch->error_rows} invalid"
                . " (of {$batch->total_rows} rows · Source: {$batch->source_of_lead})."
            );
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $fileKey = $request->hasFile('import_file') ? 'import_file' : 'csv_file';

        $request->validate([
            $fileKey => ['required', 'file', 'max:15360'],
            'source_of_lead' => ['nullable', 'string', 'max:100'],
            'source_of_person' => ['nullable', 'string', 'max:100'],
        ]);

        $file = $request->file($fileKey);
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, SpreadsheetImportService::ALLOWED_EXTENSIONS, true)) {
            return back()->withErrors([$fileKey => "Unsupported file format '.{$ext}'. Allowed: .csv, .xls, .xlsx."]);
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

        $sourceOfLead = $request->input('source_of_lead', 'CSV / Excel Import');
        $sourceOfPerson = $request->input('source_of_person', Auth::user()->isAdmin() ? 'Sales Head' : 'Myself');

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
        $leadSources = Lead::LEAD_SOURCES;
        $salesPersons = Auth::user()->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->where('status', 'active')->orderBy('name')->get()
            : collect();

        return view('leads.import_mapping', compact(
            'headers',
            'sampleRows',
            'totalRows',
            'sheets',
            'selectedSheet',
            'format',
            'originalName',
            'suggestedMapping',
            'sourceOfLead',
            'sourceOfPerson',
            'leadSources',
            'salesPersons'
        ));
    }

    public function selectSheet(Request $request): View|RedirectResponse
    {
        $tempPath = session('import_temp_path');
        $format = session('import_file_format');
        $sheets = session('import_sheets', []);
        $originalName = session('import_original_filename', 'spreadsheet');
        $sourceOfLead = $request->input('source_of_lead', session('import_source_of_lead', 'CSV / Excel Import'));
        $sourceOfPerson = $request->input('source_of_person', session('import_source_of_person', 'Myself'));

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
        $leadSources = Lead::LEAD_SOURCES;
        $salesPersons = Auth::user()->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->where('status', 'active')->orderBy('name')->get()
            : collect();

        return view('leads.import_mapping', compact(
            'headers',
            'sampleRows',
            'totalRows',
            'sheets',
            'selectedSheet',
            'format',
            'originalName',
            'suggestedMapping',
            'sourceOfLead',
            'sourceOfPerson',
            'leadSources',
            'salesPersons'
        ));
    }

    public function process(Request $request): RedirectResponse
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

        $validated = $request->validate([
            'source_of_lead' => ['required', 'string', 'max:100'],
            'source_of_person' => ['nullable', 'string', 'max:100'],
            'col_business_name' => ['required', 'string'],
            'col_phone' => ['required', 'string'],
            'col_client_name' => ['required', 'string'],
            'col_designation' => ['nullable', 'string'],
            'col_birthday' => ['nullable', 'string'],
            'col_email' => ['nullable', 'string'],
            'col_source_of_lead' => ['nullable', 'string'],
            'col_service' => ['nullable', 'string'],
            'col_website' => ['nullable', 'string'],
            'col_city' => ['nullable', 'string'],
            'col_location' => ['nullable', 'string'],
            'col_industry' => ['nullable', 'string'],
            'col_country' => ['nullable', 'string'],
            'col_notes' => ['nullable', 'string'],
            'assignment_mode' => ['nullable', 'in:self,pool,equal_split,specific'],
            'assigned_user_ids' => ['nullable', 'array'],
            'specific_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ], [
            'col_business_name.required' => 'Company Name column mapping is compulsory.',
            'col_phone.required' => 'Contact Number column mapping is compulsory.',
            'col_client_name.required' => 'Lead Name column mapping is compulsory.',
        ]);

        try {
            $parsed = $this->spreadsheetService->parseSheet(Storage::path($tempPath), $format, $selectedSheet, null);
        } catch (\Throwable $e) {
            Storage::delete($tempPath);
            session()->forget(['import_temp_path', 'import_original_filename', 'import_file_format', 'import_sheets', 'import_selected_sheet', 'import_source_of_lead', 'import_source_of_person']);
            return redirect()->route('leads.import')->withErrors(['import_file' => $e->getMessage()]);
        }

        $mapping = $request->only([
            'col_business_name', 'col_phone', 'col_client_name', 'col_designation', 'col_birthday',
            'col_email', 'col_source_of_lead', 'col_service', 'col_website', 'col_city',
            'col_location', 'col_industry', 'col_country', 'col_notes',
        ]);

        $assignmentMode = $user->isAdmin() ? ($validated['assignment_mode'] ?? 'pool') : 'self';
        $assignedUserIds = [];
        if ($assignmentMode === 'equal_split') {
            $assignedUserIds = array_map('intval', $validated['assigned_user_ids'] ?? []);
            if (empty($assignedUserIds)) {
                $assignedUserIds = User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->where('status', 'active')->pluck('id')->all();
            }
        } elseif ($assignmentMode === 'specific' && !empty($validated['specific_user_id'])) {
            $assignedUserIds = [(int) $validated['specific_user_id']];
        }

        $batch = $this->executeImport(
            $user,
            $parsed['rows'],
            $mapping,
            session('import_original_filename', 'import.' . $format),
            $format,
            $selectedSheet,
            $validated['source_of_lead'],
            ($validated['source_of_person'] ?? null) ?: ($user->isAdmin() ? 'Sales Head' : 'Myself'),
            $assignmentMode,
            $assignedUserIds
        );

        Storage::delete($tempPath);
        session()->forget(['import_temp_path', 'import_original_filename', 'import_file_format', 'import_sheets', 'import_selected_sheet', 'import_source_of_lead', 'import_source_of_person']);

        return redirect()->route('leads.import.batch', $batch->id)
            ->with(
                'success',
                strtoupper($format) . " Import completed: {$batch->imported_rows} imported, {$batch->duplicate_rows} duplicate, {$batch->error_rows} invalid."
            );
    }

    protected function executeImport(
        User $user,
        array $rows,
        array $mapping,
        string $originalFilename,
        string $format,
        ?string $selectedSheet,
        string $sourceOfLead,
        string $sourceOfPerson,
        string $assignmentMode = 'self',
        array $assignedUserIds = []
    ): LeadImportBatch {
        $colBusiness = $mapping['col_business_name'] ?? null;
        $colPhone = $mapping['col_phone'] ?? null;
        $colClient = $mapping['col_client_name'] ?? null;
        $colDesignation = $mapping['col_designation'] ?? null;
        $colBirthday = $mapping['col_birthday'] ?? null;
        $colEmail = $mapping['col_email'] ?? null;
        $colRowSource = $mapping['col_source_of_lead'] ?? null;
        $colService = $mapping['col_service'] ?? null;
        $colWebsite = $mapping['col_website'] ?? null;
        $colCity = $mapping['col_city'] ?? null;
        $colLocation = $mapping['col_location'] ?? null;
        $colIndustry = $mapping['col_industry'] ?? null;
        $colCountry = $mapping['col_country'] ?? null;
        $colNotes = $mapping['col_notes'] ?? null;

        $serviceMap = Service::where('is_active', true)->get()->keyBy(fn(Service $s) => strtolower(trim($s->name)));

        $batch = LeadImportBatch::create([
            'user_id' => $user->id,
            'filename' => $originalFilename,
            'file_format' => strtoupper($format),
            'selected_sheet' => $selectedSheet,
            'source_of_lead' => $sourceOfLead,
            'source_of_person' => $sourceOfPerson,
            'assignment_mode' => $assignmentMode,
            'assigned_user_ids' => !empty($assignedUserIds) ? $assignedUserIds : null,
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
        $importedLeadIds = [];

        $seenPhones = [];
        $seenEmails = [];

        foreach ($rows as $data) {
            $totalRows++;
            $rowIndex = (int) ($data['__row_number'] ?? ($totalRows + 1));

            $businessName = $colBusiness ? trim((string) ($data[$colBusiness] ?? '')) : '';
            $phone = $colPhone ? trim((string) ($data[$colPhone] ?? '')) : '';
            $clientName = $colClient ? trim((string) ($data[$colClient] ?? '')) : '';

            $designation = ($colDesignation && !empty(trim((string) ($data[$colDesignation] ?? '')))) ? trim((string) $data[$colDesignation]) : null;
            $birthdayRaw = ($colBirthday && !empty(trim((string) ($data[$colBirthday] ?? '')))) ? trim((string) $data[$colBirthday]) : null;
            $birthday = $this->spreadsheetService->parseDateValue($birthdayRaw);
            $email = ($colEmail && !empty(trim((string) ($data[$colEmail] ?? '')))) ? trim((string) $data[$colEmail]) : null;
            $rowSource = ($colRowSource && !empty(trim((string) ($data[$colRowSource] ?? '')))) ? trim((string) $data[$colRowSource]) : $sourceOfLead;
            $serviceName = ($colService && !empty(trim((string) ($data[$colService] ?? '')))) ? strtolower(trim((string) $data[$colService])) : null;
            $serviceId = $serviceName && $serviceMap->has($serviceName) ? $serviceMap->get($serviceName)->id : null;

            $website = ($colWebsite && !empty(trim((string) ($data[$colWebsite] ?? '')))) ? trim((string) $data[$colWebsite]) : null;
            $city = ($colCity && !empty(trim((string) ($data[$colCity] ?? '')))) ? trim((string) $data[$colCity]) : null;
            $area = ($colLocation && !empty(trim((string) ($data[$colLocation] ?? '')))) ? trim((string) $data[$colLocation]) : null;
            $category = ($colIndustry && !empty(trim((string) ($data[$colIndustry] ?? '')))) ? trim((string) $data[$colIndustry]) : null;
            $country = ($colCountry && !empty(trim((string) ($data[$colCountry] ?? '')))) ? trim((string) $data[$colCountry]) : 'Pakistan';
            $notes = ($colNotes && !empty(trim((string) ($data[$colNotes] ?? '')))) ? trim((string) $data[$colNotes]) : null;

            // Validate ALL 3 compulsory Day-Shift fields: Company Name, Contact Number, Lead Name
            $missingFields = [];
            if ($businessName === '') {
                $missingFields[] = 'Company Name';
            }
            if ($phone === '') {
                $missingFields[] = 'Contact Number';
            }
            if ($clientName === '') {
                $missingFields[] = 'Lead Name';
            }

            if (!empty($missingFields)) {
                $errorCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName ?: null,
                    'phone' => $phone ?: null,
                    'status' => 'error',
                    'failure_reason' => 'Missing compulsory field(s): ' . implode(', ', $missingFields) . '.',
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
                    'failure_reason' => 'Contact Number must contain at least 5 digits.',
                ]);
                continue;
            }

            $phoneVariants = NormalizationService::phoneMatchVariants($phoneNorm);
            $domain = NormalizationService::extractDomain($website);

            // In-file duplicate check
            $inFileMatchRow = null;
            $inFileMatchReason = null;
            foreach ($phoneVariants as $variant) {
                if (isset($seenPhones[$variant])) {
                    $inFileMatchRow = $seenPhones[$variant];
                    $inFileMatchReason = "Duplicate contact number inside uploaded file (matches row #{$inFileMatchRow}).";
                    break;
                }
            }
            if ($inFileMatchRow === null && $emailLower !== null && isset($seenEmails[$emailLower])) {
                $inFileMatchRow = $seenEmails[$emailLower];
                $inFileMatchReason = "Duplicate email inside uploaded file (matches row #{$inFileMatchRow}).";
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

            // 1. Global DNC Registry
            $dncMatch = $this->dncService->findDncMatch($phoneNorm, $emailLower, $domain);
            if ($dncMatch) {
                $dncCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'dnc_blocked',
                    'failure_reason' => 'Blocked: Matched Global DNC Registry (' . $dncMatch->reason . ').',
                ]);
                continue;
            }

            // 2. Global Already Clients Registry
            $alreadyMatch = $this->alreadyClientService->findAlreadyClientMatch($phoneNorm, $emailLower, $domain);
            if ($alreadyMatch) {
                $alreadyCount++;
                $ownerName = $alreadyMatch->owner?->name ?? 'assigned owner';
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'already_client_blocked',
                    'failure_reason' => "Blocked: Already Client owned by {$ownerName}. Only the owner can open cross-sell opportunities via Already Clients.",
                ]);
                continue;
            }

            // 3. Not Interested 2-month hold
            $niMatch = $this->notInterestedService->findActiveRestriction($phoneNorm, $emailLower);
            if ($niMatch) {
                $niCount++;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'not_interested_blocked',
                    'failure_reason' => 'Blocked: Marked Not Interested until ' . $niMatch->not_interested_expires_at->toFormattedDateString(),
                ]);
                continue;
            }

            // 4. Existing CRM Lead duplicate
            $duplicateLead = $this->findDuplicateLead($phoneNorm, $emailLower);
            if ($duplicateLead) {
                $dupCount++;
                $owner = $duplicateLead->assignedSalesPerson ?? $duplicateLead->assignedBooker;
                $ownerMsg = $owner
                    ? 'Duplicate: Actively owned by ' . $owner->name . '.'
                    : 'Duplicate lead already exists in the CRM (Status: ' . ucfirst(str_replace('_', ' ', $duplicateLead->status)) . ').';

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
                    $businessName, $phone, $phoneNorm, $phoneVariants, $clientName, $designation, $birthday,
                    $emailLower, $website, $domain, $country, $city, $area, $category, $notes,
                    $user, $format, $rowSource, $sourceOfPerson, $serviceId, $assignmentMode
                ) {
                    $raceCheck = Lead::whereAnyPhoneMatches($phoneVariants)->lockForUpdate()->first();
                    if ($raceCheck) {
                        throw new \RuntimeException('Duplicate contact number already exists in the CRM.');
                    }

                    $newLead = Lead::create([
                        'business_name' => $businessName,
                        'phone' => $phone,
                        'phone_normalized' => $phoneNorm,
                        'client_name' => $clientName,
                        'designation' => $designation,
                        'birthday' => $birthday,
                        'email' => $emailLower,
                        'website' => $website,
                        'website_domain' => $domain ?: null,
                        'country' => $country,
                        'city' => $city,
                        'location' => $area,
                        'industry' => $category,
                        'lead_source' => $rowSource,
                        'source_of_lead' => $rowSource,
                        'source_of_person' => $sourceOfPerson,
                        'service_id' => $serviceId,
                        'client_type' => Lead::CLIENT_TYPE_NEW,
                        'lead_pool_status' => $assignmentMode === 'self' ? 'assigned' : 'unassigned',
                        'notes' => $notes,
                        'status' => 'new',
                        'calling_column_id' => null,
                    ]);

                    if ($assignmentMode === 'self') {
                        $this->ownershipService->assignOwnership($newLead, $user, strtolower($format) . '_import', $user);
                    }

                    return $newLead;
                });

                $importedCount++;
                $importedLeadIds[] = $lead->id;
                LeadImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $rowIndex,
                    'business_name' => $businessName,
                    'phone' => $phone,
                    'status' => 'imported',
                    'lead_id' => $lead->id,
                ]);
            } catch (\Throwable $e) {
                $isDupRace = str_contains($e->getMessage(), 'Duplicate');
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

        // Apply Sales Head import distribution mode if requested (equal_split or specific)
        if (!empty($importedLeadIds) && $assignmentMode === 'equal_split' && !empty($assignedUserIds)) {
            $this->distributionService->distributeEqually($importedLeadIds, $assignedUserIds, $user);
        } elseif (!empty($importedLeadIds) && $assignmentMode === 'specific' && !empty($assignedUserIds[0])) {
            $targetRep = User::find($assignedUserIds[0]);
            if ($targetRep) {
                $this->distributionService->assignSpecifically($importedLeadIds, $targetRep, $user);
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
            'source_of_lead' => $sourceOfLead,
            'assignment_mode' => $assignmentMode,
            'total' => $totalRows,
            'imported' => $importedCount,
            'duplicate' => $dupCount,
            'errors' => $errorCount,
        ], $user);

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
        $dayShiftSample = public_path('samples/sales_crm_day_shift_leads.xlsx');
        if (file_exists($dayShiftSample)) {
            return response()->download($dayShiftSample, 'sales_crm_day_shift_leads.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        // Dynamic CSV fallback if xlsx sample wasn't built yet
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Company Name', 'Contact Number', 'Lead Name', 'Designation', 'Birthday', 'Email Address', 'Lead Source', 'City']);
            fputcsv($out, ['Apex Digital Solutions', '+92 300 4411223', 'Bilal Ahmed', 'Marketing Director', '1991-05-14', 'bilal@apexdigital.pk', 'Facebook Ads', 'Karachi']);
            fputcsv($out, ['Crescent Textiles Ltd', '+92 321 8877665', 'Sana Tariq', 'Operations Head', '1988-11-22', 'sana@crescenttex.com', 'Google Ads', 'Lahore']);
            fclose($out);
        }, 'sales_crm_day_shift_leads.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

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
            fputcsv($handle, ['Spreadsheet Row #', 'Company Name', 'Contact Number', 'Issue Status', 'Failure Reason']);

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

    protected function findDuplicateLead(string $phoneNorm, ?string $email): ?Lead
    {
        $phoneVariants = NormalizationService::phoneMatchVariants($phoneNorm);

        if (!empty($phoneVariants)) {
            $phoneDuplicate = Lead::with(['assignedSalesPerson', 'assignedBooker', 'additionalPhones'])
                ->whereAnyPhoneMatches($phoneVariants)
                ->first();

            if ($phoneDuplicate) {
                return $phoneDuplicate;
            }
        }

        if (!empty($email)) {
            return Lead::with(['assignedSalesPerson', 'assignedBooker'])
                ->where('email', $email)
                ->whereNotIn('status', ['deal_lost'])
                ->first();
        }

        return null;
    }
}
