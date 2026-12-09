<?php

namespace Tests\Feature;

use App\Models\Bed2Plan;
use App\Models\FundSource;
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

class QuarterlyBar1AndConsolidatedBed2Test extends TestCase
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
        $user = User::factory()->create($attributes);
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

    public function test_consolidated_bed2_print_and_csv_support_per_banner_and_bureau_wide_for_pmo_while_isolating_encoders(): void
    {
        $evaluator = $this->createUserWithRole('evaluator');
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
        $corn = FundSource::factory()->create([
            'code' => 'CORN',
            'name' => 'National Corn Program',
            'is_active' => true,
        ]);

        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS', 'name' => 'Crop Productivity']);

        $aedGaaKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'GAA Baseline Tractors Inspected',
        ]);
        $aedCornKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'CORN Banner AED Harvesters Deployed',
        ]);
        $rfoCornKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $rfo->id,
            'name' => 'CORN Banner RFO1 Dryers Assisted',
        ]);

        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $aedGaaKpi->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
        ]);
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $aedCornKpi->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
        ]);
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $rfoCornKpi->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
        ]);

        // Index toolbar exposes consolidated export URL when PMO selects all operating units.
        $this->actingAs($evaluator)
            ->get(route('bed2-plans.index', ['year' => 2026, 'operating_unit_id' => 'all', 'fund_source_id' => $corn->id]))
            ->assertOk()
            ->assertSee(route('bed2-plans.export.print', ['year' => 2026, 'operating_unit_id' => 'all', 'fund_source_id' => $corn->id]))
            ->assertSee(route('bed2-plans.export.csv', ['year' => 2026, 'operating_unit_id' => 'all', 'fund_source_id' => $corn->id]));

        // Per-Banner Consolidated Print Preview (All OUs + CORN only).
        $this->actingAs($evaluator)
            ->get(route('bed2-plans.export.print', [
                'year' => 2026,
                'operating_unit_id' => 'all',
                'fund_source_id' => $corn->id,
            ]))
            ->assertOk()
            ->assertSee('Banner Consolidated')
            ->assertSee('All Covered Operating Units')
            ->assertSee('BED-2 Baseline Sign-Off Summary')
            ->assertSee('CORN Banner AED Harvesters Deployed')
            ->assertSee('CORN Banner RFO1 Dryers Assisted')
            ->assertDontSee('GAA Baseline Tractors Inspected');

        // Per-Banner Consolidated CSV filename and content.
        $bannerCsvResponse = $this->actingAs($evaluator)
            ->get(route('bed2-plans.export.csv', [
                'year' => 2026,
                'operating_unit_id' => 'all',
                'fund_source_id' => $corn->id,
            ]));
        $bannerCsvResponse->assertOk();
        $this->assertStringContainsString(
            'BED-2_Physical_Plan_ALL-OUS_CORN_2026.csv',
            (string) $bannerCsvResponse->headers->get('content-disposition'),
        );
        $bannerCsv = $bannerCsvResponse->streamedContent();
        $this->assertStringContainsString('Operating Unit', $bannerCsv);
        $this->assertStringContainsString('Funding Source', $bannerCsv);
        $this->assertStringContainsString('CORN Banner AED Harvesters Deployed', $bannerCsv);
        $this->assertStringContainsString('CORN Banner RFO1 Dryers Assisted', $bannerCsv);
        $this->assertStringNotContainsString('GAA Baseline Tractors Inspected', $bannerCsv);

        // Bureau-Wide Consolidated Print Preview & CSV (All OUs + All Fund Sources).
        $this->actingAs($evaluator)
            ->get(route('bed2-plans.export.print', [
                'year' => 2026,
                'operating_unit_id' => 'all',
            ]))
            ->assertOk()
            ->assertSee('Bureau-Wide Consolidated')
            ->assertSee('GAA Baseline Tractors Inspected')
            ->assertSee('CORN Banner AED Harvesters Deployed')
            ->assertSee('CORN Banner RFO1 Dryers Assisted');

        $bureauCsvResponse = $this->actingAs($evaluator)
            ->get(route('bed2-plans.export.csv', [
                'year' => 2026,
                'operating_unit_id' => 'all',
            ]));
        $bureauCsvResponse->assertOk();
        $this->assertStringContainsString(
            'BED-2_Physical_Plan_BUREAU_ALL-FUNDS_2026.csv',
            (string) $bureauCsvResponse->headers->get('content-disposition'),
        );
        $bureauCsv = $bureauCsvResponse->streamedContent();
        $this->assertStringContainsString('GAA Baseline Tractors Inspected', $bureauCsv);
        $this->assertStringContainsString('CORN Banner AED Harvesters Deployed', $bureauCsv);
        $this->assertStringContainsString('CORN Banner RFO1 Dryers Assisted', $bureauCsv);

        // Non-privileged encoder requesting operating_unit_id=all stays strictly locked to AED.
        $this->actingAs($encoder)
            ->get(route('bed2-plans.export.print', [
                'year' => 2026,
                'operating_unit_id' => 'all',
            ]))
            ->assertOk()
            ->assertSee('GAA Baseline Tractors Inspected')
            ->assertSee('CORN Banner AED Harvesters Deployed')
            ->assertDontSee('All Covered Operating Units')
            ->assertDontSee('CORN Banner RFO1 Dryers Assisted');

        $encoderCsvResponse = $this->actingAs($encoder)
            ->get(route('bed2-plans.export.csv', [
                'year' => 2026,
                'operating_unit_id' => 'all',
            ]));
        $encoderCsvResponse->assertOk();
        $this->assertStringContainsString(
            'BED-2_Physical_Plan_AED_2026.csv',
            (string) $encoderCsvResponse->headers->get('content-disposition'),
        );
        $this->assertStringNotContainsString('CORN Banner RFO1 Dryers Assisted', $encoderCsvResponse->streamedContent());
    }

    public function test_quarterly_bar1_computes_cumulative_and_maintained_actuals_validated_filter_and_exports(): void
    {
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id]);
        $evaluator = $this->createUserWithRole('evaluator');
        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);

        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS', 'name' => 'Seed Testing']);
        $cumKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'Seed Samples Tested (Cumulative)',
        ]);
        $maintKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'Accredited Labs Maintained (Recurring)',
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
            'q2_target' => 30.00,
            'q3_target' => 20.00,
            'q4_target' => 20.00,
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
            'q2_target' => 95.00,
            'q3_target' => 95.00,
            'q4_target' => 95.00,
            'm1_target' => 95.00,
            'm2_target' => 95.00,
            'm3_target' => 95.00,
            'm4_target' => 95.00,
        ]);

        $jan = $this->createReportingPeriod(2026, 1);
        $feb = $this->createReportingPeriod(2026, 2);
        $apr = $this->createReportingPeriod(2026, 4);

        $janReport = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        $febReport = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $feb->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 2,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        $aprSubmittedReport = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $apr->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 4,
            'status' => 'submitted',
            'submitted_by' => $encoder->id,
        ]);

        // Cumulative Q1 validated actuals: Jan 12 + Feb 15 = 27 (vs Q1 target 30, variance -3).
        MonthlyReportItem::create([
            'monthly_report_id' => $janReport->id,
            'bed2_plan_id' => $cumPlan->id,
            'performance_indicator_id' => $cumKpi->id,
            'target' => 10,
            'actual' => 12,
            'variance' => 2,
            'slippage_rate' => 0,
            'status' => 'on_track',
            'root_cause' => 'Initial batch surge',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $febReport->id,
            'bed2_plan_id' => $cumPlan->id,
            'performance_indicator_id' => $cumKpi->id,
            'target' => 10,
            'actual' => 15,
            'variance' => 5,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $aprSubmittedReport->id,
            'bed2_plan_id' => $cumPlan->id,
            'performance_indicator_id' => $cumKpi->id,
            'target' => 10,
            'actual' => 20,
            'variance' => 10,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        // Maintained Q1 validated actuals: Jan 90, Feb 98 -> Selected latest month in Q1 = 98 (NOT 90+98=188).
        MonthlyReportItem::create([
            'monthly_report_id' => $janReport->id,
            'bed2_plan_id' => $maintPlan->id,
            'performance_indicator_id' => $maintKpi->id,
            'target' => 95,
            'actual' => 90,
            'variance' => -5,
            'slippage_rate' => -5.26,
            'status' => 'caution',
            'root_cause' => 'Delay in lab supplies',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $febReport->id,
            'bed2_plan_id' => $maintPlan->id,
            'performance_indicator_id' => $maintKpi->id,
            'target' => 95,
            'actual' => 98,
            'variance' => 3,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $aprSubmittedReport->id,
            'bed2_plan_id' => $maintPlan->id,
            'performance_indicator_id' => $maintKpi->id,
            'target' => 95,
            'actual' => 96,
            'variance' => 1,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        // 1) Web view Focused Q1 with default PMO Validated Only = 1.
        $this->actingAs($evaluator)
            ->get(route('quarterly-reports.index', [
                'year' => 2026,
                'quarter' => 1,
                'operating_unit_id' => $aed->id,
                'fund_source_id' => $gaa->id,
            ]))
            ->assertOk()
            ->assertSee('Quarterly DBM BAR No. 1 Report')
            ->assertSee('Q1 Monthly Actuals')
            ->assertSee('Seed Samples Tested (Cumulative)')
            ->assertSee('Accredited Labs Maintained (Recurring)')
            ->assertSee('Delay in lab supplies');

        // 2) Full-Year CSV with validated_only=1 excludes April's unvalidated submission.
        $validatedCsvResp = $this->actingAs($evaluator)
            ->get(route('quarterly-reports.export.csv', [
                'year' => 2026,
                'quarter' => 'all',
                'operating_unit_id' => $aed->id,
                'fund_source_id' => $gaa->id,
                'validated_only' => 1,
            ]));
        $validatedCsvResp->assertOk();
        $this->assertStringContainsString(
            'DBM-BAR1-AED-GAA-FY2026-FULL-YEAR.csv',
            (string) $validatedCsvResp->headers->get('content-disposition'),
        );
        $validatedCsv = $validatedCsvResp->streamedContent();
        // Cumulative row: Q1 Target 30.00, Q1 Actual 27.00, Q1 Variance -3.00, Q2 Target 30.00, Q2 Actual 0.00
        $this->assertStringContainsString('30.00,27.00,-3.00,30.00,0.00', $validatedCsv);
        // Maintained row: Q1 Target 95.00, Q1 Actual 98.00 (latest Q1 month), Q1 Variance 3.00, Q2 Target 95.00, Q2 Actual 0.00
        $this->assertStringContainsString('95.00,98.00,3.00,95.00,0.00', $validatedCsv);
        $this->assertStringNotContainsString('188.00', $validatedCsv);

        // 3) Full-Year CSV with validated_only=0 includes April's submitted actuals in Q2 and YTD.
        $unvalidatedCsvResp = $this->actingAs($evaluator)
            ->get(route('quarterly-reports.export.csv', [
                'year' => 2026,
                'quarter' => 'all',
                'operating_unit_id' => $aed->id,
                'fund_source_id' => $gaa->id,
                'validated_only' => 0,
            ]));
        $unvalidatedCsvResp->assertOk();
        $unvalidatedCsv = $unvalidatedCsvResp->streamedContent();
        // Cumulative row now has Q2 Actual 20.00 and YTD Actual 47.00.
        $this->assertStringContainsString('30.00,27.00,-3.00,30.00,20.00,-10.00', $unvalidatedCsv);
        $this->assertStringContainsString('100.00,47.00,47.0%,-53.00', $unvalidatedCsv);
        // Maintained row now has Q2 Actual 96.00 and YTD Actual 96.00 (latest reported month up to Q4 = Apr's 96).
        $this->assertStringContainsString('95.00,98.00,3.00,95.00,96.00,1.00', $unvalidatedCsv);

        // 4) Print BAR-1 works for both Full Year and Q1 views.
        $this->actingAs($evaluator)
            ->get(route('quarterly-reports.export.print', [
                'year' => 2026,
                'quarter' => 1,
                'operating_unit_id' => $aed->id,
                'fund_source_id' => $gaa->id,
            ]))
            ->assertOk()
            ->assertSee('DBM BAR Form No. 1')
            ->assertSee('Q1 Monthly Actuals');
    }

    public function test_quarterly_bar1_cross_ou_banner_and_bureau_consolidation_and_encoder_isolation(): void
    {
        $evaluator = $this->createUserWithRole('evaluator');
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
        $corn = FundSource::factory()->create([
            'code' => 'CORN',
            'name' => 'National Corn Program',
            'is_active' => true,
        ]);

        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS', 'name' => 'Corn Mechanization']);
        $aedGaaKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'AED GAA Equipment Certified',
        ]);
        $rfoCornKpi = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $rfo->id,
            'name' => 'RFO1 Corn Silos Monitored',
        ]);

        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $aedGaaKpi->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
        ]);
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $rfoCornKpi->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
        ]);

        // Sidebar link and global search navigation surface Quarterly BAR-1.
        $this->actingAs($evaluator)
            ->get(route('quarterly-reports.index', ['year' => 2026, 'operating_unit_id' => 'all']))
            ->assertOk()
            ->assertSee('Quarterly BAR-1')
            ->assertSee('BUREAU-WIDE CONSOLIDATED')
            ->assertSee('AED GAA Equipment Certified')
            ->assertSee('RFO1 Corn Silos Monitored');

        $this->actingAs($evaluator)
            ->getJson(route('global-search', ['q' => 'bar-1']))
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'Quarterly DBM BAR-1 Report',
                'url' => route('quarterly-reports.index'),
            ]);

        // Banner Consolidated (All OUs + CORN): shows RFO1 CORN only, excludes AED GAA.
        $this->actingAs($evaluator)
            ->get(route('quarterly-reports.export.print', [
                'year' => 2026,
                'quarter' => 1,
                'operating_unit_id' => 'all',
                'fund_source_id' => $corn->id,
            ]))
            ->assertOk()
            ->assertSee('Banner Consolidated')
            ->assertSee('RFO1 Corn Silos Monitored')
            ->assertDontSee('AED GAA Equipment Certified');

        // Bureau Consolidated CSV filename.
        $bureauCsvResp = $this->actingAs($evaluator)
            ->get(route('quarterly-reports.export.csv', [
                'year' => 2026,
                'quarter' => 'all',
                'operating_unit_id' => 'all',
            ]));
        $bureauCsvResp->assertOk();
        $this->assertStringContainsString(
            'DBM-BAR1-BUREAU-ALL-FUNDS-FY2026-FULL-YEAR.csv',
            (string) $bureauCsvResp->headers->get('content-disposition'),
        );
        $bureauCsv = $bureauCsvResp->streamedContent();
        $this->assertStringContainsString('Operating Unit', $bureauCsv);
        $this->assertStringContainsString('Funding Source', $bureauCsv);
        $this->assertStringContainsString('AED GAA Equipment Certified', $bureauCsv);
        $this->assertStringContainsString('RFO1 Corn Silos Monitored', $bureauCsv);

        // Non-privileged encoder requesting operating_unit_id=all is locked to AED.
        $this->actingAs($encoder)
            ->get(route('quarterly-reports.index', [
                'year' => 2026,
                'operating_unit_id' => 'all',
            ]))
            ->assertOk()
            ->assertSee('AED GAA Equipment Certified')
            ->assertDontSee('RFO1 Corn Silos Monitored')
            ->assertDontSee('BUREAU-WIDE CONSOLIDATED');

        $encoderCsvResp = $this->actingAs($encoder)
            ->get(route('quarterly-reports.export.csv', [
                'year' => 2026,
                'quarter' => 'all',
                'operating_unit_id' => 'all',
                'fund_source_id' => 'all',
            ]));
        $encoderCsvResp->assertOk();
        $this->assertStringContainsString(
            'DBM-BAR1-AED-ALL-FUNDS-FY2026-FULL-YEAR.csv',
            (string) $encoderCsvResp->headers->get('content-disposition'),
        );
        $this->assertStringNotContainsString('RFO1 Corn Silos Monitored', $encoderCsvResp->streamedContent());
    }
}
