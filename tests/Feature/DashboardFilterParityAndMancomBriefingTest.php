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

class DashboardFilterParityAndMancomBriefingTest extends TestCase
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
        /** @var User $user */
        $user = User::factory()->create(array_merge([
            'is_active' => true,
            'approval_status' => 'approved',
        ], $attributes));
        $user->assignRole($role);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractChartPayload(string $html): array
    {
        $matched = preg_match(
            '/<script type="application\/json" id="bpiAnalyticsChartData">(.*?)<\/script>/s',
            $html,
            $matches
        );
        $this->assertSame(1, $matched, 'Analytics chart JSON script tag must be present in HTML.');

        $decoded = json_decode($matches[1], true);
        $this->assertIsArray($decoded);

        return $decoded;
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
            'window_start' => "{$year}-{$paddedMonth}-01 00:00:00",
            'window_end' => "{$year}-{$paddedMonth}-{$lastDay} 23:59:59",
            'is_active' => false,
            'status' => 'closed',
        ]);
    }

    /**
     * @return array{aed: OperatingUnit, rfo: OperatingUnit, gaa: FundSource, corn: FundSource, exec: User, evaluator: User, admin: User, encoder: User, head: User}
     */
    private function seedBureauFixture(): array
    {
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division', 'is_active' => true]);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I', 'is_active' => true]);

        $exec = $this->createUserWithRole('higher-up');
        $evaluator = $this->createUserWithRole('evaluator');
        $admin = $this->createUserWithRole('admin');
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $aed->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE)
            ?? FundSource::factory()->create(['code' => 'GAA', 'name' => 'Regular GAA', 'is_active' => true]);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);

        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS', 'name' => 'Crop Mechanization']);
        $kpiAed = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'AED Harvester Audits',
        ]);
        $kpiRfo = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $rfo->id,
            'name' => 'RFO1 Corn Mill Certifications',
        ]);

        $zeroMonths = [];
        for ($m = 1; $m <= 12; $m++) {
            $zeroMonths["m{$m}_target"] = 0;
        }

        $planAed = Bed2Plan::factory()->approved()->create(array_merge($zeroMonths, [
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiAed->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'm1_target' => 10,
            'm2_target' => 20,
            'm4_target' => 10,
            'q1_target' => 30,
            'q2_target' => 10,
            'q3_target' => 0,
            'q4_target' => 0,
            'annual_target' => 40,
        ]));

        $planRfo = Bed2Plan::factory()->approved()->create(array_merge($zeroMonths, [
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiRfo->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
            'm1_target' => 10,
            'q1_target' => 10,
            'q2_target' => 0,
            'q3_target' => 0,
            'q4_target' => 0,
            'annual_target' => 10,
        ]));

        $pJan = $this->createReportingPeriod(2026, 1);
        $pFeb = $this->createReportingPeriod(2026, 2);
        $pApr = $this->createReportingPeriod(2026, 4);

        // Evaluated Jan (GAA AED 10/10) & Evaluated Jan (CORN RFO1 5/10 slippage)
        $repAedJan = MonthlyReport::create([
            'operating_unit_id' => $aed->id, 'reporting_period_id' => $pJan->id, 'fund_source_id' => $gaa->id,
            'year' => 2026, 'month' => 1, 'status' => 'evaluated',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $repAedJan->id, 'bed2_plan_id' => $planAed->id, 'performance_indicator_id' => $kpiAed->id,
            'target' => 10, 'actual' => 10, 'variance' => 0, 'slippage_rate' => 0, 'status' => 'on_track',
        ]);

        $repRfoJan = MonthlyReport::create([
            'operating_unit_id' => $rfo->id, 'reporting_period_id' => $pJan->id, 'fund_source_id' => $corn->id,
            'year' => 2026, 'month' => 1, 'status' => 'evaluated',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $repRfoJan->id, 'bed2_plan_id' => $planRfo->id, 'performance_indicator_id' => $kpiRfo->id,
            'target' => 10, 'actual' => 5, 'variance' => -5, 'slippage_rate' => 50, 'status' => 'critical_slippage',
            'root_cause' => 'Monsoon flood stalled RFO1 corn mill audit',
            'immediate_correction' => 'Dispatched backup field audit inspector',
            'preventative_action' => 'Schedule dry-season pre-audits early',
        ]);

        // Evaluated Feb (GAA AED 20/20)
        $repAedFeb = MonthlyReport::create([
            'operating_unit_id' => $aed->id, 'reporting_period_id' => $pFeb->id, 'fund_source_id' => $gaa->id,
            'year' => 2026, 'month' => 2, 'status' => 'evaluated',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $repAedFeb->id, 'bed2_plan_id' => $planAed->id, 'performance_indicator_id' => $kpiAed->id,
            'target' => 20, 'actual' => 20, 'variance' => 0, 'slippage_rate' => 0, 'status' => 'on_track',
        ]);

        // Submitted (unvalidated) Apr Q2 (GAA AED 6/10 = 60%)
        $repAedApr = MonthlyReport::create([
            'operating_unit_id' => $aed->id, 'reporting_period_id' => $pApr->id, 'fund_source_id' => $gaa->id,
            'year' => 2026, 'month' => 4, 'status' => 'submitted',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $repAedApr->id, 'bed2_plan_id' => $planAed->id, 'performance_indicator_id' => $kpiAed->id,
            'target' => 10, 'actual' => 6, 'variance' => -4, 'slippage_rate' => 40, 'status' => 'critical_slippage',
            'root_cause' => 'Unvalidated April pump delay',
        ]);

        return compact('aed', 'rfo', 'gaa', 'corn', 'exec', 'evaluator', 'admin', 'encoder', 'head');
    }

    public function test_evaluator_and_admin_dashboards_render_full_filter_bar_and_slice_analytics_like_executive(): void
    {
        $fx = $this->seedBureauFixture();

        $dashboards = [
            ['route' => 'evaluator.dashboard', 'user' => $fx['evaluator'], 'title' => 'Evaluator Data Control Bar'],
            ['route' => 'admin.dashboard', 'user' => $fx['admin'], 'title' => 'Admin Data Control Bar'],
        ];

        foreach ($dashboards as $dash) {
            // 1) Per-OU Slice: AED only
            $ouResp = $this->actingAs($dash['user'])->get(route($dash['route'], [
                'year' => 2026,
                'operating_unit_id' => $fx['aed']->id,
            ]));
            $ouResp->assertOk()
                ->assertSee($dash['title'])
                ->assertSee('PMO Validated Only')
                ->assertSee('Print ManCom Briefing')
                ->assertDontSee('Monsoon flood stalled RFO1 corn mill audit');
            $ouPayload = $this->extractChartPayload($ouResp->getContent());
            $this->assertSame(['AED'], collect($ouPayload['ou_performance'])->pluck('code')->all());

            // 2) Quarterly Q1 slice excludes April unvalidated report
            $q1Resp = $this->actingAs($dash['user'])->get(route($dash['route'], [
                'year' => 2026,
                'period_type' => 'quarter',
                'quarter' => 1,
            ]));
            $q1Resp->assertOk()
                ->assertSee('Export Q1 BAR-1 .xlsx')
                ->assertSee('Monsoon flood stalled RFO1 corn mill audit')
                ->assertDontSee('Unvalidated April pump delay');
            $q1Payload = $this->extractChartPayload($q1Resp->getContent());
            $this->assertSame(['Jan', 'Feb', 'Mar'], collect($q1Payload['monthly_trend'])->pluck('short')->all());
            $this->assertSame(87.5, (float) $q1Payload['accomplishment_pct']);

            // 3) Monthly Feb slice
            $febResp = $this->actingAs($dash['user'])->get(route($dash['route'], [
                'year' => 2026,
                'period_type' => 'month',
                'month' => 2,
            ]));
            $febResp->assertOk()->assertSee('Export February .xlsx');
            $febPayload = $this->extractChartPayload($febResp->getContent());
            $this->assertSame(['Feb'], collect($febPayload['monthly_trend'])->pluck('short')->all());
            $this->assertSame(100.0, (float) $febPayload['accomplishment_pct']);

            // 4) Per-Fund-Source CORN slice
            $cornResp = $this->actingAs($dash['user'])->get(route($dash['route'], [
                'year' => 2026,
                'fund_source_id' => $fx['corn']->id,
            ]));
            $cornPayload = $this->extractChartPayload($cornResp->getContent());
            $this->assertSame(50.0, (float) $cornPayload['accomplishment_pct']);

            // 5) Validated Only toggle on Q2 excludes submitted April report vs includes it when off
            $q2ValidatedPayload = $this->extractChartPayload(
                $this->actingAs($dash['user'])->get(route($dash['route'], [
                    'year' => 2026,
                    'period_type' => 'quarter',
                    'quarter' => 2,
                    'validated_only' => 1,
                ]))->assertOk()->getContent()
            );
            $this->assertSame(0.0, (float) $q2ValidatedPayload['accomplishment_pct']);

            $q2AllPayload = $this->extractChartPayload(
                $this->actingAs($dash['user'])->get(route($dash['route'], [
                    'year' => 2026,
                    'period_type' => 'quarter',
                    'quarter' => 2,
                    'validated_only' => 0,
                ]))->assertOk()->assertSee('Unvalidated April pump delay')->getContent()
            );
            $this->assertSame(60.0, (float) $q2AllPayload['accomplishment_pct']);
        }
    }

    public function test_printable_mancom_executive_briefing_renders_active_slice_and_enforces_rbac(): void
    {
        $fx = $this->seedBureauFixture();

        // Unauthorized roles cannot open the ManCom Executive Briefing print route
        $this->actingAs($fx['encoder'])->get(route('executive.briefing.print'))->assertForbidden();
        $this->actingAs($fx['head'])->get(route('executive.briefing.print'))->assertForbidden();

        // Executive dashboard includes Print ManCom Briefing link preserving active filters
        $execResp = $this->actingAs($fx['exec'])->get(route('executive.dashboard', [
            'year' => 2026,
            'period_type' => 'quarter',
            'quarter' => 1,
            'validated_only' => 1,
        ]));
        $execResp->assertOk()
            ->assertSee('Print ManCom Briefing')
            ->assertSee(route('executive.briefing.print', [
                'year' => 2026,
                'period_type' => 'quarter',
                'quarter' => 1,
                'validated_only' => 1,
            ]));

        // Authorized roles (Executive, Evaluator, Admin) render clean A4 ManCom Briefing for Q1 Validated slice
        foreach ([$fx['exec'], $fx['evaluator'], $fx['admin']] as $viewer) {
            $printResp = $this->actingAs($viewer)->get(route('executive.briefing.print', [
                'year' => 2026,
                'period_type' => 'quarter',
                'quarter' => 1,
                'validated_only' => 1,
            ]));

            $printResp->assertOk()
                ->assertSee('MANAGEMENT COMMITTEE (ManCom) PHYSICAL PERFORMANCE BRIEFING')
                ->assertSee('87.5%')
                ->assertSee('Validated Only')
                ->assertSee('Quarterly Performance Pulse (FY 2026)')
                ->assertSee('Funding Source Breakdown')
                ->assertSee('Operating Unit Delivery Ranking')
                ->assertSee('Monsoon flood stalled RFO1 corn mill audit')
                ->assertDontSee('Unvalidated April pump delay');
        }
    }
}
