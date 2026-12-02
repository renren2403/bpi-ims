<?php

namespace Tests\Feature;

use App\Models\Bed2Plan;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MonthlyReportTest extends TestCase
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

    public function test_strictly_enforces_open_reporting_period_and_unlock_override(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 120,
            'q1_target' => 30, 'q2_target' => 30, 'q3_target' => 30, 'q4_target' => 30,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 10,
            'm4_target' => 10, 'm5_target' => 10, 'm6_target' => 10,
            'm7_target' => 10, 'm8_target' => 10, 'm9_target' => 10,
            'm10_target' => 10, 'm11_target' => 10, 'm12_target' => 10,
        ]);

        // Closed reporting period locks encoding
        $closedPeriod = ReportingPeriod::create([
            'year' => 2026,
            'month' => 1,
            'name' => 'January 2026',
            'window_start' => now()->subDays(5),
            'window_end' => now()->subDays(1),
            'is_active' => false,
            'status' => 'closed',
        ]);

        $this->actingAs($encoder)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 1]))
            ->assertOk()
            ->assertSee('Reporting Period Locked');

        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 1,
                'action' => 'submit',
                'items' => [
                    ['bed2_plan_id' => $plan->id, 'actual' => 10],
                ],
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('monthly_reports', 0);

        // Approved active UnlockRequest allows encoding even when period is closed
        $report = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $closedPeriod->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'draft',
        ]);

        UnlockRequest::create([
            'monthly_report_id' => $report->id,
            'operating_unit_id' => $unit->id,
            'requested_by' => $encoder->id,
            'reason' => 'Late validation fix',
            'status' => 'approved',
            'expires_at' => now()->addDays(2),
        ]);

        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 1,
                'action' => 'submit',
                'items' => [
                    ['bed2_plan_id' => $plan->id, 'actual' => 10],
                ],
            ])
            ->assertSessionHas('status');

        $this->assertEquals('submitted', $report->fresh()->status);
    }

    public function test_below_100_percent_requires_all_three_root_cause_cells_unless_zero_target_or_annual_target_met(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 1,
            'name' => 'January 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 2,
            'name' => 'February 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => false,
            'status' => 'open',
        ]);

        // Plan A: M1 target = 10, M2 target = 10, annual target = 20
        $planRegular = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 20,
            'q1_target' => 20, 'q2_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 10, 'm2_target' => 10, 'm3_target' => 0,
            'm4_target' => 0, 'm5_target' => 0, 'm6_target' => 0,
            'm7_target' => 0, 'm8_target' => 0, 'm9_target' => 0,
            'm10_target' => 0, 'm11_target' => 0, 'm12_target' => 0,
        ]);

        // Plan B: M1 target = 0 (zero-target month), annual target = 10 in M2
        $planZeroMonth = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 10,
            'q1_target' => 10, 'q2_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 0, 'm2_target' => 10, 'm3_target' => 0,
            'm4_target' => 0, 'm5_target' => 0, 'm6_target' => 0,
            'm7_target' => 0, 'm8_target' => 0, 'm9_target' => 0,
            'm10_target' => 0, 'm11_target' => 0, 'm12_target' => 0,
        ]);

        // M1 submit with planRegular < 100% (actual=8 vs target=10) and only 2 of 3 RCA cells fails!
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 1,
                'action' => 'submit',
                'items' => [
                    [
                        'bed2_plan_id' => $planRegular->id,
                        'actual' => 8,
                        'root_cause' => 'Weather delay',
                        'immediate_correction' => 'Rescheduled teams',
                        'preventative_action' => '',
                    ],
                    [
                        'bed2_plan_id' => $planZeroMonth->id,
                        'actual' => 0,
                    ],
                ],
            ])
            ->assertSessionHas('error');

        // Draft save succeeds with incomplete RCA
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 1,
                'action' => 'draft',
                'items' => [
                    [
                        'bed2_plan_id' => $planRegular->id,
                        'actual' => 8,
                        'root_cause' => 'Weather delay',
                        'immediate_correction' => 'Rescheduled teams',
                        'preventative_action' => '',
                    ],
                    [
                        'bed2_plan_id' => $planZeroMonth->id,
                        'actual' => 0,
                    ],
                ],
            ])
            ->assertSessionHas('status');

        // Suppose in January planRegular actually achieved 20 (already meeting annual_target = 20!)
        // and planZeroMonth achieved 0 (since M1 target is 0 -> zero-target exemption)
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 1,
                'action' => 'submit',
                'items' => [
                    [
                        'bed2_plan_id' => $planRegular->id,
                        'actual' => 20,
                    ],
                    [
                        'bed2_plan_id' => $planZeroMonth->id,
                        'actual' => 0,
                    ],
                ],
            ])
            ->assertSessionHas('status');

        $janItemZero = MonthlyReportItem::where('bed2_plan_id', $planZeroMonth->id)->firstOrFail();
        $this->assertEquals('on_track', $janItemZero->status);

        // Now in February (month 2): planRegular has M2 target = 10, encoder inputs actual = 2 (< 100% for M2),
        // BUT annual_actual = 20 + 2 = 22 >= 20 (annual_target already met!), so blank RCA cells are ALLOWED!
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 2,
                'action' => 'submit',
                'items' => [
                    [
                        'bed2_plan_id' => $planRegular->id,
                        'actual' => 2,
                        'root_cause' => '',
                        'immediate_correction' => '',
                        'preventative_action' => '',
                    ],
                    [
                        'bed2_plan_id' => $planZeroMonth->id,
                        'actual' => 10,
                    ],
                ],
            ])
            ->assertSessionHas('status');

        $febReport = MonthlyReport::where('operating_unit_id', $unit->id)
            ->where('year', 2026)
            ->where('month', 2)
            ->firstOrFail();
        $this->assertEquals('submitted', $febReport->status);

        $febItemRegular = MonthlyReportItem::where('monthly_report_id', $febReport->id)
            ->where('bed2_plan_id', $planRegular->id)
            ->firstOrFail();
        $this->assertEquals('on_track', $febItemRegular->status);
    }

    public function test_full_monthly_report_workflow_from_encoder_to_head_to_pmo_evaluation(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $evaluator = $this->createUserWithRole('evaluator');

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 3,
            'name' => 'March 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 100,
            'q1_target' => 100, 'q2_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 0, 'm2_target' => 0, 'm3_target' => 100,
            'm4_target' => 0, 'm5_target' => 0, 'm6_target' => 0,
            'm7_target' => 0, 'm8_target' => 0, 'm9_target' => 0,
            'm10_target' => 0, 'm11_target' => 0, 'm12_target' => 0,
        ]);

        // 1. Encoder submits below 100% with complete RCA
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 3,
                'action' => 'submit',
                'items' => [
                    [
                        'bed2_plan_id' => $plan->id,
                        'actual' => 75,
                        'root_cause' => 'Delayed equipment delivery',
                        'immediate_correction' => 'Coordinated express courier',
                        'preventative_action' => 'Procure consumables 30 days ahead',
                    ],
                ],
            ])
            ->assertSessionHas('status');

        $report = MonthlyReport::where('operating_unit_id', $unit->id)->where('month', 3)->firstOrFail();
        $this->assertEquals('submitted', $report->status);

        // 2. OU Head returns report for revision
        $this->actingAs($head)
            ->post(route('monthly-reports.return'), [
                'monthly_report_id' => $report->id,
                'remarks' => 'Please verify delivery receipts.',
            ])
            ->assertSessionHas('status');
        $this->assertEquals('returned', $report->fresh()->status);

        // 3. Encoder updates to 100 and re-submits
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 3,
                'action' => 'submit',
                'items' => [
                    [
                        'bed2_plan_id' => $plan->id,
                        'actual' => 100,
                    ],
                ],
            ])
            ->assertSessionHas('status');
        $this->assertEquals('submitted', $report->fresh()->status);

        // 4. OU Head endorses to PMO
        $this->actingAs($head)
            ->post(route('monthly-reports.head-approve'), [
                'monthly_report_id' => $report->id,
            ])
            ->assertSessionHas('status');
        $this->assertEquals('head_approved', $report->fresh()->status);

        // 5. PMO Evaluator validates and locks
        $this->actingAs($evaluator)
            ->post(route('monthly-reports.evaluate'), [
                'monthly_report_id' => $report->id,
            ])
            ->assertSessionHas('status');
        $this->assertEquals('evaluated', $report->fresh()->status);
    }

    public function test_encoder_can_attach_download_and_remove_mov_files_and_export_print_and_csv(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 7,
            'name' => 'July 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 50,
            'q3_target' => 50, 'm7_target' => 50,
            'q1_target' => 0, 'q2_target' => 0, 'q4_target' => 0,
            'm1_target' => 0, 'm2_target' => 0, 'm3_target' => 0,
            'm4_target' => 0, 'm5_target' => 0, 'm6_target' => 0,
            'm8_target' => 0, 'm9_target' => 0, 'm10_target' => 0,
            'm11_target' => 0, 'm12_target' => 0,
        ]);

        $upload = $this->actingAs($encoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $plan->id,
            'year' => 2026,
            'month' => 7,
            'file' => UploadedFile::fake()->create('accomplishment-proof.pdf', 120, 'application/pdf'),
        ]);

        $upload->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('means_of_verification', ['file_name' => 'accomplishment-proof.pdf']);

        $movId = \App\Models\MeansOfVerification::firstOrFail()->id;

        $this->actingAs($encoder)
            ->get(route('monthly-reports.mov.download', $movId))
            ->assertOk();

        $this->actingAs($encoder)
            ->get(route('monthly-reports.export.print', ['year' => 2026, 'month' => 7]))
            ->assertOk()
            ->assertSee('Monthly Physical Accomplishment');

        $csvRes = $this->actingAs($encoder)
            ->get(route('monthly-reports.export.csv', ['year' => 2026, 'month' => 7]));
        $csvRes->assertOk();
        $this->assertStringContainsString('Root Cause', $csvRes->streamedContent());

        $this->actingAs($encoder)
            ->deleteJson(route('monthly-reports.mov.destroy', $movId))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('means_of_verification', 0);
    }

    public function test_maintained_indicator_requires_rca_each_short_month_without_cumulative_annual_exemption(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        $jan = ReportingPeriod::create([
            'year' => 2026,
            'month' => 1,
            'name' => 'January 2026',
            'window_start' => now()->subDays(5),
            'window_end' => now()->addDays(5),
            'is_active' => false,
            'status' => 'open',
        ]);

        $feb = ReportingPeriod::create([
            'year' => 2026,
            'month' => 2,
            'name' => 'February 2026',
            'window_start' => now()->subDays(5),
            'window_end' => now()->addDays(5),
            'is_active' => true,
            'status' => 'open',
        ]);

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 1,
            'target_mode' => 'maintained',
            'q1_target' => 1, 'q2_target' => 1, 'q3_target' => 1, 'q4_target' => 1,
            'm1_target' => 1, 'm2_target' => 1, 'm3_target' => 1,
            'm4_target' => 1, 'm5_target' => 1, 'm6_target' => 1,
            'm7_target' => 1, 'm8_target' => 1, 'm9_target' => 1,
            'm10_target' => 1, 'm11_target' => 1, 'm12_target' => 1,
        ]);

        // Meet January target (1 / 1)
        $this->actingAs($encoder)->post(route('monthly-reports.save'), [
            'year' => 2026,
            'month' => 1,
            'action' => 'submit',
            'items' => [
                ['bed2_plan_id' => $plan->id, 'actual' => 1],
            ],
        ])->assertSessionHas('status');

        // February is short (0 / 1) -> must STILL require RCA even though January reported 1
        $this->actingAs($encoder)->post(route('monthly-reports.save'), [
            'year' => 2026,
            'month' => 2,
            'action' => 'submit',
            'items' => [
                ['bed2_plan_id' => $plan->id, 'actual' => 0],
            ],
        ])->assertSessionHas('error');
    }
}
