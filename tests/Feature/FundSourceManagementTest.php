<?php

namespace Tests\Feature;

use App\Mail\Bed2SubmittedToHeadMail;
use App\Mail\WorkflowAlertMail;
use App\Models\Bed2DraftComment;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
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

    public function test_monthly_print_preview_dashboards_compliance_grid_and_emails_preserve_fund_source_context(): void
    {
        $year = (int) date('Y');
        $unit = OperatingUnit::factory()->create(['name' => 'Agricultural Engineering Division', 'code' => 'AED']);
        $encoder = $this->createUserWithRole('encoder', [
            'operating_unit_id' => $unit->id,
            'email' => 'aed-enc@bpi.gov.ph',
            'is_active' => true,
            'approval_status' => 'approved',
        ]);
        $head = $this->createUserWithRole('ou-head', [
            'operating_unit_id' => $unit->id,
            'email' => 'aed-head@bpi.gov.ph',
            'is_active' => true,
            'approval_status' => 'approved',
        ]);
        $evaluator = $this->createUserWithRole('evaluator', [
            'email' => 'pmo-eval@bpi.gov.ph',
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unit->id,
        ]);

        $gaa = FundSource::firstOrCreate(['code' => 'GAA'], ['name' => 'Regular / GAA', 'is_active' => true]);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);
        $rice = FundSource::factory()->create(['code' => 'RICE', 'name' => 'National Rice Program', 'is_active' => true]);

        $period = ReportingPeriod::create([
            'name' => "March {$year}",
            'year' => $year,
            'month' => 3,
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'status' => 'open',
            'is_active' => true,
        ]);

        $gaaPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'annual_target' => 12,
            'm3_target' => 12,
            'q1_target' => 12,
        ]);
        $cornPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => $year,
            'fund_source_id' => $corn->id,
            'annual_target' => 24,
            'm3_target' => 24,
            'q1_target' => 24,
        ]);

        // Two monthly reports for the same OU & Month under different fund sources
        $gaaReport = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $period->id,
            'fund_source_id' => $gaa->id,
            'year' => $year,
            'month' => 3,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        $cornReport = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $period->id,
            'fund_source_id' => $corn->id,
            'year' => $year,
            'month' => 3,
            'status' => 'submitted',
            'submitted_by' => $encoder->id,
            'submitted_at' => now(),
        ]);

        // 1. Print preview links for CORN preserve fund_source_id
        $expectedPrintBackUrl = route('monthly-reports.index', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $corn->id,
        ]);
        $expectedPrintCsvUrl = route('monthly-reports.export.csv', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $corn->id,
        ]);
        $this->actingAs($evaluator)
            ->get(route('monthly-reports.export.print', [
                'year' => $year,
                'month' => 3,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $corn->id,
            ]))
            ->assertOk()
            ->assertSee($expectedPrintBackUrl)
            ->assertSee($expectedPrintCsvUrl);

        // 2. Evaluator dashboard monthly queue shows CORN badge & Validate link with fund_source_id
        $this->actingAs($evaluator)
            ->get(route('evaluator.dashboard'))
            ->assertOk()
            ->assertSee('CORN')
            ->assertSee(route('monthly-reports.index', [
                'year' => $year,
                'month' => 3,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $corn->id,
            ]));

        // 3. OU Head dashboard shows submitted monthly report with fund_source_id AND accurate Draft/Returned count
        Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => $year,
            'fund_source_id' => $rice->id,
            'status' => 'draft',
        ]);
        $extraFs = FundSource::factory()->create(['code' => 'HVCDP', 'name' => 'High Value Crops', 'is_active' => true]);
        Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => $year,
            'fund_source_id' => $extraFs->id,
            'status' => 'returned',
        ]);

        // Also test second pending monthly report (GAA submitted alongside CORN submitted)
        $gaaReport->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->actingAs($head)
            ->get(route('head.dashboard'))
            ->assertOk()
            ->assertSee(route('monthly-reports.index', ['year' => $year, 'month' => 3, 'fund_source_id' => $gaa->id]))
            ->assertSee(route('monthly-reports.index', ['year' => $year, 'month' => 3, 'fund_source_id' => $corn->id]))
            ->assertSee('2 <span', false);

        // 4. Compliance grid links Ret cell to CORN (returned) rather than GAA (evaluated)
        $gaaReport->update(['status' => 'evaluated']);
        $cornReport->update(['status' => 'returned', 'remarks' => 'Returned by PMO: Fix actuals.']);
        $this->actingAs($evaluator)
            ->get(route('evaluator.dashboard'))
            ->assertOk()
            ->assertSee(route('monthly-reports.index', [
                'year' => $year,
                'month' => 3,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $corn->id,
            ]));

        // 5. Encoder dashboard displays per-fund-source monthly status pills & fund_source_id selector when 2 submittable BED-2s exist
        $this->actingAs($encoder)
            ->get(route('encoder.dashboard'))
            ->assertOk()
            ->assertSee('Monthly Status by Fund Source:')
            ->assertSee(route('monthly-reports.index', ['year' => $year, 'month' => 3, 'fund_source_id' => $corn->id]))
            ->assertSee('name="fund_source_id" aria-label="Funding Source to Submit"', false);

        // 6. Workflow emails include fund_source_id in URLs & Funding Source in HTML
        $this->actingAs($encoder)->post(route('monthly-reports.save'), [
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $corn->id,
            'year' => $year,
            'month' => 3,
            'action' => 'submit',
            'items' => [
                ['bed2_plan_id' => $cornPlan->id, 'actual' => 24],
            ],
        ])->assertRedirect();

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($year, $unit, $corn): bool {
            if ($mail->eventKey !== 'monthly.submitted') {
                return false;
            }
            $mail->assertSeeInHtml('[CORN] National Corn Program');
            $mail->assertSeeInHtml('fund_source_id='.$corn->id);
            $mail->assertSeeInHtml("operating_unit_id={$unit->id}");
            $mail->assertSeeInHtml("year={$year}");

            return true;
        });

        // Unlock approved email includes fund_source_id
        $unlock = UnlockRequest::create([
            'monthly_report_id' => $cornReport->id,
            'operating_unit_id' => $unit->id,
            'requested_by' => $encoder->id,
            'reason' => 'Late verification.',
            'status' => 'pending',
        ]);
        $this->actingAs($evaluator)->post(route('unlock-requests.approve', $unlock), [
            'duration_hours' => 24,
        ])->assertRedirect();

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($corn): bool {
            if ($mail->eventKey !== 'unlock.approved') {
                return false;
            }
            $mail->assertSeeInHtml('[CORN] National Corn Program');
            $mail->assertSeeInHtml('fund_source_id='.$corn->id);

            return true;
        });

        // Batch BED-2 submission & PMO approval emails include fund_source_id
        $ricePlan = Bed2Plan::where('fund_source_id', $rice->id)->firstOrFail();
        $ricePlan->update([
            'annual_target' => 12,
            'q1_target' => 12, 'q2_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 12, 'm2_target' => 0, 'm3_target' => 0,
            'm4_target' => 0, 'm5_target' => 0, 'm6_target' => 0,
            'm7_target' => 0, 'm8_target' => 0, 'm9_target' => 0,
            'm10_target' => 0, 'm11_target' => 0, 'm12_target' => 0,
        ]);

        $this->actingAs($encoder)->post(route('bed2-plans.batch-submit-head'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $rice->id,
        ])->assertRedirect();

        Mail::assertQueued(Bed2SubmittedToHeadMail::class, function (Bed2SubmittedToHeadMail $mail) use ($rice, $year): bool {
            $mail->assertSeeInHtml('[RICE] National Rice Program');
            $mail->assertSeeInHtml(route('head.reviews.show', ['year' => $year, 'fund_source_id' => $rice->id]));

            return $mail->fundSource?->is($rice) ?? false;
        });

        $this->actingAs($evaluator)->post(route('bed2-plans.batch-pmo-approve'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $rice->id,
        ])->assertRedirect();

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($rice): bool {
            if ($mail->eventKey !== 'bed2.approved') {
                return false;
            }
            $mail->assertSeeInHtml('[RICE] National Rice Program');
            $mail->assertSeeInHtml('fund_source_id='.$rice->id);

            return true;
        });
    }

    public function test_encoder_cannot_overwrite_locked_fund_source_from_bed2_worksheet_and_sees_lock_banner(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $indGaa = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $unit->id]);
        $indExtra = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $unit->id]);
        $indRice = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $unit->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE) ?? FundSource::factory()->create(['code' => FundSource::DEFAULT_CODE, 'is_active' => true]);
        $rice = FundSource::factory()->create(['code' => 'RICE', 'name' => 'National Rice Program', 'is_active' => true]);
        $year = 2026;

        $gaaPlan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indGaa->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'annual_target' => 120,
            'q1_target' => 30, 'q2_target' => 30, 'q3_target' => 30, 'q4_target' => 30,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 10, 'm5_target' => 10, 'm6_target' => 10,
            'm7_target' => 10, 'm8_target' => 10, 'm9_target' => 10,
            'm10_target' => 10, 'm11_target' => 10, 'm12_target' => 10,
            'status' => 'approved',
        ]);

        $ricePlan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indRice->id,
            'year' => $year,
            'fund_source_id' => $rice->id,
            'annual_target' => 12,
            'status' => 'draft',
        ]);

        // Worksheet renders lock banner and preserves fund_source_id on Back to Matrix
        $createResponse = $this->actingAs($encoder)->get(route('bed2-plans.create', [
            'year' => $year,
            'fund_source_id' => $gaa->id,
        ]));
        $createResponse->assertOk()
            ->assertSee('Worksheet Locked')
            ->assertSee(route('bed2-plans.index', ['year' => $year, 'fund_source_id' => $gaa->id]));
        $this->assertDoesNotMatchRegularExpression('/<button\s+<button/', $createResponse->getContent());

        // Batch store on locked GAA is blocked for encoders
        $this->actingAs($encoder)->post(route('bed2-plans.store'), [
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'plans' => [
                [
                    'pap_id' => $pap->id,
                    'performance_indicator_id' => $indGaa->id,
                    'indicator_name' => $indGaa->name,
                    'annual_target' => 999,
                    'm1_target' => 999,
                ],
            ],
        ])->assertSessionHas('error');

        $gaaPlan->refresh();
        $this->assertSame('approved', $gaaPlan->status);
        $this->assertEquals(120, (float) $gaaPlan->annual_target);

        // Single-plan fallback store on locked GAA is also blocked for encoders
        $this->actingAs($encoder)->post(route('bed2-plans.store'), [
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indExtra->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'annual_target' => 50,
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('bed2_plans', [
            'operating_unit_id' => $unit->id,
            'performance_indicator_id' => $indExtra->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
        ]);

        // Separate draft fund source (RICE) remains editable by the encoder
        $this->actingAs($encoder)->post(route('bed2-plans.store'), [
            'year' => $year,
            'fund_source_id' => $rice->id,
            'plans' => [
                [
                    'pap_id' => $pap->id,
                    'performance_indicator_id' => $indRice->id,
                    'indicator_name' => $indRice->name,
                    'annual_target' => 24,
                    'm1_target' => 24,
                ],
            ],
        ])->assertSessionHas('status');

        $ricePlan->refresh();
        $this->assertSame('draft', $ricePlan->status);
        $this->assertEquals(24, (float) $ricePlan->annual_target);
    }

    public function test_pmo_saving_approved_bed2_worksheet_preserves_approved_status(): void
    {
        $unit = OperatingUnit::factory()->create();
        $evaluator = $this->createUserWithRole('evaluator');
        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $unit->id]);
        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE) ?? FundSource::factory()->create(['code' => FundSource::DEFAULT_CODE, 'is_active' => true]);
        $year = 2026;

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indicator->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'annual_target' => 120,
            'q1_target' => 30, 'q2_target' => 30, 'q3_target' => 30, 'q4_target' => 30,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 10, 'm5_target' => 10, 'm6_target' => 10,
            'm7_target' => 10, 'm8_target' => 10, 'm9_target' => 10,
            'm10_target' => 10, 'm11_target' => 10, 'm12_target' => 10,
            'status' => 'approved',
        ]);

        $this->actingAs($evaluator)->get(route('bed2-plans.create', [
            'operating_unit_id' => $unit->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
        ]))
            ->assertOk()
            ->assertSee('PMO Override Mode')
            ->assertSee('Save BED-2 Changes');

        $this->actingAs($evaluator)->post(route('bed2-plans.store'), [
            'operating_unit_id' => $unit->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'plans' => [
                [
                    'pap_id' => $pap->id,
                    'performance_indicator_id' => $indicator->id,
                    'indicator_name' => $indicator->name,
                    'annual_target' => 240,
                    'm1_target' => 20, 'm2_target' => 20, 'm3_target' => 20,
                    'm4_target' => 20, 'm5_target' => 20, 'm6_target' => 20,
                    'm7_target' => 20, 'm8_target' => 20, 'm9_target' => 20,
                    'm10_target' => 20, 'm11_target' => 20, 'm12_target' => 20,
                ],
            ],
        ])->assertSessionHas('status');

        $plan->refresh();
        $this->assertEquals(240, (float) $plan->annual_target);
        $this->assertSame('approved', $plan->status);
    }

    public function test_editing_shared_indicator_in_one_fund_source_does_not_mutate_another_fund_source_indicator(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $sharedIndicator = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unit->id,
            'activity' => 'Seed Distribution',
            'name' => 'Original Seed Indicator',
        ]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE) ?? FundSource::factory()->create(['code' => FundSource::DEFAULT_CODE, 'is_active' => true]);
        $rice = FundSource::factory()->create(['code' => 'RICE', 'name' => 'National Rice Program', 'is_active' => true]);
        $year = 2026;

        $gaaPlan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $sharedIndicator->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'status' => 'approved',
        ]);
        $ricePlan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $sharedIndicator->id,
            'year' => $year,
            'fund_source_id' => $rice->id,
            'status' => 'draft',
        ]);

        $this->actingAs($encoder)->post(route('bed2-plans.store'), [
            'year' => $year,
            'fund_source_id' => $rice->id,
            'plans' => [
                [
                    'pap_id' => $pap->id,
                    'performance_indicator_id' => $sharedIndicator->id,
                    'activity' => 'Seed Distribution',
                    'indicator_name' => 'Rice-Specific Hybrid Indicator',
                    'annual_target' => 36,
                    'm1_target' => 36,
                ],
            ],
        ])->assertSessionHas('status');

        $sharedIndicator->refresh();
        $gaaPlan->refresh();
        $ricePlan->refresh();

        $this->assertSame('Original Seed Indicator', $sharedIndicator->name);
        $this->assertSame($sharedIndicator->id, $gaaPlan->performance_indicator_id);
        $this->assertNotSame($sharedIndicator->id, $ricePlan->performance_indicator_id);
        $this->assertSame('Rice-Specific Hybrid Indicator', $ricePlan->performanceIndicator->name);
        $this->assertSame(
            1,
            Bed2Plan::where('operating_unit_id', $unit->id)
                ->where('year', $year)
                ->where('fund_source_id', $rice->id)
                ->count()
        );
    }

    public function test_batch_workflow_actions_block_ambiguous_multi_fund_source_requests_and_allow_scoped_requests(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $evaluator = $this->createUserWithRole('evaluator');

        $pap = PAP::factory()->create();
        $indGaa = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $unit->id]);
        $indRice = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $unit->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE) ?? FundSource::factory()->create(['code' => FundSource::DEFAULT_CODE, 'is_active' => true]);
        $rice = FundSource::factory()->create(['code' => 'RICE', 'name' => 'National Rice Program', 'is_active' => true]);
        $year = 2026;

        $balancedTargets = [
            'annual_target' => 12,
            'q1_target' => 12, 'q2_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 12, 'm2_target' => 0, 'm3_target' => 0,
            'm4_target' => 0, 'm5_target' => 0, 'm6_target' => 0,
            'm7_target' => 0, 'm8_target' => 0, 'm9_target' => 0,
            'm10_target' => 0, 'm11_target' => 0, 'm12_target' => 0,
        ];

        $gaaPlan = Bed2Plan::factory()->create(array_merge($balancedTargets, [
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indGaa->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'status' => 'draft',
        ]));
        $ricePlan = Bed2Plan::factory()->create(array_merge($balancedTargets, [
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indRice->id,
            'year' => $year,
            'fund_source_id' => $rice->id,
            'status' => 'draft',
        ]));

        // 1. Batch submit without fund_source_id blocks ambiguous multi-fund-source submission
        $this->actingAs($encoder)->post(route('bed2-plans.batch-submit-head'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
        ])->assertSessionHas('error');
        $this->assertSame('draft', $gaaPlan->fresh()->status);
        $this->assertSame('draft', $ricePlan->fresh()->status);

        // Scoped batch submit affects only GAA
        $this->actingAs($encoder)->post(route('bed2-plans.batch-submit-head'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $gaa->id,
        ])->assertSessionHas('status');
        $this->assertSame('submitted_to_head', $gaaPlan->fresh()->status);
        $this->assertSame('draft', $ricePlan->fresh()->status);

        // 2. Batch head approve without fund_source_id blocks when both GAA and RICE are submitted_to_head
        $ricePlan->update(['status' => 'submitted_to_head']);
        $this->actingAs($head)->post(route('bed2-plans.batch-head-approve'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
        ])->assertSessionHas('error');
        $this->assertSame('submitted_to_head', $gaaPlan->fresh()->status);
        $this->assertSame('submitted_to_head', $ricePlan->fresh()->status);

        // Scoped batch head approve affects only GAA
        $this->actingAs($head)->post(route('bed2-plans.batch-head-approve'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $gaa->id,
        ])->assertSessionHas('status');
        $this->assertSame('head_approved', $gaaPlan->fresh()->status);
        $this->assertSame('submitted_to_head', $ricePlan->fresh()->status);

        // 3. Batch PMO approve without fund_source_id blocks when both GAA and RICE are head_approved
        $ricePlan->update(['status' => 'head_approved']);
        $this->actingAs($evaluator)->post(route('bed2-plans.batch-pmo-approve'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
        ])->assertSessionHas('error');
        $this->assertSame('head_approved', $gaaPlan->fresh()->status);
        $this->assertSame('head_approved', $ricePlan->fresh()->status);

        // Scoped batch PMO approve affects only GAA
        $this->actingAs($evaluator)->post(route('bed2-plans.batch-pmo-approve'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $gaa->id,
        ])->assertSessionHas('status');
        $this->assertSame('approved', $gaaPlan->fresh()->status);
        $this->assertSame('head_approved', $ricePlan->fresh()->status);

        // 4. Batch return without fund_source_id blocks when both GAA and RICE are pending
        $gaaPlan->update(['status' => 'submitted_to_head']);
        $ricePlan->update(['status' => 'submitted_to_head']);
        $this->actingAs($head)->post(route('bed2-plans.batch-return'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
            'remarks' => 'Please revise.',
        ])->assertSessionHas('error');
        $this->assertSame('submitted_to_head', $gaaPlan->fresh()->status);
        $this->assertSame('submitted_to_head', $ricePlan->fresh()->status);

        // Scoped batch return affects only GAA
        $this->actingAs($head)->post(route('bed2-plans.batch-return'), [
            'year' => $year,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $gaa->id,
            'remarks' => 'Please revise GAA.',
        ])->assertSessionHas('status');
        $this->assertSame('returned', $gaaPlan->fresh()->status);
        $this->assertSame('submitted_to_head', $ricePlan->fresh()->status);
    }

    public function test_monthly_reports_page_displays_fund_source_status_pills_and_smart_defaults_by_role(): void
    {
        $year = 2026;
        $unit = OperatingUnit::factory()->create(['name' => 'Agricultural Engineering Division', 'code' => 'AED']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $pap = PAP::factory()->create();
        $indicator = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $unit->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE) ?? FundSource::factory()->create(['code' => FundSource::DEFAULT_CODE, 'name' => 'Regular / GAA', 'is_active' => true]);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);
        $rice = FundSource::factory()->create(['code' => 'RICE', 'name' => 'National Rice Program', 'is_active' => true]);

        $period = ReportingPeriod::create([
            'year' => $year,
            'month' => 3,
            'name' => "March {$year}",
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        foreach ([$gaa, $corn, $rice] as $fs) {
            Bed2Plan::factory()->approved()->create([
                'operating_unit_id' => $unit->id,
                'pap_id' => $pap->id,
                'performance_indicator_id' => $indicator->id,
                'year' => $year,
                'fund_source_id' => $fs->id,
            ]);
        }

        MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $period->id,
            'fund_source_id' => $gaa->id,
            'year' => $year,
            'month' => 3,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $period->id,
            'fund_source_id' => $corn->id,
            'year' => $year,
            'month' => 3,
            'status' => 'submitted',
            'submitted_by' => $encoder->id,
            'submitted_at' => now(),
        ]);
        MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $period->id,
            'fund_source_id' => $rice->id,
            'year' => $year,
            'month' => 3,
            'status' => 'returned',
            'remarks' => 'Returned by PMO: Revise Rice actuals.',
            'submitted_by' => $encoder->id,
        ]);

        // Encoder without explicit fund_source_id smart-defaults to RICE (returned) and sees status pills
        $encoderRes = $this->actingAs($encoder)->get(route('monthly-reports.index', ['year' => $year, 'month' => 3]));
        $encoderRes->assertOk()
            ->assertSee('id="monthly-fund-source-pills"', false)
            ->assertDontSee('id="pmo-validation-queue"', false)
            ->assertSee('1/3 Validated')
            ->assertSee('Validated')
            ->assertSee('For Chief')
            ->assertSee('Returned')
            ->assertSee('Returned for Revision')
            ->assertSee('Revise Rice actuals.');

        // OU Head without explicit fund_source_id smart-defaults to CORN (submitted) ready to endorse
        $headRes = $this->actingAs($head)->get(route('monthly-reports.index', ['year' => $year, 'month' => 3]));
        $headRes->assertOk()
            ->assertSee('Submitted to Chief')
            ->assertSee('Endorse to PMO')
            ->assertSee('[CORN] National Corn Program');

        // Explicit fund_source_id overrides smart default cleanly
        $this->actingAs($encoder)->get(route('monthly-reports.index', [
            'year' => $year,
            'month' => 3,
            'fund_source_id' => $gaa->id,
        ]))
            ->assertOk()
            ->assertSee('Validated & Locked')
            ->assertSee("[{$gaa->code}] {$gaa->name}");
    }

    public function test_pmo_monthly_reports_displays_validation_queue_smart_defaults_and_other_month_jumps(): void
    {
        $year = 2026;
        $ouAed = OperatingUnit::factory()->create(['name' => 'Agricultural Engineering Division', 'code' => 'AED']);
        $ouNsqcs = OperatingUnit::factory()->create(['name' => 'National Seed Quality Control Services', 'code' => 'NSQCS']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $ouAed->id]);
        $evaluator = $this->createUserWithRole('evaluator');
        $pap = PAP::factory()->create();
        $indAed = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $ouAed->id]);
        $indNsqcs = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $ouNsqcs->id]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE) ?? FundSource::factory()->create(['code' => FundSource::DEFAULT_CODE, 'name' => 'Regular / GAA', 'is_active' => true]);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);

        $febPeriod = ReportingPeriod::create([
            'year' => $year,
            'month' => 2,
            'name' => "February {$year}",
            'window_start' => now()->subDays(30),
            'window_end' => now()->subDays(20),
            'is_active' => false,
            'status' => 'closed',
        ]);
        $marPeriod = ReportingPeriod::create([
            'year' => $year,
            'month' => 3,
            'name' => "March {$year}",
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        foreach ([$gaa, $corn] as $fs) {
            Bed2Plan::factory()->approved()->create([
                'operating_unit_id' => $ouAed->id,
                'pap_id' => $pap->id,
                'performance_indicator_id' => $indAed->id,
                'year' => $year,
                'fund_source_id' => $fs->id,
            ]);
            Bed2Plan::factory()->approved()->create([
                'operating_unit_id' => $ouNsqcs->id,
                'pap_id' => $pap->id,
                'performance_indicator_id' => $indNsqcs->id,
                'year' => $year,
                'fund_source_id' => $fs->id,
            ]);
        }

        // March reports: AED/GAA (evaluated), AED/CORN (submitted), NSQCS/CORN (head_approved -> ready for PMO!)
        MonthlyReport::create([
            'operating_unit_id' => $ouAed->id,
            'reporting_period_id' => $marPeriod->id,
            'fund_source_id' => $gaa->id,
            'year' => $year,
            'month' => 3,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        $aedCornReport = MonthlyReport::create([
            'operating_unit_id' => $ouAed->id,
            'reporting_period_id' => $marPeriod->id,
            'fund_source_id' => $corn->id,
            'year' => $year,
            'month' => 3,
            'status' => 'submitted',
            'submitted_by' => $encoder->id,
            'submitted_at' => now(),
        ]);
        $nsqcsCornReport = MonthlyReport::create([
            'operating_unit_id' => $ouNsqcs->id,
            'reporting_period_id' => $marPeriod->id,
            'fund_source_id' => $corn->id,
            'year' => $year,
            'month' => 3,
            'status' => 'head_approved',
            'submitted_by' => $encoder->id,
            'submitted_at' => now(),
        ]);

        // February report pending PMO validation
        MonthlyReport::create([
            'operating_unit_id' => $ouAed->id,
            'reporting_period_id' => $febPeriod->id,
            'fund_source_id' => $gaa->id,
            'year' => $year,
            'month' => 2,
            'status' => 'head_approved',
            'submitted_by' => $encoder->id,
        ]);

        // PMO visiting without OU or FS smart-defaults straight to NSQCS + CORN (head_approved)
        $pmoRes = $this->actingAs($evaluator)->get(route('monthly-reports.index', ['year' => $year, 'month' => 3]));
        $pmoRes->assertOk()
            ->assertSee('id="pmo-validation-queue"', false)
            ->assertSee('1 Ready for PMO')
            ->assertSee('1 Awaiting Chief')
            ->assertSee('Viewing')
            ->assertSee('Endorsed to PMO')
            ->assertSee('Validate & Lock')
            ->assertSee('NSQCS')
            ->assertSee('Feb (1)')
            ->assertSee(route('monthly-reports.index', [
                'year' => $year,
                'month' => 3,
                'operating_unit_id' => $ouAed->id,
                'fund_source_id' => $corn->id,
            ]));

        // When a second endorsed report exists in March, PMO sees "Next Ready to Validate" pointing to it
        $aedCornReport->update(['status' => 'head_approved']);
        $this->actingAs($evaluator)->get(route('monthly-reports.index', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => $nsqcsCornReport->operating_unit_id,
            'fund_source_id' => $nsqcsCornReport->fund_source_id,
        ]))
            ->assertOk()
            ->assertSee('2 Ready for PMO')
            ->assertSee('Next Ready to Validate');
    }

    public function test_operating_unit_consolidated_monthly_view_print_and_csv_combine_all_fund_sources(): void
    {
        $year = 2026;
        $unit = OperatingUnit::factory()->create(['name' => 'Agricultural Engineering Division', 'code' => 'AED']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $evaluator = $this->createUserWithRole('evaluator');
        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS']);

        $indGaa = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unit->id,
            'name' => 'GAA Cumulative Equipment Inspected',
        ]);
        $indRice = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unit->id,
            'name' => 'RICE Facilities Maintained',
        ]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE) ?? FundSource::factory()->create(['code' => FundSource::DEFAULT_CODE, 'name' => 'Regular / GAA', 'is_active' => true]);
        $rice = FundSource::factory()->create(['code' => 'RICE', 'name' => 'National Rice Program', 'is_active' => true]);

        $febPeriod = ReportingPeriod::create([
            'year' => $year,
            'month' => 2,
            'name' => "February {$year}",
            'window_start' => now()->subDays(30),
            'window_end' => now()->subDays(20),
            'is_active' => false,
            'status' => 'closed',
        ]);
        $marPeriod = ReportingPeriod::create([
            'year' => $year,
            'month' => 3,
            'name' => "March {$year}",
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $gaaPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indGaa->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'target_mode' => Bed2Plan::MODE_CUMULATIVE,
            'annual_target' => 50,
            'q1_target' => 25, 'q2_target' => 25, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 0, 'm2_target' => 10, 'm3_target' => 15,
            'm4_target' => 25, 'm5_target' => 0, 'm6_target' => 0,
            'm7_target' => 0, 'm8_target' => 0, 'm9_target' => 0,
            'm10_target' => 0, 'm11_target' => 0, 'm12_target' => 0,
        ]);

        $ricePlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indRice->id,
            'year' => $year,
            'fund_source_id' => $rice->id,
            'target_mode' => Bed2Plan::MODE_MAINTAINED,
            'annual_target' => 1,
            'q1_target' => 1, 'q2_target' => 1, 'q3_target' => 1, 'q4_target' => 1,
            'm1_target' => 1, 'm2_target' => 1, 'm3_target' => 1,
            'm4_target' => 1, 'm5_target' => 1, 'm6_target' => 1,
            'm7_target' => 1, 'm8_target' => 1, 'm9_target' => 1,
            'm10_target' => 1, 'm11_target' => 1, 'm12_target' => 1,
        ]);

        // February GAA report (actual = 10) + February RICE report (actual = 0 to verify Selected-Month Actual for maintained)
        $febGaa = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $febPeriod->id,
            'fund_source_id' => $gaa->id,
            'year' => $year,
            'month' => 2,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $febGaa->id,
            'bed2_plan_id' => $gaaPlan->id,
            'performance_indicator_id' => $indGaa->id,
            'target' => 10,
            'actual' => 10,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        // March GAA report (evaluated, actual = 15 => YTD = 25) & March RICE report (submitted, actual = 1 => Selected-Month Actual = 1)
        $marGaa = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $marPeriod->id,
            'fund_source_id' => $gaa->id,
            'year' => $year,
            'month' => 3,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
            'evaluated_by' => $evaluator->id,
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $marGaa->id,
            'bed2_plan_id' => $gaaPlan->id,
            'performance_indicator_id' => $indGaa->id,
            'target' => 15,
            'actual' => 15,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        $marRice = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $marPeriod->id,
            'fund_source_id' => $rice->id,
            'year' => $year,
            'month' => 3,
            'status' => 'submitted',
            'submitted_by' => $encoder->id,
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $marRice->id,
            'bed2_plan_id' => $ricePlan->id,
            'performance_indicator_id' => $indRice->id,
            'target' => 1,
            'actual' => 1,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        // 1. Consolidated OU Web View renders read-only across GAA + RICE with YTD cumulative & Selected-Month maintained values
        $consolidatedUrl = route('monthly-reports.index', [
            'year' => $year,
            'month' => 3,
            'fund_source_id' => 'all',
        ]);
        $consolidatedPrintUrl = route('monthly-reports.export.print', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => 'all',
        ]);
        $consolidatedCsvUrl = route('monthly-reports.export.csv', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => 'all',
        ]);

        $this->actingAs($encoder)->get($consolidatedUrl)
            ->assertOk()
            ->assertSee('id="consolidated-ou-banner"', false)
            ->assertSee('ALL FUNDING SOURCES (CONSOLIDATED)')
            ->assertSee('1/2 Validated')
            ->assertSee('[GAA]')
            ->assertSee('[RICE]')
            ->assertSee('GAA Cumulative Equipment Inspected')
            ->assertSee('RICE Facilities Maintained')
            ->assertSee('25.00')
            ->assertSee($consolidatedPrintUrl)
            ->assertSee($consolidatedCsvUrl)
            ->assertDontSee('id="btn-monthly-save-draft"', false)
            ->assertDontSee('id="btn-monthly-submit"', false)
            ->assertDontSee('Reporting Period Locked');

        // Privileged evaluator can also open Consolidated view with operating_unit_id=unit & fund_source_id=all
        $this->actingAs($evaluator)->get(route('monthly-reports.index', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => 'all',
        ]))
            ->assertOk()
            ->assertSee('id="consolidated-ou-banner"', false)
            ->assertDontSee('Validate & Lock');

        // 2. Consolidated Print Preview renders both Fund Sources + Funding Source Sign-Off Summary + preserves fund_source_id=all links
        $this->actingAs($evaluator)->get($consolidatedPrintUrl)
            ->assertOk()
            ->assertSee('All Funding Sources (Consolidated')
            ->assertSee('CONSOLIDATED (1/2 VALIDATED)')
            ->assertSee('Funding Source Sign-Off Summary')
            ->assertSee('GAA Cumulative Equipment Inspected')
            ->assertSee('RICE Facilities Maintained')
            ->assertSee('25.00')
            ->assertSee($consolidatedCsvUrl)
            ->assertSee(route('monthly-reports.index', [
                'year' => $year,
                'month' => 3,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => 'all',
            ]));

        // 3. Consolidated CSV Export includes Funding Source & Report Status columns and ALL-FUNDS filename
        $csvRes = $this->actingAs($evaluator)->get($consolidatedCsvUrl);
        $csvRes->assertOk();
        $this->assertStringContainsString('ALL-FUNDS', (string) $csvRes->headers->get('content-disposition'));
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('Funding Source', $csvContent);
        $this->assertStringContainsString('Report Status', $csvContent);
        $this->assertStringContainsString("[{$gaa->code}] {$gaa->name}", $csvContent);
        $this->assertStringContainsString("[{$rice->code}] {$rice->name}", $csvContent);
        $this->assertStringContainsString('GAA Cumulative Equipment Inspected', $csvContent);
        $this->assertStringContainsString('RICE Facilities Maintained', $csvContent);
        $this->assertStringContainsString('25.00', $csvContent);
        $this->assertStringContainsString('1.00', $csvContent);

        // 4. Single-Fund-Source CSV remains unchanged (no extra Funding Source column)
        $singleCsvRes = $this->actingAs($evaluator)->get(route('monthly-reports.export.csv', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $gaa->id,
        ]));
        $singleCsvRes->assertOk();
        $singleContent = $singleCsvRes->streamedContent();
        $this->assertStringNotContainsString('Report Status', $singleContent);
        $this->assertStringContainsString('GAA Cumulative Equipment Inspected', $singleContent);
        $this->assertStringNotContainsString('RICE Facilities Maintained', $singleContent);
    }

    public function test_pmo_and_executive_can_view_print_and_export_banner_and_bureau_consolidated_monthly_reports_while_encoders_stay_isolated(): void
    {
        $year = 2026;
        $ouAed = OperatingUnit::factory()->create(['name' => 'Agricultural Engineering Division', 'code' => 'AED']);
        $ouNsqcs = OperatingUnit::factory()->create(['name' => 'National Seed Quality Control Services', 'code' => 'NSQCS']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $ouAed->id]);
        $evaluator = $this->createUserWithRole('evaluator');
        $executive = $this->createUserWithRole('higher-up');

        $pap = PAP::factory()->create(['category' => 'III. OPERATIONS']);
        $indAedGaa = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $ouAed->id,
            'name' => 'AED GAA Irrigation Designs',
        ]);
        $indAedCorn = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $ouAed->id,
            'name' => 'AED CORN Postharvest Facilities',
        ]);
        $indNsqcsCorn = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $ouNsqcs->id,
            'name' => 'NSQCS CORN Seed Lots Tested',
        ]);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE) ?? FundSource::factory()->create(['code' => FundSource::DEFAULT_CODE, 'name' => 'Regular / GAA', 'is_active' => true]);
        $corn = FundSource::factory()->create(['code' => 'CORN', 'name' => 'National Corn Program', 'is_active' => true]);

        $marPeriod = ReportingPeriod::create([
            'year' => $year,
            'month' => 3,
            'name' => "March {$year}",
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $aedGaaPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $ouAed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indAedGaa->id,
            'year' => $year,
            'fund_source_id' => $gaa->id,
            'annual_target' => 30,
            'q1_target' => 15, 'm3_target' => 15,
        ]);
        $aedCornPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $ouAed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indAedCorn->id,
            'year' => $year,
            'fund_source_id' => $corn->id,
            'annual_target' => 40,
            'q1_target' => 20, 'm3_target' => 20,
        ]);
        $nsqcsCornPlan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $ouNsqcs->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $indNsqcsCorn->id,
            'year' => $year,
            'fund_source_id' => $corn->id,
            'target_mode' => Bed2Plan::MODE_MAINTAINED,
            'annual_target' => 1,
            'q1_target' => 1, 'q2_target' => 1, 'q3_target' => 1, 'q4_target' => 1,
            'm1_target' => 1, 'm2_target' => 1, 'm3_target' => 1,
            'm4_target' => 1, 'm5_target' => 1, 'm6_target' => 1,
            'm7_target' => 1, 'm8_target' => 1, 'm9_target' => 1,
            'm10_target' => 1, 'm11_target' => 1, 'm12_target' => 1,
        ]);

        $rAedGaa = MonthlyReport::create([
            'operating_unit_id' => $ouAed->id,
            'reporting_period_id' => $marPeriod->id,
            'fund_source_id' => $gaa->id,
            'year' => $year,
            'month' => 3,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
            'evaluated_by' => $evaluator->id,
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $rAedGaa->id,
            'bed2_plan_id' => $aedGaaPlan->id,
            'performance_indicator_id' => $indAedGaa->id,
            'target' => 15,
            'actual' => 15,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        $rAedCorn = MonthlyReport::create([
            'operating_unit_id' => $ouAed->id,
            'reporting_period_id' => $marPeriod->id,
            'fund_source_id' => $corn->id,
            'year' => $year,
            'month' => 3,
            'status' => 'evaluated',
            'submitted_by' => $encoder->id,
            'evaluated_by' => $evaluator->id,
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $rAedCorn->id,
            'bed2_plan_id' => $aedCornPlan->id,
            'performance_indicator_id' => $indAedCorn->id,
            'target' => 20,
            'actual' => 20,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        $rNsqcsCorn = MonthlyReport::create([
            'operating_unit_id' => $ouNsqcs->id,
            'reporting_period_id' => $marPeriod->id,
            'fund_source_id' => $corn->id,
            'year' => $year,
            'month' => 3,
            'status' => 'head_approved',
            'submitted_by' => $encoder->id,
        ]);
        MonthlyReportItem::create([
            'monthly_report_id' => $rNsqcsCorn->id,
            'bed2_plan_id' => $nsqcsCornPlan->id,
            'performance_indicator_id' => $indNsqcsCorn->id,
            'target' => 1,
            'actual' => 1,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);

        // 1. Per-Banner Consolidated (operating_unit_id=all + fund_source_id=CORN) for Evaluator & Executive
        $bannerUrl = route('monthly-reports.index', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => 'all',
            'fund_source_id' => $corn->id,
        ]);
        $bannerPrintUrl = route('monthly-reports.export.print', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => 'all',
            'fund_source_id' => $corn->id,
        ]);
        $bannerCsvUrl = route('monthly-reports.export.csv', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => 'all',
            'fund_source_id' => $corn->id,
        ]);

        $this->actingAs($evaluator)->get($bannerUrl)
            ->assertOk()
            ->assertSee('id="consolidated-bureau-banner"', false)
            ->assertSee('BANNER CONSOLIDATED')
            ->assertSee('1/2 OUs Validated')
            ->assertSee('AED CORN Postharvest Facilities')
            ->assertSee('NSQCS CORN Seed Lots Tested')
            ->assertDontSee('AED GAA Irrigation Designs')
            ->assertDontSee('Validate & Lock')
            ->assertDontSee('id="btn-monthly-save-draft"', false)
            ->assertSee($bannerPrintUrl)
            ->assertSee($bannerCsvUrl);

        $this->actingAs($executive)->get($bannerPrintUrl)
            ->assertOk()
            ->assertSee('All Covered Operating Units')
            ->assertSee('Operating Unit & Funding Source Sign-Off Summary')
            ->assertSee('AED CORN Postharvest Facilities')
            ->assertSee('NSQCS CORN Seed Lots Tested')
            ->assertDontSee('AED GAA Irrigation Designs')
            ->assertSee($bannerCsvUrl)
            ->assertSee($bannerUrl);

        $bannerCsvRes = $this->actingAs($evaluator)->get($bannerCsvUrl);
        $bannerCsvRes->assertOk();
        $this->assertStringContainsString('ALL-OUS-CORN', (string) $bannerCsvRes->headers->get('content-disposition'));
        $bannerCsvContent = $bannerCsvRes->streamedContent();
        $this->assertStringContainsString('Operating Unit', $bannerCsvContent);
        $this->assertStringContainsString('Funding Source', $bannerCsvContent);
        $this->assertStringContainsString('Report Status', $bannerCsvContent);
        $this->assertStringContainsString('AED CORN Postharvest Facilities', $bannerCsvContent);
        $this->assertStringContainsString('NSQCS CORN Seed Lots Tested', $bannerCsvContent);
        $this->assertStringNotContainsString('AED GAA Irrigation Designs', $bannerCsvContent);

        // 2. Bureau-Wide Consolidated (operating_unit_id=all + fund_source_id=all) for Executive
        $bureauUrl = route('monthly-reports.index', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => 'all',
            'fund_source_id' => 'all',
        ]);
        $bureauPrintUrl = route('monthly-reports.export.print', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => 'all',
            'fund_source_id' => 'all',
        ]);
        $bureauCsvUrl = route('monthly-reports.export.csv', [
            'year' => $year,
            'month' => 3,
            'operating_unit_id' => 'all',
            'fund_source_id' => 'all',
        ]);

        $this->actingAs($executive)->get($bureauUrl)
            ->assertOk()
            ->assertSee('id="consolidated-bureau-banner"', false)
            ->assertSee('BUREAU-WIDE CONSOLIDATED')
            ->assertSee('2/3 Validated')
            ->assertSee('AED GAA Irrigation Designs')
            ->assertSee('AED CORN Postharvest Facilities')
            ->assertSee('NSQCS CORN Seed Lots Tested')
            ->assertSee($bureauPrintUrl)
            ->assertSee($bureauCsvUrl);

        $this->actingAs($executive)->get($bureauPrintUrl)
            ->assertOk()
            ->assertSee('CONSOLIDATED (2/3 VALIDATED)')
            ->assertSee('Operating Unit & Funding Source Sign-Off Summary')
            ->assertSee('AED GAA Irrigation Designs')
            ->assertSee('NSQCS CORN Seed Lots Tested');

        $bureauCsvRes = $this->actingAs($executive)->get($bureauCsvUrl);
        $bureauCsvRes->assertOk();
        $this->assertStringContainsString('BUREAU-ALL-FUNDS', (string) $bureauCsvRes->headers->get('content-disposition'));
        $bureauCsvContent = $bureauCsvRes->streamedContent();
        $this->assertStringContainsString('AED GAA Irrigation Designs', $bureauCsvContent);
        $this->assertStringContainsString('AED CORN Postharvest Facilities', $bureauCsvContent);
        $this->assertStringContainsString('NSQCS CORN Seed Lots Tested', $bureauCsvContent);

        // 3. Non-privileged Encoder cannot view or export cross-OU consolidated data
        $this->actingAs($encoder)->get($bannerUrl)
            ->assertOk()
            ->assertDontSee('id="consolidated-bureau-banner"', false)
            ->assertDontSee('NSQCS CORN Seed Lots Tested')
            ->assertSee('AED CORN Postharvest Facilities');

        $encoderCsvRes = $this->actingAs($encoder)->get($bannerCsvUrl);
        $encoderCsvRes->assertOk();
        $encoderCsvContent = $encoderCsvRes->streamedContent();
        $this->assertStringContainsString('AED CORN Postharvest Facilities', $encoderCsvContent);
        $this->assertStringNotContainsString('NSQCS CORN Seed Lots Tested', $encoderCsvContent);
    }
}
