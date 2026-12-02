<?php

namespace Tests\Feature;

use App\Models\Bed2Plan;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeadReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    private function createUserWithRole(string $role, array $attributes = []): User
    {
        /** @var User $user */
        $user = User::factory()->create(array_merge([
            'approval_status' => 'approved',
            'is_active' => true,
        ], $attributes));
        $user->assignRole($role);

        return $user;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get(route('head.reviews.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_unauthorized_user_cannot_access_review_console(): void
    {
        $encoder = $this->createUserWithRole('encoder');

        $response = $this->actingAs($encoder)->get(route('head.reviews.index'));

        $response->assertForbidden();
    }

    public function test_ou_head_can_view_for_review_page_scoped_to_their_unit(): void
    {
        $unitA = OperatingUnit::factory()->create(['name' => 'Crop Pest Management Division', 'code' => 'CPMD']);
        $unitB = OperatingUnit::factory()->create(['name' => 'Agricultural Fisheries Division', 'code' => 'AFD']);

        $headA = $this->createUserWithRole('ou-head', [
            'name' => 'George Eliot',
            'operating_unit_id' => $unitA->id,
        ]);

        $papA = PAP::factory()->create(['code' => 'PAP-CPMD', 'name' => 'CPMD Operations']);
        $papB = PAP::factory()->create(['code' => 'PAP-AFD', 'name' => 'AFD Operations']);

        $indA = PerformanceIndicator::factory()->create([
            'pap_id' => $papA->id,
            'name' => 'Crop Inspections Unique A',
        ]);
        $indB = PerformanceIndicator::factory()->create([
            'pap_id' => $papB->id,
            'name' => 'Fishery Surveys Unique B',
        ]);

        ReportingPeriod::create([
            'name' => 'January 2026 Cycle',
            'year' => 2026,
            'month' => 1,
            'window_start' => '2026-01-01 00:00:00',
            'window_end' => '2026-01-31 23:59:59',
            'is_active' => true,
            'status' => 'open',
        ]);

        // Plan for Unit A (pending review)
        Bed2Plan::factory()->create([
            'operating_unit_id' => $unitA->id,
            'pap_id' => $papA->id,
            'performance_indicator_id' => $indA->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
            'annual_target' => 500,
        ]);

        // Plan for Unit B (pending review)
        Bed2Plan::factory()->create([
            'operating_unit_id' => $unitB->id,
            'pap_id' => $papB->id,
            'performance_indicator_id' => $indB->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
            'annual_target' => 800,
        ]);

        $response = $this->actingAs($headA)->get(route('head.reviews.index'));

        $response->assertOk();
        $response->assertSee('Crop Pest Management Division');
        $response->assertSee('For Review');
        $response->assertSee('FY 2026 BED-2 Physical Target Plan');
        $response->assertSee(route('head.reviews.show', ['year' => 2026, 'status' => 'submitted_to_head']));
        $response->assertSee('500.00');
        // Raw indicator rows should stay hidden until clicking into the BED-2 submission
        $response->assertDontSee('Crop Inspections Unique A');
        // Unit B plan total/indicator should not be visible to Head A
        $response->assertDontSee('800.00');
        $response->assertDontSee('Fishery Surveys Unique B');

        $detailResponse = $this->actingAs($headA)->get(route('head.reviews.show', ['year' => 2026]));
        $detailResponse->assertOk();
        $detailResponse->assertSee('Crop Inspections Unique A');
        $detailResponse->assertDontSee('Fishery Surveys Unique B');
    }

    public function test_ou_head_can_filter_by_status_tabs_and_pap(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'CPMD', 'code' => 'CPMD']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);

        $pap1 = PAP::factory()->create(['code' => 'PAP-1', 'name' => 'Project Alpha']);
        $pap2 = PAP::factory()->create(['code' => 'PAP-2', 'name' => 'Project Beta']);

        $ind1 = PerformanceIndicator::factory()->create([
            'pap_id' => $pap1->id,
            'name' => 'Indicator Alpha Submissions',
        ]);
        $ind2 = PerformanceIndicator::factory()->create([
            'pap_id' => $pap2->id,
            'name' => 'Indicator Beta Approved',
        ]);

        // Submitted to head plan
        Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap1->id,
            'performance_indicator_id' => $ind1->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        // Endorsed plan
        Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap2->id,
            'performance_indicator_id' => $ind2->id,
            'year' => 2026,
            'status' => 'head_approved',
        ]);

        // View endorsed tab on the BED-2 review detail: should see Beta, not Alpha indicator
        $response = $this->actingAs($head)->get(route('head.reviews.show', ['year' => 2026, 'status' => 'head_approved']));
        $response->assertOk();
        $response->assertSee('Indicator Beta Approved');
        $response->assertDontSee('Indicator Alpha Submissions');

        // View pending tab with PAP filter on the BED-2 review detail: should see Alpha indicator
        $responsePap = $this->actingAs($head)->get(route('head.reviews.show', [
            'year' => 2026,
            'status' => 'submitted_to_head',
            'pap_id' => $pap1->id,
        ]));
        $responsePap->assertOk();
        $responsePap->assertSee('Indicator Alpha Submissions');
        $responsePap->assertDontSee('Indicator Beta Approved');
    }

    public function test_ou_head_sees_for_review_sidebar_badge(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'CPMD', 'code' => 'CPMD']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $ind = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);

        Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind->id,
            'year' => (int) date('Y'),
            'status' => 'submitted_to_head',
        ]);

        $response = $this->actingAs($head)->get(route('head.dashboard'));

        $response->assertOk();
        $response->assertSee('For Review');
        $response->assertSee(route('head.reviews.index'));
    }

    public function test_ou_head_can_batch_endorse_plans(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'CPMD', 'code' => 'CPMD']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $ind1 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);
        $ind2 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);

        $plan1 = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind1->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        $plan2 = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind2->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        $response = $this->actingAs($head)->post(route('bed2-plans.batch-head-approve'), [
            'plan_ids' => [$plan1->id, $plan2->id],
        ]);

        $response->assertSessionHas('status');
        $this->assertEquals('head_approved', $plan1->fresh()->status);
        $this->assertEquals('head_approved', $plan2->fresh()->status);
        $this->assertEquals($head->id, $plan1->fresh()->head_approved_by);
    }

    public function test_ou_head_can_batch_return_plans_with_remarks(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'CPMD', 'code' => 'CPMD']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $ind1 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);
        $ind2 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);

        $plan1 = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind1->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        $plan2 = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind2->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        $response = $this->actingAs($head)->post(route('bed2-plans.batch-return'), [
            'plan_ids' => [$plan1->id, $plan2->id],
            'remarks' => 'Batch revision needed for annual physical targets.',
        ]);

        $response->assertSessionHas('status');
        $this->assertEquals('returned', $plan1->fresh()->status);
        $this->assertEquals('returned', $plan2->fresh()->status);
        $this->assertStringContainsString('Batch revision needed', $plan1->fresh()->remarks);
    }

    public function test_ou_head_can_return_plan_with_remarks(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'CPMD', 'code' => 'CPMD']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $ind = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        $response = $this->actingAs($head)->post(route('bed2-plans.return', $plan), [
            'remarks' => 'Please revise Q2 quarterly target allocation.',
        ]);

        $response->assertSessionHas('status');
        $this->assertEquals('returned', $plan->fresh()->status);
        $this->assertStringContainsString('Please revise Q2 quarterly target allocation.', $plan->fresh()->remarks);
    }

    public function test_for_review_shows_whole_bed_actions_and_endorses_entire_bed_submission(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'Crop Pest Management Division', 'code' => 'CPMD']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create(['code' => 'PAP-01', 'name' => 'Pest Program']);
        $ind1 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'name' => 'Sites inspected']);
        $ind2 = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'name' => 'Samples processed']);

        $plan1 = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind1->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);
        $plan2 = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind2->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        $inboxResponse = $this->actingAs($head)->get(route('head.reviews.index', ['year' => 2026]));
        $inboxResponse->assertOk();
        $inboxResponse->assertSee('FY 2026 BED-2 Physical Target Plan');
        $inboxResponse->assertSee('2 Indicators');
        $inboxResponse->assertSee('Open BED-2');
        $inboxResponse->assertDontSee('Sites inspected');
        $this->assertSame(1, $inboxResponse->viewData('metrics')['pending']);
        $this->assertSame(1, $inboxResponse->viewData('metrics')['total']);

        $viewResponse = $this->actingAs($head)->get(route('head.reviews.show', ['year' => 2026]));
        $viewResponse->assertOk();
        $viewResponse->assertSee('Sites inspected');
        $viewResponse->assertSee('Samples processed');
        $viewResponse->assertSee('Endorse Entire BED-2');
        $viewResponse->assertSee('Return BED-2 for Revision');
        $viewResponse->assertDontSee('Endorse Selected');
        $viewResponse->assertDontSee('select-all-plans');
        $this->assertSame(1, $viewResponse->viewData('metrics')['pending']);
        $this->assertSame(1, $viewResponse->viewData('metrics')['total']);

        $endorseResponse = $this->actingAs($head)->post(route('bed2-plans.batch-head-approve'), [
            'year' => 2026,
            'operating_unit_id' => $unit->id,
        ]);

        $endorseResponse->assertSessionHas('status');
        $this->assertEquals('head_approved', $plan1->fresh()->status);
        $this->assertEquals('head_approved', $plan2->fresh()->status);
        $this->assertEquals($head->id, $plan1->fresh()->head_approved_by);
    }

    public function test_ou_head_can_save_update_delete_cell_comments_and_return_bed_with_cell_comments(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'Crop Pest Management Division', 'code' => 'CPMD']);
        $otherUnit = OperatingUnit::factory()->create(['name' => 'Other Division', 'code' => 'OTHR']);

        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $otherHead = $this->createUserWithRole('ou-head', ['operating_unit_id' => $otherUnit->id]);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $pap = PAP::factory()->create(['code' => 'PAP-01', 'name' => 'Pest Program']);
        $ind = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'name' => 'Sites inspected']);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        // Another OU Head cannot comment on this division's plan
        $this->actingAs($otherHead)
            ->postJson(route('head.reviews.comments.store', $plan), [
                'cell_key' => 'annual_target',
                'comment' => 'Unauthorized',
            ])
            ->assertForbidden();

        // Cannot return entire BED with neither cell comments nor remarks
        $this->actingAs($head)
            ->post(route('bed2-plans.batch-return'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
                'remarks' => '',
            ])
            ->assertSessionHas('error');
        $this->assertEquals('submitted_to_head', $plan->fresh()->status);

        // Save comment on annual_target cell and q2_target cell
        $this->actingAs($head)
            ->postJson(route('head.reviews.comments.store', $plan), [
                'cell_key' => 'annual_target',
                'comment' => 'Target should be raised to 150.',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'comment' => [
                    'cell_key' => 'annual_target',
                    'comment' => 'Target should be raised to 150.',
                ],
            ]);

        $this->actingAs($head)
            ->postJson(route('head.reviews.comments.store', $plan), [
                'cell_key' => 'q2_target',
                'comment' => 'Peak rainy season allocation looks low.',
            ])
            ->assertOk();

        // Return whole BED using only cell comments (empty general remarks)
        $this->actingAs($head)
            ->post(route('bed2-plans.batch-return'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
                'remarks' => '',
            ])
            ->assertSessionHas('status');

        $plan->refresh();
        $this->assertEquals('returned', $plan->status);
        $this->assertNull($plan->remarks);

        // Encoder sees cell comments in matrix, dossier, and edit screens
        $this->actingAs($encoder)
            ->get(route('bed2-plans.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('Target should be raised to 150.')
            ->assertSee('Peak rainy season allocation looks low.');

        $this->actingAs($encoder)
            ->get(route('bed2-plans.show', $plan))
            ->assertOk()
            ->assertSee('Annual Target')
            ->assertSee('Target should be raised to 150.');

        $this->actingAs($encoder)
            ->get(route('bed2-plans.edit', $plan))
            ->assertOk()
            ->assertSee('Quarter 2 (Q2)')
            ->assertSee('Peak rainy season allocation looks low.');

        // OU Head can clear a cell comment
        $this->actingAs($head)
            ->deleteJson(route('head.reviews.comments.destroy', ['bed2Plan' => $plan->id, 'cellKey' => 'q2_target']))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('bed2_plan_comments', [
            'bed2_plan_id' => $plan->id,
            'cell_key' => 'q2_target',
        ]);
    }

    public function test_ou_head_can_comment_on_hierarchy_cells_and_save_overall_draft_comment(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'National Crop Research Center', 'code' => 'NCRC']);
        $otherUnit = OperatingUnit::factory()->create(['name' => 'Other Unit', 'code' => 'OTR']);

        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $otherHead = $this->createUserWithRole('ou-head', ['operating_unit_id' => $otherUnit->id]);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $pap = PAP::factory()->create(['code' => 'PAP-NCRC', 'name' => 'Crop Research', 'category' => 'III. Operations']);
        $ind = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'name' => 'Trials conducted',
            'activity' => 'Research & Development',
            'sub_program' => 'Varietal Trial',
        ]);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        // Comment on Program, Activity, Sub-activity, and individual Monthly cells
        foreach ([
            ['program', 'Verify program alignment'],
            ['activity', 'Clarify activity scope'],
            ['sub_activity', 'Rename sub-activity accurately'],
            ['m1_target', 'Increase January commitment'],
            ['m6_target', 'Check June peak delivery'],
            ['m12_target', 'December target looks low'],
        ] as [$cellKey, $commentText]) {
            $this->actingAs($head)
                ->postJson(route('head.reviews.comments.store', $plan), [
                    'cell_key' => $cellKey,
                    'comment' => $commentText,
                ])
                ->assertOk()
                ->assertJson([
                    'success' => true,
                    'comment' => [
                        'cell_key' => $cellKey,
                        'comment' => $commentText,
                    ],
                ]);
        }

        // Another OU Head cannot save overall draft comment for this unit
        $this->actingAs($otherHead)
            ->postJson(route('head.reviews.overall-comment.store', ['year' => 2026]), [
                'operating_unit_id' => $unit->id,
                'comment' => 'Unauthorized overall note',
            ])
            ->assertForbidden();

        // Save overall comment for whole BED-2 draft
        $this->actingAs($head)
            ->postJson(route('head.reviews.overall-comment.store', ['year' => 2026]), [
                'operating_unit_id' => $unit->id,
                'comment' => 'Please align all targets with the approved FY 2026 workplan.',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'overall_comment' => [
                    'year' => 2026,
                    'comment' => 'Please align all targets with the approved FY 2026 workplan.',
                ],
            ]);

        // Review page shows hierarchy cell markers & overall comment
        $this->actingAs($head)
            ->get(route('head.reviews.show', ['year' => 2026]))
            ->assertOk()
            ->assertSee('data-cell-key="program"', false)
            ->assertSee('data-cell-key="activity"', false)
            ->assertSee('data-cell-key="sub_activity"', false)
            ->assertSee('data-cell-key="m1_target"', false)
            ->assertSee('data-cell-key="m6_target"', false)
            ->assertSee('data-cell-key="m12_target"', false)
            ->assertSee('Jan')
            ->assertSee('Dec')
            ->assertSee('Please align all targets with the approved FY 2026 workplan.');

        // Return whole BED without extra modal remarks (overall & cell comments satisfy requirement)
        $this->actingAs($head)
            ->post(route('bed2-plans.batch-return'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
                'remarks' => '',
            ])
            ->assertSessionHas('status');

        $this->assertEquals('returned', $plan->fresh()->status);

        // Encoder sees overall draft comment on dashboard and draft worksheet + hierarchy cell comments
        $this->actingAs($encoder)
            ->get(route('encoder.dashboard'))
            ->assertOk()
            ->assertSee('Please align all targets with the approved FY 2026 workplan.');

        $this->actingAs($encoder)
            ->get(route('bed2-plans.create', ['year' => 2026]))
            ->assertOk()
            ->assertSee('Please align all targets with the approved FY 2026 workplan.')
            ->assertSee('Verify program alignment')
            ->assertSee('Clarify activity scope')
            ->assertSee('Rename sub-activity accurately')
            ->assertSee('Increase January commitment')
            ->assertSee('December target looks low');

        $this->actingAs($encoder)
            ->get(route('bed2-plans.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('Verify program alignment')
            ->assertSee('Clarify activity scope')
            ->assertSee('Rename sub-activity accurately')
            ->assertSee('Check June peak delivery')
            ->assertSee('Jan')
            ->assertSee('Dec');

        // OU Head can clear overall comment
        $this->actingAs($head)
            ->deleteJson(route('head.reviews.overall-comment.destroy', ['year' => 2026]), [
                'operating_unit_id' => $unit->id,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('bed2_draft_comments', [
            'operating_unit_id' => $unit->id,
            'year' => 2026,
        ]);
    }

    public function test_ou_head_cannot_endorse_to_pmo_while_cell_or_overall_comments_exist(): void
    {
        $unit = OperatingUnit::factory()->create(['name' => 'Test Research Center', 'code' => 'TRC']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $ind = PerformanceIndicator::factory()->create(['pap_id' => $pap->id]);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $ind->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        // 1. Cell comment blocks both single and batch PMO endorsement and disables UI endorse button
        $this->actingAs($head)
            ->postJson(route('head.reviews.comments.store', $plan), [
                'cell_key' => 'annual_target',
                'comment' => 'Revise target before endorsement.',
            ])
            ->assertOk();

        $reviewHtml = $this->actingAs($head)->get(route('head.reviews.show', ['year' => 2026]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<button[^>]*id="btn-endorse-entire-bed"[^>]*disabled/', $reviewHtml);
        $this->assertStringContainsString('Return BED-2 for Revision', $reviewHtml);

        $this->actingAs($head)
            ->post(route('bed2-plans.batch-head-approve'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
            ])
            ->assertSessionHas('error');
        $this->assertEquals('submitted_to_head', $plan->fresh()->status);

        $this->actingAs($head)
            ->post(route('bed2-plans.head-approve', $plan))
            ->assertSessionHas('error');
        $this->assertEquals('submitted_to_head', $plan->fresh()->status);

        // Clear cell comment, add overall draft comment -> still blocked
        $this->actingAs($head)
            ->deleteJson(route('head.reviews.comments.destroy', ['bed2Plan' => $plan->id, 'cellKey' => 'annual_target']))
            ->assertOk();

        $this->actingAs($head)
            ->postJson(route('head.reviews.overall-comment.store', ['year' => 2026]), [
                'operating_unit_id' => $unit->id,
                'comment' => 'Overall revisions needed.',
            ])
            ->assertOk();

        $this->actingAs($head)
            ->post(route('bed2-plans.batch-head-approve'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
            ])
            ->assertSessionHas('error');
        $this->assertEquals('submitted_to_head', $plan->fresh()->status);

        // Return to encoder works while comments exist
        $this->actingAs($head)
            ->post(route('bed2-plans.batch-return'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
                'remarks' => '',
            ])
            ->assertSessionHas('status');
        $this->assertEquals('returned', $plan->fresh()->status);

        // Once comments are cleared and status is back to submitted_to_head, endorsement succeeds
        $plan->refresh()->update(['status' => 'submitted_to_head']);
        $this->actingAs($head)
            ->deleteJson(route('head.reviews.overall-comment.destroy', ['year' => 2026]), [
                'operating_unit_id' => $unit->id,
            ])
            ->assertOk();

        $this->actingAs($head)
            ->post(route('bed2-plans.batch-head-approve'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
            ])
            ->assertSessionHas('status');
        $this->assertEquals('head_approved', $plan->fresh()->status);
    }

    public function test_division_return_remarks_and_cross_indicator_comments_robustly_block_endorsement_until_cleared(): void
    {
        $unit = OperatingUnit::factory()->create();
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);

        $planA = Bed2Plan::factory()->submittedToHead()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'remarks' => 'Returned by Division Chief: revise baseline figures',
        ]);
        $planB = Bed2Plan::factory()->submittedToHead()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'remarks' => 'Returned by Division Chief: revise baseline figures',
        ]);

        // Even if bed2_draft_comments is empty, active Division Chief return remarks still block endorsement
        $this->actingAs($head)
            ->post(route('bed2-plans.batch-head-approve'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
            ])
            ->assertSessionHas('error');
        $this->assertEquals('submitted_to_head', $planA->fresh()->status);

        $this->actingAs($head)
            ->get(route('head.reviews.show', ['year' => 2026]))
            ->assertOk()
            ->assertSee('id="form-endorse-entire-bed"', false)
            ->assertSee('revise baseline figures')
            ->assertSee('disabled', false);

        // Clearing overall comments also clears Division Chief return remarks on submitted plans
        $this->actingAs($head)
            ->deleteJson(route('head.reviews.overall-comment.destroy', ['year' => 2026]), [
                'operating_unit_id' => $unit->id,
            ])
            ->assertOk();

        $this->assertNull($planA->fresh()->remarks);
        $this->assertNull($planB->fresh()->remarks);

        // A cell comment on plan A also blocks single-plan endorsement of sibling plan B in the same BED-2
        $this->actingAs($head)
            ->postJson(route('head.reviews.comments.store', $planA), [
                'cell_key' => 'm1_target',
                'comment' => 'Check Jan milestone.',
            ])
            ->assertOk();

        $this->actingAs($head)
            ->post(route('bed2-plans.head-approve', $planB))
            ->assertSessionHas('error');
        $this->assertEquals('submitted_to_head', $planB->fresh()->status);

        // Clear the cell comment -> endorsement succeeds
        $this->actingAs($head)
            ->deleteJson(route('head.reviews.comments.destroy', ['bed2Plan' => $planA->id, 'cellKey' => 'm1_target']))
            ->assertOk();

        $this->actingAs($head)
            ->post(route('bed2-plans.batch-head-approve'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
            ])
            ->assertSessionHas('status');

        $this->assertEquals('head_approved', $planA->fresh()->status);
        $this->assertEquals('head_approved', $planB->fresh()->status);
    }
}
