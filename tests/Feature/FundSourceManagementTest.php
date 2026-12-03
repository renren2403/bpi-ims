<?php

namespace Tests\Feature;

use App\Models\Bed2DraftComment;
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

class FundSourceManagementTest extends TestCase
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
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    public function test_non_pmo_users_cannot_manage_fund_sources_in_governance(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);

        $this->actingAs($encoder)->get(route('admin.fund-sources.index'))->assertForbidden();
        $this->actingAs($head)->get(route('admin.fund-sources.index'))->assertForbidden();
        $this->actingAs($encoder)->post(route('admin.fund-sources.store'), [
            'code' => 'RICE',
            'name' => 'National Rice Program',
        ])->assertForbidden();
    }

    public function test_pmo_evaluator_can_create_edit_toggle_and_delete_unused_fund_source(): void
    {
        $evaluator = $this->createUserWithRole('evaluator');

        $this->actingAs($evaluator)
            ->get(route('admin.fund-sources.index'))
            ->assertOk()
            ->assertSee('Funding Sources Registry');

        $this->actingAs($evaluator)
            ->post(route('admin.fund-sources.store'), [
                'code' => 'hvcdp',
                'name' => 'High Value Crops Development Program',
                'description' => 'HVCDP special allotment',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.fund-sources.index'));

        $source = FundSource::where('code', 'HVCDP')->firstOrFail();
        $this->assertTrue($source->is_active);
        $this->assertSame('High Value Crops Development Program', $source->name);

        $this->actingAs($evaluator)
            ->put(route('admin.fund-sources.update', $source), [
                'code' => 'HVCDP-2',
                'name' => 'Updated HVCDP Allocation',
                'description' => 'Updated note',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.fund-sources.index'));

        $source->refresh();
        $this->assertSame('HVCDP-2', $source->code);
        $this->assertSame('Updated HVCDP Allocation', $source->name);

        $this->actingAs($evaluator)
            ->patch(route('admin.fund-sources.toggle-status', $source))
            ->assertRedirect(route('admin.fund-sources.index'));
        $this->assertFalse($source->fresh()->is_active);

        $this->actingAs($evaluator)
            ->delete(route('admin.fund-sources.destroy', $source))
            ->assertRedirect(route('admin.fund-sources.index'));
        $this->assertDatabaseMissing('fund_sources', ['id' => $source->id]);
    }

    public function test_cannot_delete_fund_source_that_has_linked_bed2_plans(): void
    {
        $evaluator = $this->createUserWithRole('evaluator');
        $source = FundSource::factory()->create(['code' => 'RICE', 'name' => 'National Rice Program']);
        Bed2Plan::factory()->create(['fund_source_id' => $source->id]);

        $this->actingAs($evaluator)
            ->delete(route('admin.fund-sources.destroy', $source))
            ->assertRedirect(route('admin.fund-sources.index'))
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('fund_sources', ['id' => $source->id]);
    }

    public function test_bed2_create_page_shows_fund_source_dropdown_and_allows_one_bed2_per_fund_source_per_ou(): void
    {
        $unit = OperatingUnit::factory()->create(['code' => 'AED']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unit->id,
        ]);

        $gaa = FundSource::firstOrCreate(['code' => 'GAA'], ['name' => 'Regular / GAA', 'is_active' => true]);
        $rice = FundSource::factory()->create(['code' => 'RICE', 'name' => 'National Rice Program', 'is_active' => true]);

        $this->actingAs($encoder)
            ->get(route('bed2-plans.create'))
            ->assertOk()
            ->assertSee('id="fundSourceSelector"', false)
            ->assertSee('National Rice Program');

        $basePayload = [
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'plans' => [
                [
                    'pap_id' => $pap->id,
                    'performance_indicator_id' => $indicator->id,
                    'annual_target' => 12,
                    'target_mode' => Bed2Plan::MODE_CUMULATIVE,
                    'm1_target' => 1, 'm2_target' => 1, 'm3_target' => 1,
                    'm4_target' => 1, 'm5_target' => 1, 'm6_target' => 1,
                    'm7_target' => 1, 'm8_target' => 1, 'm9_target' => 1,
                    'm10_target' => 1, 'm11_target' => 1, 'm12_target' => 1,
                ],
            ],
        ];

        // 1st BED-2 under GAA
        $this->actingAs($encoder)
            ->post(route('bed2-plans.store'), array_merge($basePayload, ['fund_source_id' => $gaa->id]))
            ->assertRedirect(route('bed2-plans.index', [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $gaa->id,
            ]));

        // 2nd separate BED-2 under RICE for the exact same OU & Indicator & Year succeeds
        $this->actingAs($encoder)
            ->post(route('bed2-plans.store'), array_merge($basePayload, [
                'fund_source_id' => $rice->id,
                'plans' => [
                    array_merge($basePayload['plans'][0], ['annual_target' => 24, 'm1_target' => 2, 'm2_target' => 2, 'm3_target' => 2, 'm4_target' => 2, 'm5_target' => 2, 'm6_target' => 2, 'm7_target' => 2, 'm8_target' => 2, 'm9_target' => 2, 'm10_target' => 2, 'm11_target' => 2, 'm12_target' => 2]),
                ],
            ]))
            ->assertRedirect(route('bed2-plans.index', [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $rice->id,
            ]));

        $this->assertSame(2, Bed2Plan::countWholeSubmissions(
            Bed2Plan::where('operating_unit_id', $unit->id)->where('year', 2026)
        ));

        // Submitting single duplicate indicator under the SAME fund source (GAA) is strictly blocked
        $this->actingAs($encoder)
            ->post(route('bed2-plans.store'), [
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $gaa->id,
                'pap_id' => $pap->id,
                'performance_indicator_id' => $indicator->id,
                'year' => 2026,
                'annual_target' => 12,
                'm1_target' => 12,
            ])
            ->assertSessionHasErrors('performance_indicator_id');

        // Filtering index by fund source scopes results cleanly
        $this->actingAs($encoder)
            ->get(route('bed2-plans.index', ['year' => 2026, 'fund_source_id' => $rice->id]))
            ->assertOk()
            ->assertSee('[RICE] National Rice Program')
            ->assertSee('24.00');
    }

    public function test_head_reviews_draft_comments_and_monthly_reports_are_isolated_per_fund_source(): void
    {
        $unit = OperatingUnit::factory()->create(['code' => 'AED']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $unit->id]);

        $gaa = FundSource::firstOrCreate(['code' => 'GAA'], ['name' => 'Regular / GAA', 'is_active' => true]);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);

        $gaaPlan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => 2026,
            'fund_source_id' => $gaa->id,
            'status' => 'submitted_to_head',
        ]);

        $cornPlan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => 2026,
            'fund_source_id' => $corn->id,
            'status' => 'approved',
        ]);

        // OU Head inbox lists both submissions separately
        $this->actingAs($head)
            ->get(route('head.reviews.index', ['status' => 'submitted_to_head']))
            ->assertOk()
            ->assertSee('GAA');

        // Saving overall draft comment on GAA does not attach to CORN
        $this->actingAs($head)
            ->postJson(route('head.reviews.overall-comment.store', ['year' => 2026]), [
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $gaa->id,
                'comment' => 'Adjust GAA Q2 target.',
            ])
            ->assertOk()
            ->assertJsonPath('overall_comment.fund_source_id', $gaa->id);

        $this->assertDatabaseHas('bed2_draft_comments', [
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'fund_source_id' => $gaa->id,
        ]);
        $this->assertSame(1, Bed2DraftComment::count());

        // Returning GAA does not disturb CORN approved baseline
        $this->actingAs($head)
            ->post(route('bed2-plans.batch-return'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $gaa->id,
                'remarks' => 'Please revise GAA only.',
            ])
            ->assertRedirect();

        $this->assertSame('returned', $gaaPlan->fresh()->status);
        $this->assertSame('approved', $cornPlan->fresh()->status);

        // Monthly Report saving against CORN approved baseline creates report scoped to CORN only
        ReportingPeriod::create([
            'name' => 'January 2026',
            'year' => 2026,
            'month' => 1,
            'window_start' => now()->subDay(),
            'window_end' => now()->addDay(),
            'status' => 'open',
            'is_active' => true,
        ]);

        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $corn->id,
                'year' => 2026,
                'month' => 1,
                'action' => 'submit',
                'items' => [
                    [
                        'bed2_plan_id' => $cornPlan->id,
                        'actual' => 10,
                    ],
                ],
            ])
            ->assertRedirect(route('monthly-reports.index', [
                'year' => 2026,
                'month' => 1,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $corn->id,
            ]));

        $this->assertDatabaseHas('monthly_reports', [
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'month' => 1,
            'fund_source_id' => $corn->id,
            'status' => 'submitted',
        ]);
        $this->assertSame(1, MonthlyReport::count());
    }

    public function test_dashboards_and_bed2_views_display_multi_fund_source_submissions_and_clean_js(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unit->id,
        ]);

        $gaa = FundSource::firstOrCreate(['code' => 'GAA'], ['name' => 'Regular / GAA', 'is_active' => true]);
        $corn = FundSource::factory()->create([
            'code' => 'CORN',
            'name' => 'National Corn Program',
            'is_active' => true,
        ]);

        $gaaPlan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => (int) date('Y'),
            'fund_source_id' => $gaa->id,
            'status' => 'submitted_to_head',
        ]);

        $cornPlan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => (int) date('Y'),
            'fund_source_id' => $corn->id,
            'status' => 'draft',
        ]);

        // Worksheet create view has clean JS (no broken 's ubmitBtn' syntax error) and fund source selector
        $this->actingAs($encoder)
            ->get(route('bed2-plans.create', ['year' => (int) date('Y'), 'fund_source_id' => $corn->id]))
            ->assertOk()
            ->assertSee('id="fundSourceSelector"', false)
            ->assertDontSee('s ubmitBtn')
            ->assertSee('submitBtn.disabled = true;', false);

        // Edit and Show views display Fund Source badge and fund_source_id back-link
        $this->actingAs($encoder)
            ->get(route('bed2-plans.edit', $cornPlan))
            ->assertOk()
            ->assertSee('[CORN] National Corn Program');

        $cornPlan->update(['status' => 'submitted_to_head']);

        $this->actingAs($encoder)
            ->get(route('bed2-plans.show', $cornPlan))
            ->assertOk()
            ->assertSee('fund_source_id='.$corn->id, false);

        // Encoder dashboard shows grouped BED-2 by Fund Source strip
        $this->actingAs($encoder)
            ->get(route('encoder.dashboard'))
            ->assertOk()
            ->assertSee('BED-2 by Fund Source')
            ->assertSee('GAA')
            ->assertSee('CORN')
            ->assertSee('Create Another Fund Source BED-2');

        // OU Head dashboard lists each pending Fund Source BED-2 separately
        $this->actingAs($head)
            ->get(route('head.dashboard'))
            ->assertOk()
            ->assertSee('GAA')
            ->assertSee('CORN')
            ->assertSee('fund_source_id='.$corn->id, false);
    }
}
