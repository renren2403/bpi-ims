<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\Bed2PlanAmendment;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Bed2AmendmentVersioningTest extends TestCase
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

    /**
     * @param  array<int, float>  $months
     * @return array<string, mixed>
     */
    private function amendmentPayload(
        string $mode,
        float $annual,
        array $months,
        string $type = 'supplemental_budget',
        string $referenceNo = 'SARO-BPI-2026-014',
        string $justification = 'Mid-year supplemental allotment approved for Q3-Q4 expansion.'
    ): array {
        $payload = [
            'amendment_type' => $type,
            'reference_no' => $referenceNo,
            'justification' => $justification,
            'target_mode' => $mode,
            'annual_target' => $annual,
        ];

        for ($m = 1; $m <= 12; $m++) {
            $payload["m{$m}_target"] = $months[$m] ?? 0;
        }

        return $payload;
    }

    public function test_full_midyear_bed2_amendment_lifecycle_preserves_v1_baseline_and_applies_v2_targets(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $evaluator = $this->createUserWithRole('evaluator');

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'target_mode' => Bed2Plan::MODE_CUMULATIVE,
            'annual_target' => 120,
            'q1_target' => 30, 'q2_target' => 30, 'q3_target' => 30, 'q4_target' => 30,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 10, 'm5_target' => 10, 'm6_target' => 10,
            'm7_target' => 10, 'm8_target' => 10, 'm9_target' => 10,
            'm10_target' => 10, 'm11_target' => 10, 'm12_target' => 10,
        ]);

        // Create an evaluated Jan report item (must NOT change) and a draft July report item (MUST sync target on approval)
        $janPeriod = ReportingPeriod::create([
            'year' => 2026, 'month' => 1, 'name' => 'January 2026',
            'window_start' => now()->subMonths(3), 'window_end' => now()->subMonths(2),
            'is_active' => false, 'status' => 'closed',
        ]);
        $julPeriod = ReportingPeriod::create([
            'year' => 2026, 'month' => 7, 'name' => 'July 2026',
            'window_start' => now()->subDay(), 'window_end' => now()->addDays(5),
            'is_active' => true, 'status' => 'open',
        ]);

        $janReport = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $janPeriod->id,
            'fund_source_id' => $plan->fund_source_id,
            'year' => 2026,
            'month' => 1,
            'status' => 'evaluated',
        ]);
        $janItem = MonthlyReportItem::create([
            'monthly_report_id' => $janReport->id,
            'bed2_plan_id' => $plan->id,
            'performance_indicator_id' => $plan->performance_indicator_id,
            'target' => 10,
            'actual' => 10,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        $julReport = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $julPeriod->id,
            'fund_source_id' => $plan->fund_source_id,
            'year' => 2026,
            'month' => 7,
            'status' => 'draft',
        ]);
        $julItem = MonthlyReportItem::create([
            'monthly_report_id' => $julReport->id,
            'bed2_plan_id' => $plan->id,
            'performance_indicator_id' => $plan->performance_indicator_id,
            'target' => 10,
            'actual' => 10,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        // 1. Encoder submits mid-year amendment (v1 120 -> v2 150, Q3-Q4 bumped from 10/mo to 15/mo)
        $proposedMonths = [
            1 => 10, 2 => 10, 3 => 10,
            4 => 10, 5 => 10, 6 => 10,
            7 => 15, 8 => 15, 9 => 15,
            10 => 15, 11 => 15, 12 => 15,
        ];

        $this->actingAs($encoder)
            ->post(route('bed2-plans.amendments.store', $plan), $this->amendmentPayload(
                Bed2Plan::MODE_CUMULATIVE,
                150,
                $proposedMonths
            ))
            ->assertSessionHas('status');

        $amendment = Bed2PlanAmendment::where('bed2_plan_id', $plan->id)->firstOrFail();
        $this->assertSame(Bed2PlanAmendment::STATUS_PENDING_HEAD, $amendment->status);
        $this->assertSame(1, $amendment->from_version);
        $this->assertSame(2, $amendment->to_version);

        // Plan stays at v1 until PMO approval
        $this->assertSame(1, (int) $plan->fresh()->baseline_version);
        $this->assertEquals(120.0, (float) $plan->fresh()->annual_target);

        // Duplicate open amendment is blocked
        $this->actingAs($encoder)
            ->post(route('bed2-plans.amendments.store', $plan), $this->amendmentPayload(
                Bed2Plan::MODE_CUMULATIVE,
                156,
                array_fill(1, 12, 13)
            ))
            ->assertSessionHas('error');
        $this->assertSame(1, Bed2PlanAmendment::where('bed2_plan_id', $plan->id)->count());

        // 2. Division Chief endorses to PMO
        $this->actingAs($head)
            ->post(route('bed2-plans.amendments.endorse', $amendment))
            ->assertSessionHas('status');
        $this->assertSame(Bed2PlanAmendment::STATUS_HEAD_ENDORSED, $amendment->fresh()->status);

        // 3. PMO approves & applies v2 baseline
        $this->actingAs($evaluator)
            ->post(route('bed2-plans.amendments.approve', $amendment), [
                'review_remarks' => 'Verified against SARO-BPI-2026-014.',
            ])
            ->assertSessionHas('status');

        $updatedPlan = $plan->fresh();
        $this->assertSame(Bed2PlanAmendment::STATUS_APPROVED, $amendment->fresh()->status);
        $this->assertSame(2, (int) $updatedPlan->baseline_version);
        $this->assertEquals(120.0, (float) $updatedPlan->original_annual_target);
        $this->assertEquals(150.0, (float) $updatedPlan->annual_target);
        $this->assertEquals(15.0, (float) $updatedPlan->m7_target);
        $this->assertEquals(45.0, (float) $updatedPlan->q3_target);

        // Draft July report synced to v2 target (15, variance -5, critical_slippage), evaluated Jan report stayed 10!
        $this->assertEquals(15.0, (float) $julItem->fresh()->target);
        $this->assertEquals(-5.0, (float) $julItem->fresh()->variance);
        $this->assertSame('critical_slippage', $julItem->fresh()->status);
        $this->assertEquals(10.0, (float) $janItem->fresh()->target);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bed2_plan.amendment_approved',
            'auditable_type' => Bed2Plan::class,
            'auditable_id' => $plan->id,
        ]);

        // 4. Verify UI renders v2 badges, original v1 target, and side-by-side ledger
        $this->actingAs($encoder)
            ->get(route('bed2-plans.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('v2 Amended')
            ->assertSee('v1: 120.00')
            ->assertSee('150.00');

        $this->actingAs($encoder)
            ->get(route('bed2-plans.amendments.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('SARO-BPI-2026-014')
            ->assertSee('120.00')
            ->assertSee('150.00')
            ->assertSee('Approved & Applied');
    }

    public function test_amendment_validation_blocks_unbalanced_unchanged_and_unapproved_plans(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $draftPlan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'status' => 'draft',
            'annual_target' => 60,
        ]);

        // Draft plan cannot be amended
        $this->actingAs($encoder)
            ->post(route('bed2-plans.amendments.store', $draftPlan), $this->amendmentPayload(
                Bed2Plan::MODE_CUMULATIVE,
                120,
                array_fill(1, 12, 10)
            ))
            ->assertSessionHas('error');

        $approvedPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'target_mode' => Bed2Plan::MODE_CUMULATIVE,
            'annual_target' => 120,
            'q1_target' => 30, 'q2_target' => 30, 'q3_target' => 30, 'q4_target' => 30,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 10, 'm5_target' => 10, 'm6_target' => 10,
            'm7_target' => 10, 'm8_target' => 10, 'm9_target' => 10,
            'm10_target' => 10, 'm11_target' => 10, 'm12_target' => 10,
        ]);

        // Unbalanced cumulative amendment fails
        $this->actingAs($encoder)
            ->post(route('bed2-plans.amendments.store', $approvedPlan), $this->amendmentPayload(
                Bed2Plan::MODE_CUMULATIVE,
                200,
                array_fill(1, 12, 10)
            ))
            ->assertSessionHas('error');

        // Zero-change amendment fails
        $this->actingAs($encoder)
            ->post(route('bed2-plans.amendments.store', $approvedPlan), $this->amendmentPayload(
                Bed2Plan::MODE_CUMULATIVE,
                120,
                array_fill(1, 12, 10)
            ))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('bed2_plan_amendments', 0);
    }

    public function test_amendment_rejection_preserves_original_baseline_and_enforces_rbac_and_ou_isolation(): void
    {
        $unitA = OperatingUnit::factory()->create();
        $unitB = OperatingUnit::factory()->create();

        $encoderA = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitA->id]);
        $encoderB = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitB->id]);
        $headB = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unitB->id]);
        $headA = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unitA->id]);
        $evaluator = $this->createUserWithRole('evaluator');
        $executive = $this->createUserWithRole('higher-up');

        $planA = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unitA->id,
            'year' => 2026,
            'target_mode' => Bed2Plan::MODE_CUMULATIVE,
            'annual_target' => 120,
            'q1_target' => 30, 'q2_target' => 30, 'q3_target' => 30, 'q4_target' => 30,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 10, 'm5_target' => 10, 'm6_target' => 10,
            'm7_target' => 10, 'm8_target' => 10, 'm9_target' => 10,
            'm10_target' => 10, 'm11_target' => 10, 'm12_target' => 10,
        ]);

        $months = array_fill(1, 12, 12);
        $validPayload = $this->amendmentPayload(Bed2Plan::MODE_CUMULATIVE, 144, $months);

        // Cross-unit encoder and executive cannot store amendment
        $this->actingAs($encoderB)->post(route('bed2-plans.amendments.store', $planA), $validPayload)->assertForbidden();
        $this->actingAs($executive)->post(route('bed2-plans.amendments.store', $planA), $validPayload)->assertForbidden();

        // Encoder A requests amendment
        $this->actingAs($encoderA)->post(route('bed2-plans.amendments.store', $planA), $validPayload)->assertSessionHas('status');
        $amendment = Bed2PlanAmendment::firstOrFail();

        // Cross-unit head, encoder, and executive cannot endorse or reject or approve
        $this->actingAs($headB)->post(route('bed2-plans.amendments.endorse', $amendment))->assertForbidden();
        $this->actingAs($encoderA)->post(route('bed2-plans.amendments.endorse', $amendment))->assertForbidden();
        $this->actingAs($executive)->post(route('bed2-plans.amendments.approve', $amendment))->assertForbidden();
        $this->actingAs($headA)->post(route('bed2-plans.amendments.approve', $amendment))->assertForbidden();
        $this->actingAs($headB)->post(route('bed2-plans.amendments.reject', $amendment), ['review_remarks' => 'No'])->assertForbidden();

        // Executive can view the amendments ledger read-only
        $this->actingAs($executive)->get(route('bed2-plans.amendments.index', ['year' => 2026]))->assertOk();

        // PMO rejects with remarks -> baseline remains untouched at v1
        $this->actingAs($evaluator)
            ->post(route('bed2-plans.amendments.reject', $amendment), [
                'review_remarks' => 'Supplemental DBM SARO document missing.',
            ])
            ->assertSessionHas('status');

        $this->assertSame(Bed2PlanAmendment::STATUS_REJECTED, $amendment->fresh()->status);
        $this->assertSame('Supplemental DBM SARO document missing.', $amendment->fresh()->review_remarks);
        $this->assertSame(1, (int) $planA->fresh()->baseline_version);
        $this->assertEquals(120.0, (float) $planA->fresh()->annual_target);
        $this->assertNull($planA->fresh()->original_annual_target);
    }
}
