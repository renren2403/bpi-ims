<?php

namespace Tests\Feature;

use App\Mail\Bed2SubmittedToHeadMail;
use App\Models\Bed2Plan;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Bed2PlanTest extends TestCase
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

    public function test_guest_is_redirected_to_login_when_accessing_bed2_plans(): void
    {
        $response = $this->get(route('bed2-plans.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_encoder_can_view_bed2_plans_matrix_scoped_to_their_operating_unit(): void
    {
        $unitA = OperatingUnit::factory()->create(['name' => 'Crop Pest Division', 'code' => 'CPMD']);
        $unitB = OperatingUnit::factory()->create(['name' => 'Seed Quality Division', 'code' => 'NSQCS']);

        $encoderA = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitA->id]);

        $planA = Bed2Plan::factory()->create([
            'operating_unit_id' => $unitA->id,
            'year' => 2026,
            'annual_target' => 500,
        ]);
        $planB = Bed2Plan::factory()->create([
            'operating_unit_id' => $unitB->id,
            'year' => 2026,
            'annual_target' => 999,
        ]);

        $response = $this->actingAs($encoderA)->get(route('bed2-plans.index', ['year' => 2026]));

        $response->assertOk();
        $response->assertSee('Crop Pest Division');
        $response->assertSee('500');
        $response->assertDontSee('Seed Quality Division');
    }

    public function test_admin_has_bureau_wide_visibility_in_matrix(): void
    {
        $unitA = OperatingUnit::factory()->create(['name' => 'Crop Pest Division']);
        $unitB = OperatingUnit::factory()->create(['name' => 'Seed Quality Division']);

        $admin = $this->createUserWithRole('admin');

        Bed2Plan::factory()->create(['operating_unit_id' => $unitA->id, 'year' => 2026]);
        Bed2Plan::factory()->create(['operating_unit_id' => $unitB->id, 'year' => 2026]);

        $response = $this->actingAs($admin)->get(route('bed2-plans.index', ['year' => 2026]));

        $response->assertOk();
        $response->assertSee('Crop Pest Division');
        $response->assertSee('Seed Quality Division');
    }

    public function test_encoder_can_create_draft_target_plan_with_quarterly_calculation(): void
    {
        $unit = OperatingUnit::factory()->create();
        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $response = $this->actingAs($encoder)->post(route('bed2-plans.store'), [
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => 2026,
            'annual_target' => 120,
            'm1_target' => 10,
            'm2_target' => 10,
            'm3_target' => 10,
            'm4_target' => 10,
            'm5_target' => 10,
            'm6_target' => 10,
            'm7_target' => 10,
            'm8_target' => 10,
            'm9_target' => 10,
            'm10_target' => 10,
            'm11_target' => 10,
            'm12_target' => 10,
            'remarks' => 'Baseline physical target.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('bed2_plans', [
            'operating_unit_id' => $unit->id,
            'performance_indicator_id' => $indicator->id,
            'year' => 2026,
            'annual_target' => 120,
            'q1_target' => 30,
            'q2_target' => 30,
            'q3_target' => 30,
            'q4_target' => 30,
            'status' => 'draft',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bed2.created',
        ]);
    }

    public function test_unique_constraint_prevents_duplicate_plan_for_same_ou_indicator_and_year(): void
    {
        $unit = OperatingUnit::factory()->create();
        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);

        Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => 2026,
        ]);

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $response = $this->actingAs($encoder)->post(route('bed2-plans.store'), [
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => 2026,
            'annual_target' => 100,
        ]);

        $response->assertSessionHasErrors('performance_indicator_id');
    }

    public function test_encoder_can_submit_draft_plan_to_division_chief(): void
    {
        $unit = OperatingUnit::factory()->create();
        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'status' => 'draft',
        ]);

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $response = $this->actingAs($encoder)->post(route('bed2-plans.submit-head', $plan));

        $response->assertRedirect();
        $plan->refresh();

        $this->assertSame('submitted_to_head', $plan->status);
        $this->assertSame($encoder->id, $plan->submitted_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'bed2.submitted_to_head']);
    }

    public function test_division_chief_can_endorse_submitted_plan_to_pmo(): void
    {
        $unit = OperatingUnit::factory()->create();
        $plan = Bed2Plan::factory()->submittedToHead()->create([
            'operating_unit_id' => $unit->id,
        ]);

        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);

        $response = $this->actingAs($head)->post(route('bed2-plans.head-approve', $plan));

        $response->assertRedirect();
        $plan->refresh();

        $this->assertSame('head_approved', $plan->status);
        $this->assertSame($head->id, $plan->head_approved_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'bed2.head_approved']);
    }

    public function test_division_chief_can_return_plan_with_remarks(): void
    {
        $unit = OperatingUnit::factory()->create();
        $plan = Bed2Plan::factory()->submittedToHead()->create([
            'operating_unit_id' => $unit->id,
        ]);

        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);

        $response = $this->actingAs($head)->post(route('bed2-plans.return', $plan), [
            'remarks' => 'Please adjust Q1 allocation due to procurement schedule.',
        ]);

        $response->assertRedirect();
        $plan->refresh();

        $this->assertSame('returned', $plan->status);
        $this->assertStringContainsString('procurement schedule', $plan->remarks);
        $this->assertDatabaseHas('audit_logs', ['action' => 'bed2.returned']);
    }

    public function test_pmo_admin_can_approve_and_lock_baseline(): void
    {
        $unit = OperatingUnit::factory()->create();
        $plan = Bed2Plan::factory()->headApproved()->create([
            'operating_unit_id' => $unit->id,
        ]);

        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)->post(route('bed2-plans.pmo-approve', $plan));

        $response->assertRedirect();
        $plan->refresh();

        $this->assertSame('approved', $plan->status);
        $this->assertSame($admin->id, $plan->pmo_approved_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'bed2.approved']);
    }

    public function test_encoder_cannot_edit_approved_plan(): void
    {
        $unit = OperatingUnit::factory()->create();
        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'annual_target' => 500,
        ]);

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $response = $this->actingAs($encoder)->get(route('bed2-plans.edit', $plan));
        $response->assertForbidden();

        $updateResponse = $this->actingAs($encoder)->put(route('bed2-plans.update', $plan), [
            'annual_target' => 999,
        ]);
        $updateResponse->assertForbidden();

        $plan->refresh();
        $this->assertEquals(500, $plan->annual_target);
    }

    public function test_encoder_cannot_access_or_modify_another_operating_units_plan(): void
    {
        $unitA = OperatingUnit::factory()->create();
        $unitB = OperatingUnit::factory()->create();

        $planB = Bed2Plan::factory()->create(['operating_unit_id' => $unitB->id]);

        $encoderA = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitA->id]);

        $this->actingAs($encoderA)->get(route('bed2-plans.show', $planB))->assertForbidden();
        $this->actingAs($encoderA)->get(route('bed2-plans.edit', $planB))->assertForbidden();
    }

    public function test_unbalanced_plan_cannot_be_submitted_to_division_chief(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'annual_target' => 100,
            'm1_target' => 10,
            'm2_target' => 10,
            'm3_target' => 10,
            'm4_target' => 10,
            'm5_target' => 10,
            'm6_target' => 10,
            'm7_target' => 0,
            'm8_target' => 0,
            'm9_target' => 0,
            'm10_target' => 0,
            'm11_target' => 0,
            'm12_target' => 0,
            'status' => 'draft',
        ]);

        $this->assertFalse($plan->isBalanced());

        $response = $this->actingAs($encoder)->post(route('bed2-plans.submit-head', $plan));

        $response->assertSessionHas('error');
        $plan->refresh();
        $this->assertSame('draft', $plan->status);
    }

    public function test_balanced_plan_can_be_submitted_to_division_chief(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'annual_target' => 120,
            'm1_target' => 10,
            'm2_target' => 10,
            'm3_target' => 10,
            'm4_target' => 10,
            'm5_target' => 10,
            'm6_target' => 10,
            'm7_target' => 10,
            'm8_target' => 10,
            'm9_target' => 10,
            'm10_target' => 10,
            'm11_target' => 10,
            'm12_target' => 10,
            'status' => 'draft',
        ]);

        $this->assertTrue($plan->isBalanced());

        $response = $this->actingAs($encoder)->post(route('bed2-plans.submit-head', $plan));

        $response->assertSessionHas('status');
        $plan->refresh();
        $this->assertSame('submitted_to_head', $plan->status);
    }

    public function test_batch_submission_blocks_when_any_plan_is_unbalanced(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $planBalanced = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 120,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 10, 'm5_target' => 10, 'm6_target' => 10,
            'm7_target' => 10, 'm8_target' => 10, 'm9_target' => 10,
            'm10_target' => 10, 'm11_target' => 10, 'm12_target' => 10,
            'status' => 'draft',
        ]);

        $planUnbalanced = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 200,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 0, 'm5_target' => 0, 'm6_target' => 0,
            'm7_target' => 0, 'm8_target' => 0, 'm9_target' => 0,
            'm10_target' => 0, 'm11_target' => 0, 'm12_target' => 0,
            'status' => 'draft',
        ]);

        $response = $this->actingAs($encoder)->post(route('bed2-plans.batch-submit-head'), [
            'year' => 2026,
            'operating_unit_id' => $unit->id,
        ]);

        $response->assertSessionHas('error');
        $planBalanced->refresh();
        $planUnbalanced->refresh();
        $this->assertSame('draft', $planBalanced->status);
        $this->assertSame('draft', $planUnbalanced->status);
    }

    public function test_division_chief_cannot_endorse_unbalanced_plan(): void
    {
        $unit = OperatingUnit::factory()->create();
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'annual_target' => 300,
            'm1_target' => 10,
            'm2_target' => 0,
            'm3_target' => 0,
            'm4_target' => 0,
            'm5_target' => 0,
            'm6_target' => 0,
            'm7_target' => 0,
            'm8_target' => 0,
            'm9_target' => 0,
            'm10_target' => 0,
            'm11_target' => 0,
            'm12_target' => 0,
            'status' => 'submitted_to_head',
        ]);

        $response = $this->actingAs($head)->post(route('bed2-plans.head-approve', $plan));

        $response->assertSessionHas('error');
        $plan->refresh();
        $this->assertSame('submitted_to_head', $plan->status);
    }

    public function test_encoder_can_rollover_and_initialize_start_of_year_target_plans(): void
    {
        $unit = OperatingUnit::factory()->create();
        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'is_active' => true,
        ]);

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $response = $this->actingAs($encoder)->post(route('bed2-plans.rollover'), [
            'year' => 2027,
            'operating_unit_id' => $unit->id,
        ]);

        $response->assertSessionHas('status');
        $this->assertDatabaseHas('bed2_plans', [
            'operating_unit_id' => $unit->id,
            'performance_indicator_id' => $indicator->id,
            'year' => 2027,
            'status' => 'draft',
            'annual_target' => 0,
        ]);
    }

    public function test_encoder_can_batch_create_multiple_target_plans_at_once(): void
    {
        $unit = OperatingUnit::factory()->create();
        $pap = PAP::factory()->create();
        $ind1 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);
        $ind2 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $response = $this->actingAs($encoder)->post(route('bed2-plans.store'), [
            'year' => 2026,
            'plans' => [
                [
                    'pap_id' => $pap->id,
                    'performance_indicator_id' => $ind1->id,
                    'annual_target' => 120,
                    'm1_target' => 10,
                    'm2_target' => 10,
                    'm3_target' => 10,
                    'm4_target' => 10,
                    'm5_target' => 10,
                    'm6_target' => 10,
                    'm7_target' => 10,
                    'm8_target' => 10,
                    'm9_target' => 10,
                    'm10_target' => 10,
                    'm11_target' => 10,
                    'm12_target' => 10,
                ],
                [
                    'pap_id' => $pap->id,
                    'performance_indicator_id' => $ind2->id,
                    'annual_target' => 40,
                    'm1_target' => 0,
                    'm2_target' => 0,
                    'm3_target' => 10,
                    'm4_target' => 0,
                    'm5_target' => 0,
                    'm6_target' => 10,
                    'm7_target' => 0,
                    'm8_target' => 0,
                    'm9_target' => 10,
                    'm10_target' => 0,
                    'm11_target' => 0,
                    'm12_target' => 10,
                ],
            ],
        ]);

        $response->assertSessionHas('status');
        $this->assertDatabaseHas('bed2_plans', [
            'operating_unit_id' => $unit->id,
            'performance_indicator_id' => $ind1->id,
            'year' => 2026,
            'annual_target' => 120,
            'q1_target' => 30,
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('bed2_plans', [
            'operating_unit_id' => $unit->id,
            'performance_indicator_id' => $ind2->id,
            'year' => 2026,
            'annual_target' => 40,
            'q1_target' => 10,
            'status' => 'draft',
        ]);
    }

    public function test_encoder_can_encode_plans_with_hierarchy_fields_and_inline_indicators(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'National Plant Quarantine Services Division', 'code' => 'NPQSD']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $pap = PAP::factory()->create([
            'code' => 'AFRSP',
            'name' => 'Agriculture and Fishery Regulatory Support Program',
            'category' => 'III. OPERATIONS',
        ]);

        $response = $this->actingAs($encoder)->post(route('bed2-plans.store'), [
            'year' => 2026,
            'plans' => [
                [
                    'pap_id' => $pap->id,
                    'sub_program' => 'Quality control and inspection and issuance of regulatory documents',
                    'activity' => 'Issuance of Biosafety Permit',
                    'sub_activity' => '1. Receive and conduct of initial technical assessment of the application received prior to endorsement to Joint Assessment Group',
                    'indicator_name' => '6 GM applications assessed for sufficiency in substance and endorsement of communication letter',
                    'annual_target' => 6,
                    'm1_target' => 0,
                    'm2_target' => 0,
                    'm3_target' => 0,
                    'm4_target' => 0,
                    'm5_target' => 0,
                    'm6_target' => 1,
                    'm7_target' => 1,
                    'm8_target' => 1,
                    'm9_target' => 1,
                    'm10_target' => 1,
                    'm11_target' => 1,
                    'm12_target' => 0,
                ],
            ],
        ]);

        $response->assertSessionHas('status');

        $this->assertDatabaseHas('performance_indicators', [
            'pap_id' => $pap->id,
            'sub_program' => 'Quality control and inspection and issuance of regulatory documents',
            'activity' => 'Issuance of Biosafety Permit',
            'sub_activity' => '1. Receive and conduct of initial technical assessment of the application received prior to endorsement to Joint Assessment Group',
            'name' => '6 GM applications assessed for sufficiency in substance and endorsement of communication letter',
        ]);

        $this->assertDatabaseHas('bed2_plans', [
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'year' => 2026,
            'annual_target' => 6,
            'q1_target' => 0,
            'q2_target' => 1,
            'q3_target' => 3,
            'q4_target' => 2,
            'status' => 'draft',
        ]);
    }

    public function test_encoder_can_delete_draft_plan_via_ajax(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'status' => 'draft',
        ]);

        $response = $this->actingAs($encoder)->deleteJson(route('bed2-plans.destroy', $plan));

        $response->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('bed2_plans', ['id' => $plan->id]);
    }

    public function test_encoder_can_batch_delete_draft_plans(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $plan1 = Bed2Plan::factory()->create(['operating_unit_id' => $unit->id, 'status' => 'draft']);
        $plan2 = Bed2Plan::factory()->create(['operating_unit_id' => $unit->id, 'status' => 'draft']);

        $response = $this->actingAs($encoder)->post(route('bed2-plans.batch-destroy'), [
            'plan_ids' => [$plan1->id, $plan2->id],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseMissing('bed2_plans', ['id' => $plan1->id]);
        $this->assertDatabaseMissing('bed2_plans', ['id' => $plan2->id]);
    }

    public function test_encoder_can_encode_plan_from_clean_slate_with_free_text_program_name(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $postData = [
            'year' => (int) date('Y'),
            'plans' => [
                [
                    'program_name' => 'Custom Seed Certification Program',
                    'activity' => 'Field Inspection and Seed Testing',
                    'sub_program' => 'Quality Assurance',
                    'sub_activity' => 'Purity and germination lab testing',
                    'indicator_name' => 'Number of seed lots tested and certified',
                    'annual_target' => 120,
                    'm1_target' => 10,
                    'm2_target' => 10,
                    'm3_target' => 10,
                    'm4_target' => 10,
                    'm5_target' => 10,
                    'm6_target' => 10,
                    'm7_target' => 10,
                    'm8_target' => 10,
                    'm9_target' => 10,
                    'm10_target' => 10,
                    'm11_target' => 10,
                    'm12_target' => 10,
                ],
            ],
        ];

        $response = $this->actingAs($encoder)->post(route('bed2-plans.store'), $postData);
        $response->assertRedirect();

        $this->assertDatabaseHas('paps', [
            'name' => 'Custom Seed Certification Program',
        ]);
        $this->assertDatabaseHas('performance_indicators', [
            'name' => 'Number of seed lots tested and certified',
            'activity' => 'Field Inspection and Seed Testing',
            'sub_program' => 'Quality Assurance',
            'sub_activity' => 'Purity and germination lab testing',
        ]);
        $this->assertDatabaseHas('bed2_plans', [
            'operating_unit_id' => $unit->id,
            'annual_target' => 120,
            'q1_target' => 30,
            'q2_target' => 30,
            'q3_target' => 30,
            'q4_target' => 30,
            'status' => 'draft',
        ]);
    }

    public function test_submitting_plan_sends_email_to_division_chief_only_for_that_operating_unit(): void
    {
        Mail::fake();

        $unit = OperatingUnit::factory()->create(['name' => 'Crop Pest Management Division', 'code' => 'CPMD']);
        $otherUnit = OperatingUnit::factory()->create(['name' => 'Other Division', 'code' => 'OTHR']);

        $head = $this->createUserWithRole('ou-head', [
            'name' => 'Division Chief One',
            'email' => 'chief@bpi.gov.ph',
            'operating_unit_id' => $unit->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);
        $inactiveHead = $this->createUserWithRole('ou-head', [
            'email' => 'inactive-chief@bpi.gov.ph',
            'operating_unit_id' => $unit->id,
            'is_active' => false,
            'approval_status' => 'approved',
        ]);
        $otherHead = $this->createUserWithRole('ou-head', [
            'email' => 'other-chief@bpi.gov.ph',
            'operating_unit_id' => $otherUnit->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'status' => 'draft',
        ]);

        $this->actingAs($encoder)
            ->post(route('bed2-plans.submit-head', $plan))
            ->assertRedirect();

        Mail::assertQueued(Bed2SubmittedToHeadMail::class, function (Bed2SubmittedToHeadMail $mail) use ($head, $inactiveHead, $otherHead, $plan): bool {
            return $mail->hasTo($head->email)
                && ! $mail->hasTo($inactiveHead->email)
                && ! $mail->hasTo($otherHead->email)
                && $mail->bed2Plan?->is($plan);
        });

        $mailable = new Bed2SubmittedToHeadMail(
            operatingUnit: $unit,
            submittedBy: $encoder,
            year: 2026,
            planCount: 1,
            totalAnnualTarget: 120,
            bed2Plan: $plan,
        );
        $mailable->assertHasSubject('[BPI-IPMS Action Required] BED-2 Target Plan Submitted for Review (CPMD - FY 2026)');
        $mailable->assertSeeInHtml('Crop Pest Management Division (CPMD)');
        $mailable->assertSeeInHtml(route('bed2-plans.show', $plan));
        $mailable->assertDontSeeInHtml('<code>', false);
    }

    public function test_batch_submitting_plans_sends_summary_email_to_division_chief(): void
    {
        Mail::fake();

        $assignedChief = User::factory()->createOne([
            'name' => 'Assigned Chief',
            'email' => 'assigned-chief@bpi.gov.ph',
            'is_active' => true,
            'approval_status' => 'approved',
        ]);
        $unit = OperatingUnit::factory()->create([
            'name' => 'Seed Quality Control Services',
            'code' => 'NSQCS',
            'division_chief_id' => $assignedChief->id,
        ]);

        $roleHead = $this->createUserWithRole('ou-head', [
            'email' => 'role-head@bpi.gov.ph',
            'operating_unit_id' => $unit->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'status' => 'draft',
        ]);
        Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 240,
            'q1_target' => 60,
            'q2_target' => 60,
            'q3_target' => 60,
            'q4_target' => 60,
            'm1_target' => 20,
            'm2_target' => 20,
            'm3_target' => 20,
            'm4_target' => 20,
            'm5_target' => 20,
            'm6_target' => 20,
            'm7_target' => 20,
            'm8_target' => 20,
            'm9_target' => 20,
            'm10_target' => 20,
            'm11_target' => 20,
            'm12_target' => 20,
            'status' => 'returned',
        ]);

        $this->actingAs($encoder)
            ->post(route('bed2-plans.batch-submit-head'), ['year' => 2026])
            ->assertRedirect();

        Mail::assertQueued(Bed2SubmittedToHeadMail::class, 1);
        Mail::assertQueued(Bed2SubmittedToHeadMail::class, function (Bed2SubmittedToHeadMail $mail) use ($assignedChief, $roleHead): bool {
            return $mail->hasTo($assignedChief->email)
                && $mail->hasTo($roleHead->email)
                && $mail->planCount === 2
                && $mail->totalAnnualTarget === 360.0
                && $mail->bed2Plan === null;
        });

        $mailable = new Bed2SubmittedToHeadMail(
            operatingUnit: $unit,
            submittedBy: $encoder,
            year: 2026,
            planCount: 2,
            totalAnnualTarget: 360.0,
        );
        $mailable->assertHasSubject('[BPI-IPMS Action Required] 2 BED-2 Target Plans Submitted for Review (NSQCS - FY 2026)');
        $mailable->assertSeeInHtml(route('head.reviews.index', ['year' => 2026]));
        $mailable->assertDontSeeInHtml('<code>', false);
    }

    public function test_bed2_index_shows_single_whole_bed_submit_button_instead_of_per_indicator_buttons(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $planA = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 120,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 10, 'm5_target' => 10, 'm6_target' => 10,
            'm7_target' => 10, 'm8_target' => 10, 'm9_target' => 10,
            'm10_target' => 10, 'm11_target' => 10, 'm12_target' => 10,
            'status' => 'returned',
        ]);

        $planB = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 240,
            'm1_target' => 20, 'm2_target' => 20, 'm3_target' => 20,
            'm4_target' => 20, 'm5_target' => 20, 'm6_target' => 20,
            'm7_target' => 20, 'm8_target' => 20, 'm9_target' => 20,
            'm10_target' => 20, 'm11_target' => 20, 'm12_target' => 20,
            'status' => 'returned',
        ]);

        $response = $this->actingAs($encoder)->get(route('bed2-plans.index', ['year' => 2026]));

        $response->assertOk();
        $response->assertSee('Submit BED-2 to Chief');
        $response->assertSee('Edit BED-2');
        $response->assertDontSee('Edit Whole BED-2');
        $response->assertSee('appConfirmModal');
        $response->assertSee('data-confirm="Submit your FY 2026 BED-2 to Division Chief for review?"', false);
        $response->assertSee(route('bed2-plans.batch-submit-head'), false);
        $response->assertDontSee('indicator(s))');
        $response->assertDontSee('return confirm(');
        $response->assertDontSee('Review State');
        $response->assertDontSee(route('bed2-plans.edit', $planA), false);
        $response->assertDontSee(route('bed2-plans.edit', $planB), false);
        $response->assertDontSee(route('bed2-plans.submit-head', $planA), false);
        $response->assertDontSee(route('bed2-plans.submit-head', $planB), false);
        $this->assertSame(1, substr_count($response->getContent(), 'Submit BED-2 to Chief'));
        $this->assertSame(1, $response->viewData('metrics')['total']);
        $this->assertSame(1, $response->viewData('metrics')['returned']);
    }

    public function test_flash_status_renders_single_toast_notification_on_bed2_index(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 120,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 10, 'm5_target' => 10, 'm6_target' => 10,
            'm7_target' => 10, 'm8_target' => 10, 'm9_target' => 10,
            'm10_target' => 10, 'm11_target' => 10, 'm12_target' => 10,
            'status' => 'draft',
        ]);

        $response = $this->actingAs($encoder)
            ->from(route('bed2-plans.index', ['year' => 2026]))
            ->followingRedirects()
            ->post(route('bed2-plans.batch-submit-head'), ['year' => 2026]);

        $response->assertOk();
        $expectedMessage = '1 target indicators successfully submitted to Division Chief for review.';
        $response->assertSee('appToastContainer');
        $this->assertSame(1, substr_count($response->getContent(), $expectedMessage));
    }

    public function test_bed2_create_worksheet_renders_manual_entry_without_recommendation_popups(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $response = $this->actingAs($encoder)->get(route('bed2-plans.create', ['year' => 2026]));

        $response->assertOk();
        $response->assertSee('addProgramRow');
        $response->assertDontSee('Recommended for Your Division');
        $response->assertDontSee('autocomplete-dropdown');
    }

    public function test_pmo_evaluator_can_comment_on_individual_cells_and_comments_block_pmo_approval_until_cleared(): void
    {
        $unitA = OperatingUnit::factory()->create();
        $unitB = OperatingUnit::factory()->create();
        $evaluator = $this->createUserWithRole('evaluator');
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitA->id]);
        $otherHead = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unitB->id]);

        $plan = Bed2Plan::factory()->headApproved()->create([
            'operating_unit_id' => $unitA->id,
            'year' => 2026,
            'annual_target' => 240,
            'q1_target' => 60, 'q2_target' => 60, 'q3_target' => 60, 'q4_target' => 60,
            'm1_target' => 20, 'm2_target' => 20, 'm3_target' => 20,
            'm4_target' => 20, 'm5_target' => 20, 'm6_target' => 20,
            'm7_target' => 20, 'm8_target' => 20, 'm9_target' => 20,
            'm10_target' => 20, 'm11_target' => 20, 'm12_target' => 20,
        ]);

        // Encoder cannot create review comments
        $this->actingAs($encoder)
            ->postJson(route('bed2-plans.comments.store', $plan), [
                'cell_key' => 'm1_target',
                'comment' => 'Unauthorized encoder comment',
            ])
            ->assertForbidden();

        // OU Head from another unit cannot comment on unitA's plan
        $this->actingAs($otherHead)
            ->postJson(route('bed2-plans.comments.store', $plan), [
                'cell_key' => 'm1_target',
                'comment' => 'Cross-unit comment',
            ])
            ->assertForbidden();

        // PMO Evaluator saves a cell comment on January target (m1_target)
        $this->actingAs($evaluator)
            ->postJson(route('bed2-plans.comments.store', $plan), [
                'cell_key' => 'm1_target',
                'comment' => 'Verify January allocation with field office.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('comment.cell_key', 'm1_target');

        $this->assertDatabaseHas('bed2_plan_comments', [
            'bed2_plan_id' => $plan->id,
            'cell_key' => 'm1_target',
            'user_id' => $evaluator->id,
        ]);

        // BED-2 index shows clickable cells and locks Lock & Approve while comment exists
        $this->actingAs($evaluator)
            ->get(route('bed2-plans.index', ['year' => 2026, 'operating_unit_id' => $unitA->id]))
            ->assertOk()
            ->assertSee('openIndexCellCommentPopover', false)
            ->assertSee('id="btn-pmo-lock-approve"', false)
            ->assertSee('Verify January allocation with field office.');

        // Evaluator dashboard surfaces attached comment count
        $this->actingAs($evaluator)
            ->get(route('evaluator.dashboard'))
            ->assertOk()
            ->assertSee('1 Comment(s)');

        // Backend rejects PMO approval while comments exist
        $this->actingAs($evaluator)
            ->post(route('bed2-plans.batch-pmo-approve'), [
                'year' => 2026,
                'operating_unit_id' => $unitA->id,
            ])
            ->assertSessionHas('error');
        $this->actingAs($evaluator)
            ->post(route('bed2-plans.pmo-approve', $plan))
            ->assertSessionHas('error');
        $this->assertEquals('head_approved', $plan->fresh()->status);

        // PMO Evaluator can save and clear an overall comment too
        $this->actingAs($evaluator)
            ->postJson(route('bed2-plans.overall-comment.store', ['year' => 2026]), [
                'operating_unit_id' => $unitA->id,
                'comment' => 'Overall PMO alignment required.',
            ])
            ->assertOk();

        // After returning the BED-2 for revision, PMO's Edit BED-2 button is greyed out/disabled
        $this->actingAs($evaluator)
            ->post(route('bed2-plans.batch-return'), [
                'year' => 2026,
                'operating_unit_id' => $unitA->id,
                'remarks' => 'Please revise January targets.',
            ])
            ->assertSessionHas('status');

        $this->actingAs($evaluator)
            ->get(route('bed2-plans.index', ['year' => 2026, 'operating_unit_id' => $unitA->id]))
            ->assertOk()
            ->assertSee('<button type="button" id="btn-edit-bed2" disabled', false)
            ->assertSee('id="btn-pmo-return-index"', false);

        // OU Head sees muted Returned to Encoder button on already-returned BED-2
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unitA->id]);
        $this->actingAs($head)
            ->get(route('bed2-plans.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('id="btn-head-return-index"', false)
            ->assertSee('Returned to Encoder');

        $this->actingAs($head)
            ->get(route('head.reviews.show', ['year' => 2026, 'status' => 'returned']))
            ->assertOk()
            ->assertSee('openWholeBedReturnModal', false);

        $this->actingAs($head)
            ->post(route('bed2-plans.batch-return'), [
                'year' => 2026,
                'operating_unit_id' => $unitA->id,
                'remarks' => '',
            ])
            ->assertSessionHas('status');

        // Encoder still has active Edit BED-2 link on returned plans, then re-submits for approval
        $this->actingAs($encoder)
            ->get(route('bed2-plans.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('<a id="btn-edit-bed2"', false);

        $plan->refresh()->update(['status' => 'head_approved']);

        // Clearing cell & overall comments unlocks batch PMO approval
        $this->actingAs($evaluator)
            ->deleteJson(route('bed2-plans.comments.destroy', ['bed2Plan' => $plan->id, 'cellKey' => 'm1_target']))
            ->assertOk();
        $this->actingAs($evaluator)
            ->deleteJson(route('bed2-plans.overall-comment.destroy', ['year' => 2026]), [
                'operating_unit_id' => $unitA->id,
            ])
            ->assertOk();

        $this->actingAs($evaluator)
            ->post(route('bed2-plans.batch-pmo-approve'), [
                'year' => 2026,
                'operating_unit_id' => $unitA->id,
            ])
            ->assertSessionHas('status');

        $this->assertEquals('approved', $plan->fresh()->status);
    }

    public function test_bed2_supports_sub_group_header_across_worksheet_matrix_and_review_comments(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);

        $this->actingAs($encoder)
            ->post(route('bed2-plans.store'), [
                'year' => 2026,
                'plans' => [
                    [
                        'program_name' => 'II. Integrated Pest Management',
                        'activity' => 'A. Production and distribution of quality mother stocks biological control agents (BCAs)',
                        'sub_program' => 'a.1. Earwig',
                        'sub_group' => '',
                        'sub_activity' => 'Produced',
                        'indicator_name' => 'number of pieces produced',
                        'indicator_type' => 'output',
                        'annual_target' => 3000,
                        'm1_target' => 250, 'm2_target' => 250, 'm3_target' => 250,
                        'm4_target' => 250, 'm5_target' => 250, 'm6_target' => 250,
                        'm7_target' => 250, 'm8_target' => 250, 'm9_target' => 250,
                        'm10_target' => 250, 'm11_target' => 250, 'm12_target' => 250,
                    ],
                    [
                        'program_name' => 'II. Integrated Pest Management',
                        'activity' => 'A. Production and distribution of quality mother stocks biological control agents (BCAs)',
                        'sub_program' => 'a.1. Earwig',
                        'sub_group' => 'Beneficiaries',
                        'sub_activity' => 'Group',
                        'indicator_name' => 'number of groups provided',
                        'indicator_type' => 'output',
                        'annual_target' => 12,
                        'm1_target' => 1, 'm2_target' => 1, 'm3_target' => 1,
                        'm4_target' => 1, 'm5_target' => 1, 'm6_target' => 1,
                        'm7_target' => 1, 'm8_target' => 1, 'm9_target' => 1,
                        'm10_target' => 1, 'm11_target' => 1, 'm12_target' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('performance_indicators', [
            'sub_program' => 'a.1. Earwig',
            'sub_group' => 'Beneficiaries',
            'sub_activity' => 'Group',
            'name' => 'number of groups provided',
        ]);

        $groupPlan = Bed2Plan::whereHas('performanceIndicator', fn ($q) => $q->where('sub_group', 'Beneficiaries'))->firstOrFail();

        $this->actingAs($encoder)
            ->get(route('bed2-plans.create', ['year' => 2026]))
            ->assertOk()
            ->assertSee('addSubgroupRow', false)
            ->assertSee('Teal Border = Sub-group');

        $this->actingAs($encoder)
            ->get(route('bed2-plans.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('SUB-GROUP')
            ->assertSee('Beneficiaries')
            ->assertSee('number of groups provided');

        $this->actingAs($encoder)
            ->post(route('bed2-plans.batch-submit-head'), ['year' => 2026])
            ->assertSessionHas('status');

        $this->actingAs($head)
            ->postJson(route('head.reviews.comments.store', $groupPlan), [
                'cell_key' => 'sub_group',
                'comment' => 'Clarify beneficiary grouping.',
            ])
            ->assertOk();

        $this->actingAs($head)
            ->get(route('head.reviews.show', ['year' => 2026]))
            ->assertOk()
            ->assertSee('SUB-GROUP')
            ->assertSee('Beneficiaries')
            ->assertSee('Clarify beneficiary grouping.');
    }

    public function test_continuous_maintained_indicator_is_treated_as_balanced(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'annual_target' => 1,
            'q1_target' => 1, 'q2_target' => 1, 'q3_target' => 1, 'q4_target' => 1,
            'm1_target' => 1, 'm2_target' => 1, 'm3_target' => 1,
            'm4_target' => 1, 'm5_target' => 1, 'm6_target' => 1,
            'm7_target' => 1, 'm8_target' => 1, 'm9_target' => 1,
            'm10_target' => 1, 'm11_target' => 1, 'm12_target' => 1,
            'status' => 'draft',
        ]);

        $this->assertTrue($plan->isMaintainedTarget());
        $this->assertTrue($plan->isBalanced());

        $this->actingAs($encoder)
            ->post(route('bed2-plans.submit-head', $plan))
            ->assertSessionHas('status');

        $this->assertSame('submitted_to_head', $plan->fresh()->status);

        $this->actingAs($encoder)
            ->get(route('bed2-plans.show', $plan))
            ->assertOk()
            ->assertSee('Continuous / Maintained Target');

        // Also test creating a recurring / maintained row through batch worksheet storage on a separate draft unit
        $batchUnit = OperatingUnit::factory()->create();
        $batchEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $batchUnit->id]);
        $batchRes = $this->actingAs($batchEncoder)->post(route('bed2-plans.store'), [
            'year' => 2026,
            'plans' => [
                [
                    'program_name' => 'II. SUPPORT TO OPERATIONS',
                    'activity' => 'FACILITY MAINTENANCE',
                    'sub_program' => 'FACILITIES',
                    'sub_activity' => 'Smart Greenhouse',
                    'indicator_name' => 'number of facilities maintained',
                    'annual_target' => 1,
                    'target_mode' => 'maintained',
                    'm1_target' => 1, 'm2_target' => 1, 'm3_target' => 1,
                    'm4_target' => 1, 'm5_target' => 1, 'm6_target' => 1,
                    'm7_target' => 1, 'm8_target' => 1, 'm9_target' => 1,
                    'm10_target' => 1, 'm11_target' => 1, 'm12_target' => 1,
                ],
            ],
        ]);

        $batchRes->assertRedirect();
        $maintainedPlan = Bed2Plan::where('target_mode', 'maintained')->firstOrFail();
        $this->assertEquals(1.0, (float) $maintainedPlan->q1_target);
        $this->assertEquals(1.0, (float) $maintainedPlan->q2_target);
        $this->assertEquals(1.0, (float) $maintainedPlan->q3_target);
        $this->assertEquals(1.0, (float) $maintainedPlan->q4_target);

        $this->actingAs($batchEncoder)
            ->get(route('bed2-plans.create', ['year' => 2026]))
            ->assertOk()
            ->assertSee('distributeMaintained', false);

        $this->actingAs($batchEncoder)
            ->get(route('bed2-plans.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('Recurring');
    }

    public function test_encoder_can_download_import_template_and_parse_bed2_csv_formats(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        // 1. Download template
        $templateRes = $this->actingAs($encoder)->get(route('bed2-plans.import.template'));
        $templateRes->assertOk();
        $templateContent = $templateRes->streamedContent();
        $this->assertStringContainsString('Key Performance Indicator', $templateContent);

        // 2. Parse template CSV back into worksheet rows
        $templateUpload = \Illuminate\Http\UploadedFile::fake()->createWithContent('template.csv', $templateContent);
        $this->actingAs($encoder)
            ->postJson(route('bed2-plans.import.parse'), ['file' => $templateUpload])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.total_rows', 2)
            ->assertJsonPath('summary.maintained_rows', 1)
            ->assertJsonPath('summary.cumulative_rows', 1);

        // 3. Parse official BPI Google Sheet BED-2 CSV layout with Continuing rollup + sub-group phase rows
        $sheetCsv = implode("\n", [
            ',,,,,BED 2',
            'FY 2026 MONTHLY PHYSICAL PLAN',
            'PROGRAM / PROJECTS / ACTIVITIES,KEY INDICATORS,ANNUAL TARGETS,MONTHLY PHYSICAL PLAN',
            ',,,Jan,Feb,Mar,1st Quarter,Apr,May,Jun,2nd Quarter,Jul,Aug,Sep,3rd Quarter,Oct,Nov,Dec,4th Quarter',
            'II. SUPPORT TO OPERATIONS',
            'PRODUCTION FACILITIES MAINTAINED',
            'Smart Greenhouse,number of facilities maintained,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1',
            'III. OPERATIONS',
            'TECHNICAL SUPPORT SERVICES PROGRAM',
            'OTHER RESEARCH AND DEVELOPMENT ACTIVITIES',
            'Continuing,,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1',
            '"Mango Fruit Slicer",number of ongoing researches,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1',
            ',Data gathering,2,,,1,1,,,,,,,1,1,,,,',
            ',Manuscript writing,1,,,,,,,,,1,1,,,,,,',
        ]);

        $sheetUpload = \Illuminate\Http\UploadedFile::fake()->createWithContent('aed_bed2.csv', $sheetCsv);
        $sheetRes = $this->actingAs($encoder)
            ->postJson(route('bed2-plans.import.parse'), ['file' => $sheetUpload])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.total_rows', 4)
            ->assertJsonPath('summary.maintained_rows', 2)
            ->assertJsonPath('summary.skipped_rollups', 1)
            ->assertJsonPath('plans.1.sub_group', 'Mango Fruit Slicer')
            ->assertJsonPath('plans.2.sub_group', 'Mango Fruit Slicer')
            ->assertJsonPath('plans.2.m3_target', 1)
            ->assertJsonPath('plans.2.m9_target', 1);

        $this->actingAs($encoder)
            ->get(route('bed2-plans.create', ['year' => 2026]))
            ->assertOk()
            ->assertSee('openCsvImportModal', false);
    }
}
