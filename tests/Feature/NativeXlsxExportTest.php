<?php

namespace Tests\Feature;

use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MeansOfVerification;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class NativeXlsxExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function createUserWithRole(string $role, array $attributes = []): User
    {
        /** @var User $user */
        $user = User::factory()->create(array_merge([
            'is_active' => true,
            'approval_status' => 'approved',
        ], $attributes));
        $user->assignRole($role);

        return $user;
    }

    private function createReportingPeriod(int $year, int $month): ReportingPeriod
    {
        $monthName = date('F', mktime(0, 0, 0, $month, 1, $year));
        $lastDay = date('t', mktime(0, 0, 0, $month, 1, $year));
        $paddedMonth = str_pad((string) $month, 2, '0', STR_PAD_LEFT);

        return ReportingPeriod::create([
            'year' => $year,
            'month' => $month,
            'name' => "{$monthName} {$year}",
            'window_start' => "{$year}-{$paddedMonth}-01",
            'window_end' => "{$year}-{$paddedMonth}-{$lastDay}",
            'is_active' => true,
            'status' => 'open',
        ]);
    }

    /**
     * Extract and XML-validate OOXML archive entries from a raw .xlsx binary string.
     *
     * @return array<string, string>
     */
    private function extractXlsxEntries(string $binary): array
    {
        $tempDir = storage_path('framework/cache');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $tempPath = $tempDir.DIRECTORY_SEPARATOR.'test_xlsx_'.uniqid('', true).'.xlsx';
        file_put_contents($tempPath, $binary);

        $zip = new ZipArchive;
        try {
            $opened = $zip->open($tempPath);
            $this->assertTrue($opened === true, 'Generated .xlsx must open cleanly as a Zip archive.');

            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                $content = $zip->getFromIndex($i);
                $this->assertIsString($name);
                $this->assertIsString($content);
                if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                    $xml = @simplexml_load_string($content);
                    $this->assertNotFalse($xml, "OOXML entry [{$name}] must be valid XML.");
                }
                $entries[$name] = $content;
            }
            $zip->close();

            return $entries;
        } finally {
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    public function test_bed2_native_xlsx_exports_valid_ooxml_with_formulas_merges_and_isolation(): void
    {
        $evaluator = $this->createUserWithRole('evaluator');
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);
        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS', 'name' => 'Agricultural Mechanization']);

        $aedGaaKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'AED GAA Tractors Inspected',
        ]);
        $rfoCornKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $rfo->id,
            'name' => 'RFO1 CORN Dryers Validated',
        ]);

        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $aedGaaKpi->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'target_mode' => Bed2Plan::MODE_CUMULATIVE,
        ]);
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $rfoCornKpi->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
            'target_mode' => Bed2Plan::MODE_CUMULATIVE,
        ]);

        // Bureau-wide BED-2 Excel (.xlsx)
        $bureauResp = $this->actingAs($evaluator)
            ->get(route('bed2-plans.export.xlsx', ['year' => 2026, 'operating_unit_id' => 'all']));
        $bureauResp->assertOk();
        $bureauResp->assertHeader(
            'Content-Type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
        $this->assertStringContainsString(
            'BED-2_Physical_Plan_BUREAU_ALL-FUNDS_2026.xlsx',
            (string) $bureauResp->headers->get('content-disposition'),
        );

        $entries = $this->extractXlsxEntries($bureauResp->streamedContent());
        $this->assertArrayHasKey('[Content_Types].xml', $entries);
        $this->assertArrayHasKey('xl/workbook.xml', $entries);
        $this->assertArrayHasKey('xl/styles.xml', $entries);
        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $entries);
        $this->assertArrayHasKey('xl/worksheets/sheet2.xml', $entries);

        $this->assertStringContainsString('BED-2 Physical Plan', $entries['xl/workbook.xml']);
        $this->assertStringContainsString('Summary &amp; Sign-Off', $entries['xl/workbook.xml']);
        $this->assertStringContainsString('<mergeCells', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('state="frozen"', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('<f>SUM(', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('AED GAA Tractors Inspected', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('RFO1 CORN Dryers Validated', $entries['xl/worksheets/sheet1.xml']);

        // Encoder requesting operating_unit_id=all remains locked to AED.
        $encoderResp = $this->actingAs($encoder)
            ->get(route('bed2-plans.export.xlsx', ['year' => 2026, 'operating_unit_id' => 'all']));
        $encoderResp->assertOk();
        $this->assertStringContainsString(
            'BED-2_Physical_Plan_AED_2026.xlsx',
            (string) $encoderResp->headers->get('content-disposition'),
        );
        $encoderEntries = $this->extractXlsxEntries($encoderResp->streamedContent());
        $this->assertStringContainsString('AED GAA Tractors Inspected', $encoderEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringNotContainsString('RFO1 CORN Dryers Validated', $encoderEntries['xl/worksheets/sheet1.xml']);
        $this->assertArrayNotHasKey('xl/worksheets/sheet2.xml', $encoderEntries);
    }

    public function test_monthly_report_native_xlsx_exports_formulas_rca_styles_and_bureau_summary(): void
    {
        $evaluator = $this->createUserWithRole('evaluator');
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);
        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS', 'name' => 'Inspection Services']);

        $aedKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'AED Samples Audited',
        ]);
        $rfoKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $rfo->id,
            'name' => 'RFO1 Warehouses Inspected',
        ]);

        $aedPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $aedKpi->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'm1_target' => 10.00,
            'annual_target' => 120.00,
        ]);
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $rfoKpi->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
            'm1_target' => 15.00,
            'annual_target' => 180.00,
        ]);

        $jan = $this->createReportingPeriod(2026, 1);
        $report = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        $item = MonthlyReportItem::create([
            'monthly_report_id' => $report->id,
            'bed2_plan_id' => $aedPlan->id,
            'performance_indicator_id' => $aedKpi->id,
            'target' => 10.00,
            'actual' => 8.00,
            'variance' => -2.00,
            'slippage_rate' => -20.00,
            'status' => 'caution',
            'root_cause' => 'Inclement weather delayed travel',
            'immediate_correction' => 'Rescheduled inspections',
            'preventative_action' => 'Pre-book regional inspectors',
        ]);
        MeansOfVerification::create([
            'monthly_report_item_id' => $item->id,
            'file_name' => 'inspection_log.pdf',
            'file_path' => 'mov/inspection_log.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 1024,
            'uploaded_by' => $encoder->id,
        ]);

        $resp = $this->actingAs($evaluator)->get(route('monthly-reports.export.xlsx', [
            'year' => 2026,
            'month' => 1,
            'operating_unit_id' => 'all',
            'fund_source_id' => 'all',
        ]));
        $resp->assertOk();
        $this->assertStringContainsString(
            'Monthly-Accomplishment-BUREAU-ALL-FUNDS-FY2026-M1.xlsx',
            (string) $resp->headers->get('content-disposition'),
        );

        $entries = $this->extractXlsxEntries($resp->streamedContent());
        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $entries);
        $this->assertArrayHasKey('xl/worksheets/sheet2.xml', $entries);
        $this->assertStringContainsString('Unit Status Summary', $entries['xl/workbook.xml']);
        $this->assertStringContainsString('<f>IF(', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('Inclement weather delayed travel', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('AED Samples Audited', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('RFO1 Warehouses Inspected', $entries['xl/worksheets/sheet1.xml']);

        // Encoder remains isolated from RFO1.
        $encResp = $this->actingAs($encoder)->get(route('monthly-reports.export.xlsx', [
            'year' => 2026,
            'month' => 1,
            'operating_unit_id' => 'all',
            'fund_source_id' => 'all',
        ]));
        $encResp->assertOk();
        $encEntries = $this->extractXlsxEntries($encResp->streamedContent());
        $this->assertStringContainsString('AED Samples Audited', $encEntries['xl/worksheets/sheet1.xml']);
        $this->assertStringNotContainsString('RFO1 Warehouses Inspected', $encEntries['xl/worksheets/sheet1.xml']);
    }

    public function test_quarterly_bar1_native_xlsx_handles_cumulative_and_maintained_modes_and_links_render(): void
    {
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id]);
        $evaluator = $this->createUserWithRole('evaluator');
        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);

        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS', 'name' => 'Seed Testing']);
        $cumKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'Batches Tested (Cumulative)',
        ]);
        $maintKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'Facilities Maintained (Recurring)',
        ]);

        $cumPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $cumKpi->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'target_mode' => Bed2Plan::MODE_CUMULATIVE,
            'annual_target' => 100.00,
            'q1_target' => 30.00,
        ]);
        $maintPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $maintKpi->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'target_mode' => Bed2Plan::MODE_MAINTAINED,
            'annual_target' => 95.00,
            'q1_target' => 95.00,
        ]);

        $jan = $this->createReportingPeriod(2026, 1);
        $feb = $this->createReportingPeriod(2026, 2);
        $janRep = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        $febRep = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $feb->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 2,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);

        MonthlyReportItem::create([
            'monthly_report_id' => $janRep->id,
            'bed2_plan_id' => $cumPlan->id,
            'performance_indicator_id' => $cumKpi->id,
            'target' => 10,
            'actual' => 12,
            'variance' => 2,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $febRep->id,
            'bed2_plan_id' => $cumPlan->id,
            'performance_indicator_id' => $cumKpi->id,
            'target' => 10,
            'actual' => 15,
            'variance' => 5,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $janRep->id,
            'bed2_plan_id' => $maintPlan->id,
            'performance_indicator_id' => $maintKpi->id,
            'target' => 95,
            'actual' => 90,
            'variance' => -5,
            'slippage_rate' => -5.26,
            'status' => 'caution',
            'root_cause' => 'Sensor calibration delayed',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $febRep->id,
            'bed2_plan_id' => $maintPlan->id,
            'performance_indicator_id' => $maintKpi->id,
            'target' => 95,
            'actual' => 98,
            'variance' => 3,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        // Index UI pages expose Excel (.xlsx) buttons
        $this->actingAs($evaluator)
            ->get(route('bed2-plans.index', ['year' => 2026, 'operating_unit_id' => $aed->id, 'fund_source_id' => $gaa->id]))
            ->assertOk()
            ->assertSee('Excel (.xlsx)');
        $this->actingAs($evaluator)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 1, 'operating_unit_id' => $aed->id, 'fund_source_id' => $gaa->id]))
            ->assertOk()
            ->assertSee('Excel (.xlsx)');
        $this->actingAs($evaluator)
            ->get(route('quarterly-reports.index', ['year' => 2026, 'quarter' => 1, 'operating_unit_id' => $aed->id, 'fund_source_id' => $gaa->id]))
            ->assertOk()
            ->assertSee('Excel (.xlsx)');

        // Q1 Focused BAR-1 .xlsx
        $q1Resp = $this->actingAs($evaluator)->get(route('quarterly-reports.export.xlsx', [
            'year' => 2026,
            'quarter' => 1,
            'operating_unit_id' => $aed->id,
            'fund_source_id' => $gaa->id,
            'validated_only' => 1,
        ]));
        $q1Resp->assertOk();
        $this->assertStringContainsString(
            'DBM-BAR1-AED-GAA-FY2026-Q1.xlsx',
            (string) $q1Resp->headers->get('content-disposition'),
        );

        $q1Entries = $this->extractXlsxEntries($q1Resp->streamedContent());
        $q1Xml = $q1Entries['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('<f>SUM(', $q1Xml);
        $this->assertStringContainsString('<v>27</v>', $q1Xml); // Cumulative 12 + 15
        $this->assertStringContainsString('<v>98</v>', $q1Xml); // Maintained latest month 98 (NOT 90+98=188)
        $this->assertStringNotContainsString('<v>188</v>', $q1Xml);
        $this->assertStringContainsString('Sensor calibration delayed', $q1Xml);

        // Full-Year BAR-1 .xlsx
        $fullResp = $this->actingAs($evaluator)->get(route('quarterly-reports.export.xlsx', [
            'year' => 2026,
            'quarter' => 'all',
            'operating_unit_id' => $aed->id,
            'fund_source_id' => $gaa->id,
        ]));
        $fullResp->assertOk();
        $this->assertStringContainsString(
            'DBM-BAR1-AED-GAA-FY2026-FULL-YEAR.xlsx',
            (string) $fullResp->headers->get('content-disposition'),
        );
        $fullEntries = $this->extractXlsxEntries($fullResp->streamedContent());
        $this->assertStringContainsString('DBM BAR FORM NO. 1', $fullEntries['xl/worksheets/sheet1.xml']);
    }
}
