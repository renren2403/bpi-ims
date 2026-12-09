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
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AnalyticsChartsAndNotificationsTest extends TestCase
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
     * Extract embedded #bpiAnalyticsChartData JSON payload from a dashboard HTML response.
     *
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

    public function test_executive_evaluator_and_admin_dashboards_render_interactive_analytics_charts_and_year_filter(): void
    {
        $exec = $this->createUserWithRole('higher-up');
        $evaluator = $this->createUserWithRole('evaluator');
        $admin = $this->createUserWithRole('admin');
        $encoder = $this->createUserWithRole('encoder');

        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division', 'is_active' => true]);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I', 'is_active' => true]);
        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);

        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS', 'name' => 'Food Production']);
        $kpi1 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $aed->id]);
        $kpi2 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $rfo->id]);

        $planAed = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpi1->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'm1_target' => 20.00,
        ]);
        $planRfo = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpi2->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
            'm1_target' => 10.00,
        ]);

        $jan = $this->createReportingPeriod(2026, 1);
        $aedRep = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        $rfoRep = MonthlyReport::create([
            'operating_unit_id' => $rfo->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);

        // AED GAA: 100% on_track (20/20); RFO1 CORN: 70% critical_slippage (7/10)
        MonthlyReportItem::create([
            'monthly_report_id' => $aedRep->id,
            'bed2_plan_id' => $planAed->id,
            'performance_indicator_id' => $kpi1->id,
            'target' => 20,
            'actual' => 20,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $rfoRep->id,
            'bed2_plan_id' => $planRfo->id,
            'performance_indicator_id' => $kpi2->id,
            'target' => 10,
            'actual' => 7,
            'variance' => -3,
            'slippage_rate' => -30,
            'status' => 'critical_slippage',
        ]);

        foreach (['executive.dashboard' => $exec, 'evaluator.dashboard' => $evaluator, 'admin.dashboard' => $admin] as $routeName => $viewer) {
            $resp = $this->actingAs($viewer)->get(route($routeName, ['year' => 2026]));
            $resp->assertOk();
            $resp->assertSee('Executive &amp; Evaluator Visual Analytics', false);
            $resp->assertSee('bpiMonthlyTrajectoryChart');
            $resp->assertSee('bpiStatusDonutChart');
            $resp->assertSee('bpiFundSourceChart');
            $resp->assertSee('bpiOuRankingChart');

            $payload = $this->extractChartPayload($resp->getContent());
            $this->assertSame(2026, $payload['year']);
            $this->assertSame(90.0, (float) $payload['accomplishment_pct']); // (20+7)/(20+10) = 90.0%
            $this->assertSame(1, $payload['status_distribution']['on_track']);
            $this->assertSame(1, $payload['status_distribution']['critical']);

            $fsCodes = collect($payload['fund_source_breakdown'])->pluck('code')->all();
            $this->assertContains('GAA', $fsCodes);
            $this->assertContains('CORN', $fsCodes);

            $ouCodes = collect($payload['ou_performance'])->pluck('code')->all();
            $this->assertSame(['AED', 'RFO1'], $ouCodes);
        }

        // Year switching parameter works cleanly on Executive Dashboard
        $prevYearResp = $this->actingAs($exec)->get(route('executive.dashboard', ['year' => 2025]));
        $prevYearResp->assertOk();
        $prevPayload = $this->extractChartPayload($prevYearResp->getContent());
        $this->assertSame(2025, $prevPayload['year']);
        $this->assertSame(0.0, (float) $prevPayload['accomplishment_pct']);
    }

    public function test_workflow_events_create_database_notifications_for_scoped_recipients_only(): void
    {
        Mail::fake();

        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $otherOu = OperatingUnit::factory()->create(['code' => 'OTH', 'name' => 'Other Division']);

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id, 'email' => 'aed.enc@bpi.gov.ph']);
        $aedChief = $this->createUserWithRole('ou-head', ['operating_unit_id' => $aed->id, 'email' => 'aed.chief@bpi.gov.ph']);
        $otherChief = $this->createUserWithRole('ou-head', ['operating_unit_id' => $otherOu->id, 'email' => 'other.chief@bpi.gov.ph']);
        $evaluator = $this->createUserWithRole('evaluator', ['email' => 'pmo.eval@bpi.gov.ph']);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $aed->id,
            'year' => 2026,
            'status' => 'draft',
            'submitted_by' => $encoder->id,
        ]);

        // 1. Encoder submits draft BED-2 to Division Chief -> AED Chief receives notification; other Chief does not.
        $this->actingAs($encoder)
            ->post(route('bed2-plans.submit-head', $plan))
            ->assertRedirect();

        $this->assertSame(1, $aedChief->unreadNotifications()->count());
        $this->assertSame(0, $otherChief->unreadNotifications()->count());
        $chiefNotif = $aedChief->unreadNotifications()->firstOrFail();
        $this->assertSame('bed2.submitted_to_head', $chiefNotif->data['event_key']);
        $this->assertSame('indigo', $chiefNotif->data['tone']);

        // 2. Chief endorses to PMO -> Evaluator receives bell notification.
        $this->actingAs($aedChief)
            ->post(route('bed2-plans.batch-head-approve'), ['year' => 2026])
            ->assertSessionHas('status');

        $this->assertSame(1, $evaluator->unreadNotifications()->count());
        $evalNotif = $evaluator->unreadNotifications()->firstOrFail();
        $this->assertSame('bed2.endorsed', $evalNotif->data['event_key']);

        // 3. PMO approves -> Encoder and AED Chief both receive emerald notification.
        $this->actingAs($evaluator)
            ->post(route('bed2-plans.batch-pmo-approve'), ['year' => 2026, 'operating_unit_id' => $aed->id])
            ->assertSessionHas('status');

        $this->assertSame(1, $encoder->unreadNotifications()->count());
        $this->assertSame(2, $aedChief->unreadNotifications()->count());
        $encNotif = $encoder->unreadNotifications()->firstOrFail();
        $this->assertSame('bed2.approved', $encNotif->data['event_key']);
        $this->assertSame('emerald', $encNotif->data['tone']);
    }

    public function test_notification_bell_inbox_mark_read_ownership_mark_all_and_global_search(): void
    {
        Mail::fake();

        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $chief = $this->createUserWithRole('ou-head', ['operating_unit_id' => $aed->id, 'email' => 'chief@bpi.gov.ph']);
        $otherUser = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id, 'email' => 'enc@bpi.gov.ph']);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $aed->id,
            'year' => 2026,
            'status' => 'draft',
            'submitted_by' => $otherUser->id,
        ]);

        $this->actingAs($otherUser)
            ->post(route('bed2-plans.submit-head', $plan))
            ->assertRedirect();

        $notif = $chief->unreadNotifications()->firstOrFail();

        // Topbar renders Notification Bell badge with unread count.
        $this->actingAs($chief)
            ->get(route('head.dashboard'))
            ->assertOk()
            ->assertSee('appNotificationBellBtn')
            ->assertSee('appNotificationUnreadBadge')
            ->assertSee('1 unread');

        // JSON payload for bell endpoint.
        $this->actingAs($chief)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.id', $notif->id);

        // HTML Inbox renders notifications.
        $this->actingAs($chief)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Notifications Inbox')
            ->assertSee('BED-2 Targets Submitted for Endorsement');

        // Global search discovers Notifications Inbox.
        $this->actingAs($chief)
            ->getJson(route('global-search', ['q' => 'notifications']))
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'Notifications Inbox',
                'url' => route('notifications.index'),
            ]);

        // Ownership guard: another user cannot mark chief's notification as read.
        $this->actingAs($otherUser)
            ->post(route('notifications.read', $notif->id))
            ->assertNotFound();

        // Owner marks notification read and redirects to action_url.
        $this->actingAs($chief)
            ->post(route('notifications.read', $notif->id))
            ->assertRedirect($notif->data['action_url']);
        $this->assertSame(0, $chief->unreadNotifications()->count());

        // Mark all as read clears multiple unread notifications.
        $plan2 = Bed2Plan::factory()->create([
            'operating_unit_id' => $aed->id,
            'year' => 2026,
            'status' => 'draft',
            'submitted_by' => $otherUser->id,
        ]);
        $this->actingAs($otherUser)->post(route('bed2-plans.submit-head', $plan2))->assertRedirect();
        $this->assertSame(1, $chief->unreadNotifications()->count());

        $this->actingAs($chief)
            ->postJson(route('notifications.read-all'))
            ->assertOk()
            ->assertJson(['ok' => true, 'unread_count' => 0]);

        $this->assertSame(0, $chief->unreadNotifications()->count());
    }

    public function test_executive_dashboard_slices_data_by_ou_quarter_month_fund_source_and_validated_only(): void
    {
        $exec = $this->createUserWithRole('higher-up');
        $encoder = $this->createUserWithRole('encoder');

        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division', 'is_active' => true]);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I', 'is_active' => true]);
        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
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

        $planAed = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiAed->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'm1_target' => 10,
            'm2_target' => 20,
            'm4_target' => 10,
        ]);
        $planRfo = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiRfo->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
            'm1_target' => 10,
        ]);

        $jan = $this->createReportingPeriod(2026, 1);
        $feb = $this->createReportingPeriod(2026, 2);
        $apr = $this->createReportingPeriod(2026, 4);

        // Jan Q1 Evaluated: AED GAA = 10/10 (100%), RFO1 CORN = 5/10 (50% critical slippage)
        $aedJan = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        $rfoJan = MonthlyReport::create([
            'operating_unit_id' => $rfo->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        // Feb Q1 Evaluated: AED GAA = 20/20 (100%)
        $aedFeb = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $feb->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 2,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        // Apr Q2 Unvalidated ('submitted'): AED GAA = 6/10 (60%)
        $aedApr = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $apr->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 4,
            'status' => 'submitted',
            'submitted_by' => $encoder->id,
        ]);

        MonthlyReportItem::create([
            'monthly_report_id' => $aedJan->id,
            'bed2_plan_id' => $planAed->id,
            'performance_indicator_id' => $kpiAed->id,
            'target' => 10,
            'actual' => 10,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $rfoJan->id,
            'bed2_plan_id' => $planRfo->id,
            'performance_indicator_id' => $kpiRfo->id,
            'target' => 10,
            'actual' => 5,
            'variance' => -5,
            'slippage_rate' => -50,
            'status' => 'critical_slippage',
            'root_cause' => 'Monsoon flood stalled RFO1 corn mill audit',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $aedFeb->id,
            'bed2_plan_id' => $planAed->id,
            'performance_indicator_id' => $kpiAed->id,
            'target' => 20,
            'actual' => 20,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $aedApr->id,
            'bed2_plan_id' => $planAed->id,
            'performance_indicator_id' => $kpiAed->id,
            'target' => 10,
            'actual' => 6,
            'variance' => -4,
            'slippage_rate' => -40,
            'status' => 'critical_slippage',
            'root_cause' => 'Unvalidated April pump delay',
        ]);

        // 1) Per-OU Slice: AED only (excludes RFO1 completely)
        $ouResp = $this->actingAs($exec)->get(route('executive.dashboard', [
            'year' => 2026,
            'operating_unit_id' => $aed->id,
        ]));
        $ouResp->assertOk()
            ->assertSee('Executive Data Control Bar')
            ->assertSee('Top Performing Units')
            ->assertSee('AED Harvester Audits')
            ->assertDontSee('Monsoon flood stalled RFO1 corn mill audit');
        $ouPayload = $this->extractChartPayload($ouResp->getContent());
        $this->assertSame(['AED'], collect($ouPayload['ou_performance'])->pluck('code')->all());

        // 2) Per-Quarter Slice: Q1 (3 months Jan-Mar, excludes Apr unvalidated)
        $q1Resp = $this->actingAs($exec)->get(route('executive.dashboard', [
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
        $this->assertSame(87.5, (float) $q1Payload['accomplishment_pct']); // (10 + 5 + 20) / (10 + 10 + 20) = 35/40 = 87.5%

        // 3) Per-Month Slice: Feb only (1 month -> 100.0%, Monthly .xlsx export link)
        $febResp = $this->actingAs($exec)->get(route('executive.dashboard', [
            'year' => 2026,
            'period_type' => 'month',
            'month' => 2,
        ]));
        $febResp->assertOk()->assertSee('Export February .xlsx');
        $febPayload = $this->extractChartPayload($febResp->getContent());
        $this->assertSame(['Feb'], collect($febPayload['monthly_trend'])->pluck('short')->all());
        $this->assertSame(100.0, (float) $febPayload['accomplishment_pct']);

        // 4) Per-Fund-Source Slice: CORN isolates RFO1 CORN (5/10 = 50.0%)
        $cornResp = $this->actingAs($exec)->get(route('executive.dashboard', [
            'year' => 2026,
            'fund_source_id' => $corn->id,
        ]));
        $cornResp->assertOk()->assertDontSee('AED Harvester Audits');
        $cornPayload = $this->extractChartPayload($cornResp->getContent());
        $this->assertSame(50.0, (float) $cornPayload['accomplishment_pct']);

        // 5) PMO Validated Only on Q2 excludes April 'submitted' report; off includes it
        $q2ValidatedResp = $this->actingAs($exec)->get(route('executive.dashboard', [
            'year' => 2026,
            'period_type' => 'quarter',
            'quarter' => 2,
            'validated_only' => 1,
        ]));
        $q2ValidatedPayload = $this->extractChartPayload($q2ValidatedResp->getContent());
        $this->assertSame(0.0, (float) $q2ValidatedPayload['accomplishment_pct']);

        $q2AllResp = $this->actingAs($exec)->get(route('executive.dashboard', [
            'year' => 2026,
            'period_type' => 'quarter',
            'quarter' => 2,
            'validated_only' => 0,
        ]));
        $q2AllResp->assertOk()->assertSee('Unvalidated April pump delay');
        $q2AllPayload = $this->extractChartPayload($q2AllResp->getContent());
        $this->assertSame(60.0, (float) $q2AllPayload['accomplishment_pct']);
    }

    public function test_ou_head_and_encoder_dashboards_render_division_charts_strictly_scoped_to_their_own_ou(): void
    {
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division', 'is_active' => true]);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I', 'is_active' => true]);

        $aedHead = $this->createUserWithRole('ou-head', ['operating_unit_id' => $aed->id]);
        $aedEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id]);
        $rfoEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $rfo->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS', 'name' => 'Engineering Support']);
        $kpiAed = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $aed->id]);
        $kpiRfo = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $rfo->id]);

        $planAed = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiAed->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'm1_target' => 10,
        ]);
        $planRfo = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiRfo->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'm1_target' => 10,
        ]);

        $jan = $this->createReportingPeriod(2026, 1);
        $aedRep = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
            'submitted_by' => $aedEncoder->id,
        ]);
        $rfoRep = MonthlyReport::create([
            'operating_unit_id' => $rfo->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
            'submitted_by' => $rfoEncoder->id,
        ]);

        // AED = 10/10 (100%), RFO1 = 5/10 (50%)
        MonthlyReportItem::create([
            'monthly_report_id' => $aedRep->id,
            'bed2_plan_id' => $planAed->id,
            'performance_indicator_id' => $kpiAed->id,
            'target' => 10,
            'actual' => 10,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $rfoRep->id,
            'bed2_plan_id' => $planRfo->id,
            'performance_indicator_id' => $kpiRfo->id,
            'target' => 10,
            'actual' => 5,
            'variance' => -5,
            'slippage_rate' => -50,
            'status' => 'critical_slippage',
        ]);

        foreach (['head.dashboard' => $aedHead, 'encoder.dashboard' => $aedEncoder] as $routeName => $viewer) {
            $resp = $this->actingAs($viewer)->get(route($routeName, ['year' => 2026]));
            $resp->assertOk()
                ->assertSee('Division Performance Visuals')
                ->assertSee('bpiDivisionTrendChart')
                ->assertSee('bpiDivisionStatusChart');

            $matched = preg_match(
                '/<script type="application\/json" id="bpiDivisionChartData">(.*?)<\/script>/s',
                $resp->getContent(),
                $matches
            );
            $this->assertSame(1, $matched, 'Division chart JSON script tag must be present.');
            $decoded = json_decode($matches[1], true);
            $this->assertIsArray($decoded);
            $this->assertSame('AED', $decoded['ou_code']);
            $this->assertSame(100.0, (float) $decoded['accomplishment_pct']);
            $this->assertSame(1, $decoded['status_distribution']['on_track']);
            $this->assertSame(0, $decoded['status_distribution']['critical']);
        }
    }
}
