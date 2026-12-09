<?php

namespace Tests\Feature;

use App\Models\Bed2Plan;
use App\Models\OperatingUnit;
use App\Models\User;
use App\Services\Spreadsheet\XlsxWorkbook;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class Bed2XlsxImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createUserWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    public function test_encoder_can_download_xlsx_template_and_import_it_without_breaking_csv(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        // 1. Download native Excel (.xlsx) template
        $xlsxRes = $this->actingAs($encoder)->get(route('bed2-plans.import.template.xlsx'));
        $xlsxRes->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xlsxBinary = $xlsxRes->streamedContent();
        $this->assertStringStartsWith('PK', $xlsxBinary);

        // 2. Upload downloaded .xlsx template back to parser
        $xlsxUpload = UploadedFile::fake()->createWithContent('BPI_BED2_Import_Template.xlsx', $xlsxBinary);
        $this->actingAs($encoder)
            ->postJson(route('bed2-plans.import.parse'), ['file' => $xlsxUpload])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('file_type', 'xlsx')
            ->assertJsonPath('sheet_name', 'BED-2 Template')
            ->assertJsonPath('summary.total_rows', 2)
            ->assertJsonPath('summary.maintained_rows', 1)
            ->assertJsonPath('summary.cumulative_rows', 1);

        // 3. Verify CSV template download & import still work cleanly alongside .xlsx
        $csvRes = $this->actingAs($encoder)->get(route('bed2-plans.import.template'));
        $csvRes->assertOk();
        $csvUpload = UploadedFile::fake()->createWithContent('BPI_BED2_Import_Template.csv', $csvRes->streamedContent());
        $this->actingAs($encoder)
            ->postJson(route('bed2-plans.import.parse'), ['file' => $csvUpload])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('file_type', 'csv')
            ->assertJsonPath('summary.total_rows', 2);
    }

    public function test_native_xlsx_importer_auto_detects_bed2_sheet_in_multi_sheet_workbook_and_supports_explicit_sheet_selection(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $workbook = new XlsxWorkbook;

        // Sheet 1: Cover / notes (non-BED2 content)
        $cover = $workbook->addSheet('Cover');
        $cover->setText(1, 1, 'Bureau of Plant Industry — Planning Notes');

        // Sheet 2: Official BED 2 sheet layout with rollup and sub-group phases
        $bed2 = $workbook->addSheet('BED 2 Physical Plan');
        $bed2Rows = [
            ['', '', '', '', '', 'BED 2'],
            ['FY 2026 MONTHLY PHYSICAL PLAN'],
            ['PROGRAM / PROJECTS / ACTIVITIES', 'KEY INDICATORS', 'ANNUAL TARGETS', 'MONTHLY PHYSICAL PLAN'],
            ['', '', '', 'Jan', 'Feb', 'Mar', '1st Quarter', 'Apr', 'May', 'Jun', '2nd Quarter', 'Jul', 'Aug', 'Sep', '3rd Quarter', 'Oct', 'Nov', 'Dec', '4th Quarter'],
            ['II. SUPPORT TO OPERATIONS'],
            ['PRODUCTION FACILITIES MAINTAINED'],
            ['Smart Greenhouse', 'number of facilities maintained', 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1],
            ['III. OPERATIONS'],
            ['TECHNICAL SUPPORT SERVICES PROGRAM'],
            ['OTHER RESEARCH AND DEVELOPMENT ACTIVITIES'],
            ['Continuing', '', 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1],
            ['Mango Fruit Slicer', 'number of ongoing researches', 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1],
            ['', 'Data gathering', 2, '', '', 1, 1, '', '', '', '', '', 1, 1],
            ['', 'Manuscript writing', 1, '', '', '', '', '', '', '', '', 1, 1],
        ];
        foreach ($bed2Rows as $rIdx => $cells) {
            foreach ($cells as $cIdx => $val) {
                if (is_int($val) || is_float($val)) {
                    $bed2->setNumber($cIdx + 1, $rIdx + 1, $val);
                } else {
                    $bed2->setText($cIdx + 1, $rIdx + 1, (string) $val);
                }
            }
        }

        // Sheet 3: Alternate structured targets tab
        $alt = $workbook->addSheet('Alt Targets');
        $altHeaders = ['Program / PAP Name', 'Key Performance Indicator', 'Mode', 'Annual Target', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        foreach ($altHeaders as $cIdx => $h) {
            $alt->setText($cIdx + 1, 1, $h);
        }
        $alt->setText(1, 2, 'III. OPERATIONS');
        $alt->setText(2, 2, 'number of seed certifications issued');
        $alt->setText(3, 2, 'cumulative');
        $alt->setNumber(4, 2, 12);
        for ($m = 1; $m <= 12; $m++) {
            $alt->setNumber(4 + $m, 2, 1);
        }

        $xlsxUpload = UploadedFile::fake()->createWithContent('multi_tab_bed2.xlsx', $workbook->toBinary());

        // Auto-detects "BED 2 Physical Plan"
        $this->actingAs($encoder)
            ->postJson(route('bed2-plans.import.parse'), ['file' => $xlsxUpload])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('file_type', 'xlsx')
            ->assertJsonPath('sheet_name', 'BED 2 Physical Plan')
            ->assertJsonPath('available_sheets', ['Cover', 'BED 2 Physical Plan', 'Alt Targets'])
            ->assertJsonPath('summary.total_rows', 4)
            ->assertJsonPath('summary.maintained_rows', 2)
            ->assertJsonPath('summary.skipped_rollups', 1)
            ->assertJsonPath('plans.1.sub_group', 'Mango Fruit Slicer')
            ->assertJsonPath('plans.2.m3_target', 1)
            ->assertJsonPath('plans.2.m9_target', 1);

        // Explicit worksheet tab selection loads "Alt Targets"
        $altUpload = UploadedFile::fake()->createWithContent('multi_tab_bed2.xlsx', $workbook->toBinary());
        $this->actingAs($encoder)
            ->postJson(route('bed2-plans.import.parse'), [
                'file' => $altUpload,
                'sheet_name' => 'Alt Targets',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('sheet_name', 'Alt Targets')
            ->assertJsonPath('summary.total_rows', 1)
            ->assertJsonPath('plans.0.indicator_name', 'number of seed certifications issued')
            ->assertJsonPath('plans.0.annual_target', 12);
    }

    public function test_native_xlsx_importer_round_trips_bpi_ipms_bed2_xlsx_export(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $planCumulative = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'target_mode' => Bed2Plan::MODE_CUMULATIVE,
            'annual_target' => 24,
            'q1_target' => 6, 'q2_target' => 6, 'q3_target' => 6, 'q4_target' => 6,
            'm1_target' => 2, 'm2_target' => 2, 'm3_target' => 2,
            'm4_target' => 2, 'm5_target' => 2, 'm6_target' => 2,
            'm7_target' => 2, 'm8_target' => 2, 'm9_target' => 2,
            'm10_target' => 2, 'm11_target' => 2, 'm12_target' => 2,
        ]);

        $planMaintained = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'target_mode' => Bed2Plan::MODE_MAINTAINED,
            'annual_target' => 5,
            'q1_target' => 5, 'q2_target' => 5, 'q3_target' => 5, 'q4_target' => 5,
            'm1_target' => 5, 'm2_target' => 5, 'm3_target' => 5,
            'm4_target' => 5, 'm5_target' => 5, 'm6_target' => 5,
            'm7_target' => 5, 'm8_target' => 5, 'm9_target' => 5,
            'm10_target' => 5, 'm11_target' => 5, 'm12_target' => 5,
        ]);

        $exportRes = $this->actingAs($encoder)
            ->get(route('bed2-plans.export.xlsx', ['year' => 2026]));
        $exportRes->assertOk();

        $roundTripUpload = UploadedFile::fake()->createWithContent('exported_bed2.xlsx', $exportRes->streamedContent());

        $parseRes = $this->actingAs($encoder)
            ->postJson(route('bed2-plans.import.parse'), ['file' => $roundTripUpload]);

        $parseRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('file_type', 'xlsx')
            ->assertJsonPath('summary.total_rows', 2)
            ->assertJsonPath('summary.cumulative_rows', 1)
            ->assertJsonPath('summary.maintained_rows', 1);

        $plans = collect($parseRes->json('plans'));
        $importedCum = $plans->firstWhere('indicator_name', $planCumulative->performanceIndicator->name);
        $importedMaint = $plans->firstWhere('indicator_name', $planMaintained->performanceIndicator->name);

        $this->assertNotNull($importedCum);
        $this->assertSame(Bed2Plan::MODE_CUMULATIVE, $importedCum['target_mode']);
        $this->assertEquals(24.0, (float) $importedCum['annual_target']);
        $this->assertEquals(2.0, (float) $importedCum['m1_target']);

        $this->assertNotNull($importedMaint);
        $this->assertSame(Bed2Plan::MODE_MAINTAINED, $importedMaint['target_mode']);
        $this->assertEquals(5.0, (float) $importedMaint['annual_target']);
        $this->assertEquals(5.0, (float) $importedMaint['m12_target']);
    }

    public function test_native_xlsx_importer_reads_shared_strings_and_rejects_corrupt_xlsx(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        // Build a minimal OOXML .xlsx file using Excel sharedStrings.xml (t="s") + sparse cells
        $tempZipPath = storage_path('framework/cache/test_shared_strings_'.uniqid('', true).'.xlsx');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets><sheet name="BED-2 Sheet" sheetId="1" r:id="rId1"/></sheets>
</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
</Relationships>');

        $sharedStringsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="10" uniqueCount="10">
  <si><t>Program / PAP Name</t></si>
  <si><t>Key Performance Indicator</t></si>
  <si><t>Mode</t></si>
  <si><t>Annual Target</t></si>
  <si><t>Jan</t></si>
  <si><t>Jun</t></si>
  <si><t>Dec</t></si>
  <si><r><t>II. SUPPORT TO </t></r><r><t>OPERATIONS</t></r></si>
  <si><t>number of accredited laboratories</t></si>
  <si><t>cumulative</t></si>
</sst>';
        $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);

        $sheet1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <sheetData>
    <row r="1">
      <c r="A1" t="s"><v>0</v></c>
      <c r="B1" t="s"><v>1</v></c>
      <c r="C1" t="s"><v>2</v></c>
      <c r="D1" t="s"><v>3</v></c>
      <c r="E1" t="s"><v>4</v></c>
      <c r="G1" t="s"><v>5</v></c>
      <c r="I1" t="s"><v>6</v></c>
    </row>
    <row r="2">
      <c r="A2" t="s"><v>7</v></c>
      <c r="B2" t="s"><v>8</v></c>
      <c r="C2" t="s"><v>9</v></c>
      <c r="E2"><v>2</v></c>
      <c r="G2"><v>3</v></c>
      <c r="I2"><v>4</v></c>
    </row>
  </sheetData>
</worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
        $zip->close();

        $binary = (string) file_get_contents($tempZipPath);
        @unlink($tempZipPath);

        $sharedUpload = UploadedFile::fake()->createWithContent('excel_shared_strings.xlsx', $binary);
        $this->actingAs($encoder)
            ->postJson(route('bed2-plans.import.parse'), ['file' => $sharedUpload])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('plans.0.program_name', 'II. SUPPORT TO OPERATIONS')
            ->assertJsonPath('plans.0.indicator_name', 'number of accredited laboratories')
            ->assertJsonPath('plans.0.m1_target', 2)
            ->assertJsonPath('plans.0.m6_target', 3)
            ->assertJsonPath('plans.0.m12_target', 4)
            ->assertJsonPath('plans.0.annual_target', 9);

        // Corrupt non-ZIP .xlsx returns 422 gracefully
        $corruptUpload = UploadedFile::fake()->createWithContent('corrupt.xlsx', 'NOT-A-VALID-ZIP-FILE');
        $this->actingAs($encoder)
            ->postJson(route('bed2-plans.import.parse'), ['file' => $corruptUpload])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Create view exposes Excel + CSV upload UI and template link
        $this->actingAs($encoder)
            ->get(route('bed2-plans.create', ['year' => 2026]))
            ->assertOk()
            ->assertSee('Import Excel / CSV')
            ->assertSee(route('bed2-plans.import.template.xlsx'), false)
            ->assertSee('accept=".xlsx,.csv,.tsv,.txt"', false);
    }
}
