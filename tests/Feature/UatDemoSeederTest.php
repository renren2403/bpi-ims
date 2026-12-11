<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\Bed2PlanAmendment;
use App\Models\FundSource;
use App\Models\MeansOfVerification;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\OuHighlight;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
use App\Models\User;
use Database\Seeders\UatDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UatDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $createdMovAbsolutePaths = [];

    protected function tearDown(): void
    {
        foreach ($this->createdMovAbsolutePaths as $absolutePath) {
            if (is_file($absolutePath)) {
                @unlink($absolutePath);
            }
        }

        parent::tearDown();
    }

    public function test_uat_demo_seeder_populates_multi_ou_multi_fund_dataset_and_is_idempotent(): void
    {
        $expectedPdfBefore = $this->predictSamplePdfPaths();

        $this->seed(UatDemoSeeder::class);

        $this->trackNewlyCreatedSamplePdfs($expectedPdfBefore);

        // 1. Multi-fund (GAA, RICE, CORN, HVCDP) across 4 distinct Operating Units (CPMD, NSQCS, NPQSD, BNCRDC)
        foreach (['GAA', 'RICE', 'CORN', 'HVCDP'] as $fundCode) {
            $fund = FundSource::where('code', $fundCode)->firstOrFail();
            $this->assertTrue(
                Bed2Plan::where('year', UatDemoSeeder::FISCAL_YEAR)
                    ->where('fund_source_id', $fund->id)
                    ->exists(),
                "Expected seeded BED-2 plans for fund source {$fundCode}."
            );
        }

        $distinctPlanOus = Bed2Plan::where('year', UatDemoSeeder::FISCAL_YEAR)
            ->distinct()
            ->count('operating_unit_id');
        $this->assertGreaterThanOrEqual(4, $distinctPlanOus);

        $this->assertTrue(Bed2Plan::where('target_mode', Bed2Plan::MODE_CUMULATIVE)->exists());
        $this->assertTrue(Bed2Plan::where('target_mode', Bed2Plan::MODE_MAINTAINED)->exists());
        $this->assertTrue(Bed2Plan::where('status', 'approved')->exists());
        $this->assertTrue(Bed2Plan::where('status', 'submitted_to_head')->exists());

        // 2. Jan-Apr reporting periods with April open
        $this->assertSame(4, ReportingPeriod::where('year', UatDemoSeeder::FISCAL_YEAR)->whereBetween('month', [1, 4])->count());
        $aprilPeriod = ReportingPeriod::where('year', UatDemoSeeder::FISCAL_YEAR)->where('month', 4)->firstOrFail();
        $this->assertTrue($aprilPeriod->isCurrentlyOpen());

        // 3. Monthly reports cover all 5 workflow statuses, RCAs, MOV preview PDF, unlock requests & audit timeline
        foreach (['draft', 'submitted', 'head_approved', 'evaluated', 'returned'] as $status) {
            $this->assertTrue(
                MonthlyReport::where('year', UatDemoSeeder::FISCAL_YEAR)->where('status', $status)->exists(),
                "Expected seeded MonthlyReport in '{$status}' status."
            );
        }

        $this->assertTrue(MonthlyReportItem::where('status', 'caution')->exists());
        $this->assertTrue(MonthlyReportItem::where('status', 'critical_slippage')->exists());
        $this->assertTrue(MonthlyReportItem::whereNotNull('root_cause')->exists());

        $sampleMov = MeansOfVerification::where('file_name', 'CPMD_April_2026_Surveillance_Summary.pdf')->firstOrFail();
        $this->assertFileExists(storage_path('app/'.$sampleMov->file_path));

        $this->assertTrue(UnlockRequest::where('status', 'approved')->exists());
        $this->assertTrue(UnlockRequest::where('status', 'pending')->exists());
        $this->assertGreaterThan(0, AuditLog::where('auditable_type', MonthlyReport::class)->count());

        // 3b. Pre-seeded v1 -> v2 BED-2 amendment + pending amendment + live OU highlights
        $this->assertTrue(Bed2PlanAmendment::where('status', Bed2PlanAmendment::STATUS_APPROVED)->exists());
        $this->assertTrue(Bed2PlanAmendment::where('status', Bed2PlanAmendment::STATUS_PENDING_HEAD)->exists());
        $this->assertTrue(Bed2Plan::where('baseline_version', 2)->whereNotNull('original_annual_target')->exists());
        $this->assertGreaterThanOrEqual(2, OuHighlight::where('is_published', true)->count());

        foreach (['encoder@bpi.gov.ph', 'chief@bpi.gov.ph', 'evaluator@bpi.gov.ph', 'admin@bpi.gov.ph', 'director@bpi.gov.ph'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->assertGreaterThan(0, $user->unreadNotifications()->count(), "Expected unread UAT notification for {$email}.");
        }

        // 4. Re-running UatDemoSeeder is strictly idempotent
        $snapshot = [
            'users' => User::count(),
            'bed2_plans' => Bed2Plan::count(),
            'bed2_plan_amendments' => Bed2PlanAmendment::count(),
            'monthly_reports' => MonthlyReport::count(),
            'monthly_report_items' => MonthlyReportItem::count(),
            'movs' => MeansOfVerification::count(),
            'unlock_requests' => UnlockRequest::count(),
            'ou_highlights' => OuHighlight::count(),
            'audit_logs' => AuditLog::count(),
            'notifications' => DB::table('notifications')->count(),
        ];

        $this->seed(UatDemoSeeder::class);

        $this->assertSame($snapshot, [
            'users' => User::count(),
            'bed2_plans' => Bed2Plan::count(),
            'bed2_plan_amendments' => Bed2PlanAmendment::count(),
            'monthly_reports' => MonthlyReport::count(),
            'monthly_report_items' => MonthlyReportItem::count(),
            'movs' => MeansOfVerification::count(),
            'unlock_requests' => UnlockRequest::count(),
            'ou_highlights' => OuHighlight::count(),
            'audit_logs' => AuditLog::count(),
            'notifications' => DB::table('notifications')->count(),
        ]);
    }

    public function test_all_role_dashboards_and_key_uat_workflows_render_cleanly_after_seeding(): void
    {
        $expectedPdfBefore = $this->predictSamplePdfPaths();

        $this->seed(UatDemoSeeder::class);

        $this->trackNewlyCreatedSamplePdfs($expectedPdfBefore);

        $director = User::where('email', 'director@bpi.gov.ph')->firstOrFail();
        $evaluator = User::where('email', 'evaluator@bpi.gov.ph')->firstOrFail();
        $chief = User::where('email', 'chief@bpi.gov.ph')->firstOrFail();
        $encoder = User::where('email', 'encoder@bpi.gov.ph')->firstOrFail();
        $admin = User::where('email', 'admin@bpi.gov.ph')->firstOrFail();

        $riceFund = FundSource::where('code', 'RICE')->firstOrFail();
        $sampleMov = MeansOfVerification::where('file_name', 'CPMD_April_2026_Surveillance_Summary.pdf')->firstOrFail();

        $this->actingAs($director)
            ->get(route('executive.dashboard'))
            ->assertOk();

        $this->actingAs($evaluator)
            ->get(route('evaluator.dashboard'))
            ->assertOk();
        $this->actingAs($evaluator)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 4]))
            ->assertOk();
        $this->actingAs($evaluator)
            ->get(route('quarterly-reports.index', ['year' => 2026, 'quarter' => 1]))
            ->assertOk();

        $this->actingAs($chief)
            ->get(route('head.dashboard'))
            ->assertOk();
        $this->actingAs($chief)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 4]))
            ->assertOk();
        $this->actingAs($chief)
            ->get(route('bed2-plans.index', ['year' => 2026]))
            ->assertOk();

        $this->actingAs($encoder)
            ->get(route('encoder.dashboard'))
            ->assertOk();
        $this->actingAs($encoder)
            ->get(route('monthly-reports.index', [
                'year' => 2026,
                'month' => 3,
                'fund_source_id' => $riceFund->id,
            ]))
            ->assertOk()
            ->assertSee('Returned for Revision')
            ->assertSee('monthly-report-timeline');

        $this->actingAs($encoder)
            ->get(route('monthly-reports.mov.preview', $sampleMov))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk();
        $this->actingAs($admin)
            ->get(route('unlock-requests.index'))
            ->assertOk();
        $this->actingAs($admin)
            ->get(route('notifications.index'))
            ->assertOk();
    }

    /**
     * @return list<string>
     */
    private function predictSamplePdfPaths(): array
    {
        $existing = [];
        foreach (OperatingUnit::where('code', 'CPMD')->pluck('id') as $ouId) {
            $candidate = storage_path("app/mov/2026/4/unit-{$ouId}/CPMD_April_2026_Surveillance_Summary.pdf");
            if (is_file($candidate)) {
                $existing[] = $candidate;
            }
        }

        return $existing;
    }

    /**
     * @param  list<string>  $preExisting
     */
    private function trackNewlyCreatedSamplePdfs(array $preExisting): void
    {
        foreach (MeansOfVerification::where('file_name', 'CPMD_April_2026_Surveillance_Summary.pdf')->get() as $mov) {
            $abs = storage_path('app/'.$mov->file_path);
            if (! in_array($abs, $preExisting, true)) {
                $this->createdMovAbsolutePaths[] = $abs;
            }
        }
    }
}
