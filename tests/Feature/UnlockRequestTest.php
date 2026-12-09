<?php

namespace Tests\Feature;

use App\Models\Bed2Plan;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnlockRequestTest extends TestCase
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

    public function test_encoder_can_request_unlock_for_closed_period_and_pmo_approval_reopens_monthly_report(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $evaluator = $this->createUserWithRole('evaluator');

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

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 4,
            'name' => 'April 2026',
            'window_start' => now()->subDays(10),
            'window_end' => now()->subDays(5),
            'is_active' => false,
            'status' => 'closed',
        ]);

        // Encoder submits unlock request
        $this->actingAs($encoder)
            ->post(route('unlock-requests.store'), [
                'year' => 2026,
                'month' => 4,
                'reason' => 'Late field verification sheets received.',
            ])
            ->assertRedirect(route('unlock-requests.index'))
            ->assertSessionHas('status');

        $unlock = UnlockRequest::firstOrFail();
        $this->assertEquals('pending', $unlock->status);
        $this->assertEquals($unit->id, $unlock->operating_unit_id);

        // Duplicate pending request is blocked
        $this->actingAs($encoder)
            ->post(route('unlock-requests.store'), [
                'year' => 2026,
                'month' => 4,
                'reason' => 'Duplicate submission.',
            ])
            ->assertSessionHas('error');

        // Encoder cannot self-approve
        $this->actingAs($encoder)
            ->post(route('unlock-requests.approve', $unlock), [
                'duration_hours' => 48,
            ])
            ->assertForbidden();

        // Simulate report previously evaluated/locked before unlock approval
        $unlock->monthlyReport->update(['status' => 'evaluated']);

        // Evaluator approves unlock -> expires_at set and evaluated report reopened to returned
        $this->actingAs($evaluator)
            ->post(route('unlock-requests.approve', $unlock), [
                'duration_hours' => 48,
                'review_remarks' => 'Approved 48h window for correction.',
            ])
            ->assertSessionHas('status');

        $unlock->refresh();
        $this->assertEquals('approved', $unlock->status);
        $this->assertNotNull($unlock->expires_at);
        $this->assertEquals('returned', $unlock->monthlyReport->fresh()->status);

        // Encoder can now submit the reopened April report cleanly
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 4,
                'action' => 'submit',
                'items' => [
                    ['bed2_plan_id' => $plan->id, 'actual' => 10],
                ],
            ])
            ->assertSessionHas('status');

        $this->assertEquals('submitted', $unlock->monthlyReport->fresh()->status);
    }

    public function test_pmo_can_decline_unlock_request_with_remarks_and_report_stays_locked(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $admin = $this->createUserWithRole('admin');

        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 10,
            'q1_target' => 10, 'q2_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 10, 'm2_target' => 0, 'm3_target' => 0,
            'm4_target' => 0, 'm5_target' => 0, 'm6_target' => 0,
            'm7_target' => 0, 'm8_target' => 0, 'm9_target' => 0,
            'm10_target' => 0, 'm11_target' => 0, 'm12_target' => 0,
        ]);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 5,
            'name' => 'May 2026',
            'window_start' => now()->subDays(10),
            'window_end' => now()->subDays(5),
            'is_active' => false,
            'status' => 'closed',
        ]);

        $this->actingAs($encoder)
            ->post(route('unlock-requests.store'), [
                'year' => 2026,
                'month' => 5,
                'reason' => 'Need to adjust figures.',
            ])
            ->assertSessionHas('status');

        $unlock = UnlockRequest::firstOrFail();

        $this->actingAs($admin)
            ->post(route('unlock-requests.reject', $unlock), [
                'review_remarks' => 'Cycle already finalized for COA audit.',
            ])
            ->assertSessionHas('status');

        $unlock->refresh();
        $this->assertEquals('rejected', $unlock->status);
        $this->assertStringContainsString('COA audit', $unlock->review_remarks);

        // Monthly report remains locked to encoder
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 5,
                'action' => 'submit',
                'items' => [
                    ['bed2_plan_id' => Bed2Plan::firstOrFail()->id, 'actual' => 10],
                ],
            ])
            ->assertSessionHas('error');
    }

    public function test_unlock_request_requires_approved_bed2_and_blocks_if_period_is_already_open(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        // Without approved BED-2
        $this->actingAs($encoder)
            ->post(route('unlock-requests.store'), [
                'year' => 2026,
                'month' => 6,
                'reason' => 'No baseline yet.',
            ])
            ->assertSessionHas('error');

        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
        ]);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 6,
            'name' => 'June 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(4),
            'is_active' => true,
            'status' => 'open',
        ]);

        // Already open period -> no unlock needed
        $this->actingAs($encoder)
            ->post(route('unlock-requests.store'), [
                'year' => 2026,
                'month' => 6,
                'reason' => 'Trying when already open.',
            ])
            ->assertSessionHas('error');
    }

    public function test_active_unlock_displays_countdown_banner_and_pmo_can_revoke_early(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $evaluator = $this->createUserWithRole('evaluator', ['name' => 'Paula PMO']);
        $executive = $this->createUserWithRole('higher-up');

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 10,
            'q1_target' => 10, 'q2_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 10, 'm2_target' => 0, 'm3_target' => 0,
            'm4_target' => 0, 'm5_target' => 0, 'm6_target' => 0,
            'm7_target' => 0, 'm8_target' => 0, 'm9_target' => 0,
            'm10_target' => 0, 'm11_target' => 0, 'm12_target' => 0,
        ]);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 1,
            'name' => 'January 2026',
            'window_start' => now()->subDays(20),
            'window_end' => now()->subDays(10),
            'is_active' => false,
            'status' => 'closed',
        ]);

        $this->actingAs($encoder)
            ->post(route('unlock-requests.store'), [
                'year' => 2026,
                'month' => 1,
                'reason' => 'Re-encode verified tally.',
            ])
            ->assertSessionHas('status');

        $unlock = UnlockRequest::firstOrFail();

        $this->actingAs($evaluator)
            ->post(route('unlock-requests.approve', $unlock), [
                'duration_hours' => 24,
                'review_remarks' => '24h urgent correction window.',
            ])
            ->assertSessionHas('status');

        $unlock->refresh();

        // Monthly report displays active unlock countdown banner and expiry metadata
        $this->actingAs($encoder)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 1]))
            ->assertOk()
            ->assertSee('id="active-unlock-banner"', false)
            ->assertSee('Active PMO Unlock Override')
            ->assertSee('activeUnlockCountdown')
            ->assertSee($unlock->expires_at->format('M d, Y g:i A'))
            ->assertSee('Paula PMO');

        // Unlock requests ledger displays Revoke Early button for PMO
        $this->actingAs($evaluator)
            ->get(route('unlock-requests.index'))
            ->assertOk()
            ->assertSee('Revoke Early');

        // Non-PMO roles are blocked from revoking unlock access
        $this->actingAs($encoder)->post(route('unlock-requests.revoke', $unlock))->assertForbidden();
        $this->actingAs($head)->post(route('unlock-requests.revoke', $unlock))->assertForbidden();
        $this->actingAs($executive)->post(route('unlock-requests.revoke', $unlock))->assertForbidden();

        // PMO revokes unlock early -> period immediately re-locks
        $this->actingAs($evaluator)
            ->post(route('unlock-requests.revoke', $unlock), [
                'review_remarks' => 'Corrections completed early.',
            ])
            ->assertSessionHas('status');

        $unlock->refresh();
        $this->assertTrue($unlock->expires_at->isPast());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'unlock_request.revoked',
            'auditable_type' => UnlockRequest::class,
            'auditable_id' => $unlock->id,
        ]);

        $this->actingAs($encoder)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 1]))
            ->assertOk()
            ->assertDontSee('id="active-unlock-banner"', false)
            ->assertSee('Reporting Period Locked');

        $this->actingAs($evaluator)
            ->get(route('unlock-requests.index'))
            ->assertOk()
            ->assertSee('Approved (Expired)');

        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 1,
                'action' => 'draft',
                'items' => [
                    ['bed2_plan_id' => $plan->id, 'actual' => 10],
                ],
            ])
            ->assertSessionHas('error');
    }
}
