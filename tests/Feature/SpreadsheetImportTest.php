<?php

namespace Tests\Feature;

use App\Models\AlreadyClient;
use App\Models\DncRecord;
use App\Models\Lead;
use App\Models\LeadImportBatch;
use App\Services\NormalizationService;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SpreadsheetImportTest extends TestCase
{
    public function test_booker_can_import_valid_csv_file_and_gets_ownership(): void
    {
        $booker = $this->createBooker();

        $csvContent = "Business Name,Phone No.,City,Area,Campaign/Category,Country,Email Address,Website Link\n"
            . "Nova Cloud Inc,+1 (555) 210-1001,Boston,Back Bay,Electronics,United States,elena@novacloud.io,https://novacloud.io\n"
            . "Vertex AI Labs,03001234567,Lahore,Gulberg,Driving School,Pakistan,marcus@vertexai.io,https://vertexai.io\n";

        $file = UploadedFile::fake()->createWithContent('prospects.csv', $csvContent);

        $previewRes = $this->actingAs($booker)->post(route('leads.import.preview'), [
            'import_file' => $file,
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
        ]);
        $previewRes->assertStatus(200);
        $previewRes->assertSee('Nova Cloud Inc');

        $processRes = $this->actingAs($booker)->post(route('leads.import.process'), [
            'col_business_name' => 'Business Name',
            'col_phone' => 'Phone No.',
            'col_city' => 'City',
            'col_location' => 'Area',
            'col_industry' => 'Campaign/Category',
            'col_country' => 'Country',
            'col_email' => 'Email Address',
            'col_website' => 'Website Link',
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
        ]);

        $processRes->assertRedirect();
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Nova Cloud Inc',
            'assigned_booker_id' => $booker->id,
            'phone' => '+1 (555) 210-1001',
            'phone_normalized' => NormalizationService::normalizePhone('+1 (555) 210-1001'),
            'city' => 'Boston',
            'location' => 'Back Bay',
            'industry' => 'Electronics',
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
        ]);
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Vertex AI Labs',
            'phone' => '03001234567',
            'assigned_booker_id' => $booker->id,
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
        ]);

        $batch = LeadImportBatch::latest()->first();
        $this->assertEquals('CSV', $batch->file_format);
        $this->assertEquals('Google', $batch->source_of_lead);
        $this->assertEquals('Myself', $batch->source_of_person);
        $this->assertEquals(2, $batch->imported_rows);
    }

    public function test_booker_can_import_real_xlsx_workbook_with_multiple_worksheets_and_select_sheet(): void
    {
        $booker = $this->createBooker();

        // Generate a real multi-sheet XLSX file via PhpSpreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Summary');
        $sheet1->fromArray([['Info', 'Note'], ['Instructions', 'Use LeadsQ4 tab']], null, 'A1');

        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('LeadsQ4');
        $sheet2->fromArray([
            ['Business Name', 'Phone No.', 'City', 'Area', 'Campaign/Category', 'Email Address'],
            ['Quantum Robotics', '+1 555-310-9001', 'Austin', 'Tech Park', 'Electronics', 'liam@quantum.io'],
            ['Beacon BioTech', '02079460958', 'London', 'Soho', 'Healthcare Clinics', 'nora@beaconbio.com'],
        ], null, 'A1');
        $sheet2->setCellValueExplicit('B3', '02079460958', DataType::TYPE_STRING);

        $tmpPath = tempnam(sys_get_temp_dir(), 'crm_xlsx_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);
        $uploaded = new UploadedFile($tmpPath, 'multi_sheet_leads.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        // Step 1: Upload XLSX
        $preview = $this->actingAs($booker)->post(route('leads.import.preview'), [
            'import_file' => $uploaded,
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Sales Head',
        ]);
        $preview->assertStatus(200);
        $preview->assertSee('LeadsQ4');

        // Step 2: Switch to second worksheet 'LeadsQ4'
        $sheetRes = $this->actingAs($booker)->post(route('leads.import.sheet'), [
            'sheet_name' => 'LeadsQ4',
        ]);
        $sheetRes->assertStatus(200);
        $sheetRes->assertSee('Quantum Robotics');

        // Step 3: Process import from 'LeadsQ4'
        $processRes = $this->actingAs($booker)->post(route('leads.import.process'), [
            'selected_sheet' => 'LeadsQ4',
            'col_business_name' => 'Business Name',
            'col_phone' => 'Phone No.',
            'col_city' => 'City',
            'col_location' => 'Area',
            'col_industry' => 'Campaign/Category',
            'col_email' => 'Email Address',
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Sales Head',
        ]);
        $processRes->assertRedirect();

        $this->assertDatabaseHas('leads', [
            'business_name' => 'Quantum Robotics',
            'location' => 'Tech Park',
            'city' => 'Austin',
            'industry' => 'Electronics',
            'source_of_lead' => 'LinkedIn',
            'source_of_person' => 'Sales Head',
            'assigned_booker_id' => $booker->id,
        ]);
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Beacon BioTech',
            'phone' => '02079460958',
            'assigned_booker_id' => $booker->id,
        ]);

        $batch = LeadImportBatch::latest()->first();
        $this->assertEquals('XLSX', $batch->file_format);
        $this->assertEquals('LeadsQ4', $batch->selected_sheet);
        $this->assertEquals(2, $batch->imported_rows);

        @unlink($tmpPath);
    }

    public function test_booker_can_import_real_xls_excel97_workbook(): void
    {
        $booker = $this->createBooker();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('LegacyClients');
        $sheet->fromArray([
            ['Business Name', 'Phone No.', 'City', 'Area', 'Campaign/Category'],
            ['Heritage Manufacturing', '+44 20 7946 0958', 'London', 'Camden', 'Driving School'],
        ], null, 'A1');

        $tmpPath = tempnam(sys_get_temp_dir(), 'crm_xls_') . '.xls';
        (new Xls($spreadsheet))->save($tmpPath);
        $uploaded = new UploadedFile($tmpPath, 'legacy_book.xls', 'application/vnd.ms-excel', null, true);

        $preview = $this->actingAs($booker)->post(route('leads.import.preview'), [
            'import_file' => $uploaded,
            'source_of_lead' => 'Facebook',
            'source_of_person' => 'Owner',
        ]);
        $preview->assertStatus(200);
        $preview->assertSee('Heritage Manufacturing');

        $this->actingAs($booker)->post(route('leads.import.process'), [
            'col_business_name' => 'Business Name',
            'col_phone' => 'Phone No.',
            'col_city' => 'City',
            'col_location' => 'Area',
            'col_industry' => 'Campaign/Category',
            'source_of_lead' => 'Facebook',
            'source_of_person' => 'Owner',
        ])->assertRedirect();

        $this->assertDatabaseHas('leads', [
            'business_name' => 'Heritage Manufacturing',
            'phone' => '+44 20 7946 0958',
            'city' => 'London',
            'location' => 'Camden',
            'industry' => 'Driving School',
            'source_of_lead' => 'Facebook',
            'source_of_person' => 'Owner',
            'assigned_booker_id' => $booker->id,
        ]);

        $batch = LeadImportBatch::latest()->first();
        $this->assertEquals('XLS', $batch->file_format);
        @unlink($tmpPath);
    }

    public function test_import_handles_duplicates_dnc_already_clients_invalid_rows_and_downloads_error_report(): void
    {
        $admin = $this->createAdmin();
        $booker1 = $this->createBooker(['name' => 'Alice Original Owner']);
        $booker2 = $this->createBooker(['name' => 'Bob Importer']);

        // Existing lead owned by Booker 1
        Lead::create([
            'business_name' => 'Owned Lead Co',
            'phone' => '+15554001001',
            'phone_normalized' => NormalizationService::normalizePhone('+15554001001'),
            'assigned_booker_id' => $booker1->id,
            'status' => 'contacted',
        ]);

        // DNC record
        DncRecord::create([
            'business_name' => 'Do Not Call Co',
            'phone' => '+15554001002',
            'phone_normalized' => NormalizationService::normalizePhone('+15554001002'),
            'reason' => 'Legal opt-out',
            'added_by' => $admin->id,
            'added_at' => now(),
            'is_active' => true,
        ]);

        // Already Client record
        $wonLead = Lead::create([
            'business_name' => 'Official Client Inc',
            'phone' => '+15554001003',
            'phone_normalized' => NormalizationService::normalizePhone('+15554001003'),
            'status' => 'deal_won',
        ]);
        AlreadyClient::create([
            'lead_id' => $wonLead->id,
            'business_name' => 'Official Client Inc',
            'phone' => '+15554001003',
            'phone_normalized' => NormalizationService::normalizePhone('+15554001003'),
            'approved_deal_amount' => 30000,
            'currency' => 'USD',
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        $csv = "Business Name,Phone No.,City,Area,Campaign/Category,Email Address\n"
            . "Owned Lead Attempt,+15554001001,Boston,Downtown,Electronics,dup@test.com\n"
            . "DNC Attempt,+15554001002,Boston,Downtown,Electronics,dnc@test.com\n"
            . "Already Client Attempt,+15554001003,Boston,Downtown,Electronics,ac@test.com\n"
            . "Missing Phone Co,,Boston,Downtown,Electronics,bad@test.com\n"
            . "Clean Eligible Corp,+15554001009,Boston,Seaport,Electronics,clean@eligible.com\n";

        $file = UploadedFile::fake()->createWithContent('mixed_batch.csv', $csv);
        $this->actingAs($booker2)->post(route('leads.import.preview'), [
            'import_file' => $file,
            'source_of_lead' => 'Instagram',
            'source_of_person' => 'Myself',
        ])->assertStatus(200);
        $this->actingAs($booker2)->post(route('leads.import.process'), [
            'col_business_name' => 'Business Name',
            'col_phone' => 'Phone No.',
            'col_city' => 'City',
            'col_location' => 'Area',
            'col_industry' => 'Campaign/Category',
            'col_email' => 'Email Address',
            'source_of_lead' => 'Instagram',
            'source_of_person' => 'Myself',
        ])->assertRedirect();

        $batch = LeadImportBatch::latest()->first();
        $this->assertEquals(5, $batch->total_rows);
        $this->assertEquals(1, $batch->imported_rows);
        $this->assertEquals(1, $batch->duplicate_rows);
        $this->assertEquals(1, $batch->dnc_blocked_rows);
        $this->assertEquals(1, $batch->already_client_blocked_rows);
        $this->assertEquals(1, $batch->error_rows);

        // Verify existing Booker's name is shown in failure reason (ownership not silently transferred)
        $dupRow = $batch->rows()->where('status', 'duplicate')->first();
        $this->assertStringContainsString('Alice Original Owner', $dupRow->failure_reason);

        // Verify valid row was imported for Booker 2
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Clean Eligible Corp',
            'assigned_booker_id' => $booker2->id,
            'source_of_lead' => 'Instagram',
            'source_of_person' => 'Myself',
        ]);

        // Verify Booker 2 can download Error Report CSV, while Booker 1 receives 403
        $this->actingAs($booker1)->get(route('leads.import.errors', $batch->id))->assertStatus(403);
        $downloadRes = $this->actingAs($booker2)->get(route('leads.import.errors', $batch->id));
        $downloadRes->assertStatus(200);
        $csvOutput = $downloadRes->streamedContent();
        $this->assertStringContainsString('Alice Original Owner', $csvOutput);
        $this->assertStringContainsString('DNC BLOCKED', $csvOutput);
    }

    public function test_import_neutralizes_formula_injection_and_rejects_disguised_files(): void
    {
        $booker = $this->createBooker();

        // 1. Disguised PHP script renamed to .xlsx must be rejected
        $fakeXlsx = UploadedFile::fake()->createWithContent('malicious.xlsx', '<?php system("whoami"); ?>');
        $badRes = $this->actingAs($booker)->post(route('leads.import.preview'), ['import_file' => $fakeXlsx]);
        $badRes->assertSessionHasErrors(['import_file']);

        // 2. Formula injection payloads inside CSV cells must be neutralized while preserving valid international phone numbers
        $csv = "Business Name,Phone No.,City,Area,Campaign/Category,Notes\n"
            . "\"=CMD|' /C calc'!A0 Acme\",+1 (555) 777-8899,Chicago,Loop,Electronics,\"@SUM(1+1) dangerous note\"\n";

        $file = UploadedFile::fake()->createWithContent('formula_test.csv', $csv);
        $this->actingAs($booker)->post(route('leads.import.preview'), [
            'import_file' => $file,
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
        ])->assertStatus(200);
        $this->actingAs($booker)->post(route('leads.import.process'), [
            'col_business_name' => 'Business Name',
            'col_phone' => 'Phone No.',
            'col_city' => 'City',
            'col_location' => 'Area',
            'col_industry' => 'Campaign/Category',
            'col_notes' => 'Notes',
            'source_of_lead' => 'Google',
            'source_of_person' => 'Myself',
        ])->assertRedirect();

        $lead = Lead::latest()->first();
        $this->assertNotNull($lead);
        $this->assertFalse(str_starts_with($lead->business_name, '='));
        $this->assertStringNotContainsString('CMD|', $lead->business_name);
        $this->assertFalse(str_starts_with((string)$lead->notes, '@'));
        // Valid international phone number preserved cleanly!
        $this->assertEquals('+1 (555) 777-8899', $lead->phone);
    }

    public function test_demo_excel_download_and_required_fields_import_with_blank_optional_fields(): void
    {
        $booker = $this->createBooker();

        // 1. Sample Excel download works cleanly
        $this->actingAs($booker)->get(route('leads.import.sample'))->assertStatus(200);

        // 2. Import actual demo Excel file containing required fields + blank optional Country/Email/Website rows
        $demoPath = public_path('samples/sales_crm_demo_leads.xlsx');
        $this->assertFileExists($demoPath);

        $copy1 = tempnam(sys_get_temp_dir(), 'demo_s1_') . '.xlsx';
        copy($demoPath, $copy1);
        $uploaded1 = new UploadedFile($copy1, 'sales_crm_demo_leads.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($booker)->post(route('leads.import.preview'), [
            'import_file' => $uploaded1,
            'source_of_lead' => 'Facebook',
            'source_of_person' => 'Sales Head',
        ])->assertStatus(200);

        $this->actingAs($booker)->post(route('leads.import.process'), [
            'selected_sheet' => 'Booker Leads',
            'col_business_name' => 'Business Name',
            'col_phone' => 'Phone No.',
            'col_city' => 'City',
            'col_location' => 'Area',
            'col_industry' => 'Campaign/Category',
            'col_country' => 'Country',
            'col_email' => 'Email Address',
            'col_website' => 'Website Link',
            'source_of_lead' => 'Facebook',
            'source_of_person' => 'Sales Head',
        ])->assertRedirect();

        $batch = LeadImportBatch::latest()->first();
        $this->assertEquals(5, $batch->imported_rows);
        $this->assertEquals(0, $batch->error_rows);

        // Leading zero & international prefix preserved verbatim as text
        $this->assertDatabaseHas('leads', [
            'business_name' => 'BrightSpark Electronics',
            'phone' => '03001234567',
            'source_of_lead' => 'Facebook',
            'source_of_person' => 'Sales Head',
        ]);
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Apex Driving Academy',
            'phone' => '+44 7911 123456',
            'industry' => 'Driving School',
        ]);
        // Blank optional fields accepted cleanly
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Summit Dental Care',
            'email' => null,
            'website' => null,
        ]);
        $this->assertDatabaseHas('leads', [
            'business_name' => 'Metro Auto Repairs',
            'country' => null,
        ]);

        @unlink($copy1);
    }
}
