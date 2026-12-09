<?php

namespace Tests\Feature;

use App\Mail\WorkflowAlertMail;
use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MonthlyBatchAndRolloverPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Mail::fake();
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

    public function test_division_chief_can_batch_endorse_and_pmo_can_batch_evaluate_multi_fund_monthly_reports(): void
    {
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I']);

        $aedChief = $this->createUserWithRole('ou-head', ['operating_unit_id' => $aed->id, 'email' => 'aed.chief@bpi.gov.ph']);
        $aedEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id, 'email' => 'aed.enc@bpi.gov.ph']);
        $rfoEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $rfo->id, 'email' => 'rfo.enc@bpi.gov.ph']);
        $evaluator = $this->createUserWithRole('evaluator', ['email' => 'pmo@bpi.gov.ph']);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);
        $pap = PAP::factory()->create();

        $kpiAedGaa = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $aed->id]);
        $kpiAedCorn = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $aed->id]);
        $kpiRfoGaa = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $rfo->id]);

        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiAedGaa->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
        ]);
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiAedCorn->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
        ]);
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiRfoGaa->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
        ]);

        $jan = ReportingPeriod::create([
            'year' => 2026,
            'month' => 1,
            'name' => 'January 2026',
            'window_start' => '2026-01-01',
            'window_end' => '2026-01-31',
            'is_active' => true,
            'status' => 'open',
        ]);

        $repAedGaa = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'submitted',
            'submitted_by' => $aedEncoder->id,
        ]);
        $repAedCorn = MonthlyReport::create([
            'operating_unit_id' => $aed->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $corn->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'submitted',
            'submitted_by' => $aedEncoder->id,
        ]);
        $repRfoGaa = MonthlyReport::create([
            'operating_unit_id' => $rfo->id,
            'reporting_period_id' => $jan->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'submitted',
            'submitted_by' => $rfoEncoder->id,
        ]);

        // Consolidated Per-OU view shows Batch Endorse All (2) for AED Chief
        $this->actingAs($aedChief)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 1, 'fund_source_id' => 'all']))
            ->assertOk()
            ->assertSee('Batch Endorse All (2)');

        // AED Chief cannot batch-endorse RFO1
        $this->actingAs($aedChief)
            ->post(route('monthly-reports.batch-head-approve'), [
                'year' => 2026,
                'month' => 1,
                'operating_unit_id' => (string) $rfo->id,
                'fund_source_id' => 'all',
            ])
            ->assertForbidden();

        // AED Chief batch-endorses AED's 2 funds (RFO1 remains 'submitted')
        $this->actingAs($aedChief)
            ->post(route('monthly-reports.batch-head-approve'), [
                'year' => 2026,
                'month' => 1,
                'operating_unit_id' => 'all',
                'fund_source_id' => 'all',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('head_approved', $repAedGaa->fresh()->status);
        $this->assertSame('head_approved', $repAedCorn->fresh()->status);
        $this->assertSame('submitted', $repRfoGaa->fresh()->status);

        // PMO Evaluator sees Batch Certify All (3) in Bureau-Wide view
        $this->actingAs($evaluator)
            ->get(route('monthly-reports.index', [
                'year' => 2026,
                'month' => 1,
                'operating_unit_id' => 'all',
                'fund_source_id' => 'all',
            ]))
            ->assertOk()
            ->assertSee('Batch Certify All (3)');

        // PMO Evaluator batch-validates all 3 reports
        $this->actingAs($evaluator)
            ->post(route('monthly-reports.batch-evaluate'), [
                'year' => 2026,
                'month' => 1,
                'operating_unit_id' => 'all',
                'fund_source_id' => 'all',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('evaluated', $repAedGaa->fresh()->status);
        $this->assertSame('evaluated', $repAedCorn->fresh()->status);
        $this->assertSame('evaluated', $repRfoGaa->fresh()->status);

        Mail::assertQueuedCount(5); // 2 head_approved + 3 evaluated
        $this->assertSame(3, AuditLog::where('action', 'monthly_report.evaluated')->count());
    }

    public function test_bed2_rollover_dry_run_preview_accurately_counts_new_and_existing_rows_without_mutating_db(): void
    {
        $evaluator = $this->createUserWithRole('evaluator');
        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
        $pap = PAP::factory()->create();

        $kpiOne = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'Existing 2026 Indicator',
        ]);
        $kpiTwo = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $aed->id,
            'name' => 'New Rollover Candidate Indicator',
        ]);

        // FY 2025 baseline has 2 indicators
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiOne->id,
            'fund_source_id' => $gaa->id,
            'year' => 2025,
            'annual_target' => 120,
        ]);
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiTwo->id,
            'fund_source_id' => $gaa->id,
            'year' => 2025,
            'annual_target' => 240,
            'target_mode' => Bed2Plan::MODE_MAINTAINED,
        ]);

        // FY 2026 already has kpiOne initialized
        Bed2Plan::factory()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $kpiOne->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'status' => 'draft',
        ]);

        // Dry-run preview returns 1 to create, 1 skipped, without inserting into DB
        $this->actingAs($evaluator)
            ->postJson(route('bed2-plans.rollover.preview'), [
                'year' => 2026,
                'operating_unit_id' => $aed->id,
                'fund_source_id' => $gaa->id,
                'copy_targets' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('source_label', 'FY 2025')
            ->assertJsonPath('will_create_count', 1)
            ->assertJsonPath('already_exists_count', 1)
            ->assertJsonFragment(['New Rollover Candidate Indicator']);

        $this->assertSame(1, Bed2Plan::where('operating_unit_id', $aed->id)->where('year', 2026)->count());

        // Execute rollover creates the 1 missing indicator preserving target_mode & copied annual_target
        $this->actingAs($evaluator)
            ->post(route('bed2-plans.rollover'), [
                'year' => 2026,
                'operating_unit_id' => $aed->id,
                'fund_source_id' => $gaa->id,
                'copy_targets' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(2, Bed2Plan::where('operating_unit_id', $aed->id)->where('year', 2026)->count());
        $created = Bed2Plan::where('operating_unit_id', $aed->id)
            ->where('year', 2026)
            ->where('performance_indicator_id', $kpiTwo->id)
            ->firstOrFail();
        $this->assertSame(240.0, (float) $created->annual_target);
        $this->assertSame(Bed2Plan::MODE_MAINTAINED, $created->target_mode);

        // Subsequent dry-run shows 0 to create, 2 skipped
        $this->actingAs($evaluator)
            ->postJson(route('bed2-plans.rollover.preview'), [
                'year' => 2026,
                'operating_unit_id' => $aed->id,
                'fund_source_id' => $gaa->id,
                'copy_targets' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('will_create_count', 0)
            ->assertJsonPath('already_exists_count', 2);
    }
}
