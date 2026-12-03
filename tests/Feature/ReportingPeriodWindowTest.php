<?php

namespace Tests\Feature;

use App\Mail\WorkflowAlertMail;
use App\Models\Bed2Plan;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReportingPeriodWindowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(PermissionSeeder::class);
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

    public function test_expired_open_period_auto_closes_and_locks_encoding_and_allows_unlock_request(): void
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

        // Period marked 'open' in DB, but window_end is already in the past
        $expiredPeriod = ReportingPeriod::create([
            'year' => 2026,
            'month' => 2,
            'name' => 'February 2026 Cycle',
            'window_start' => now()->subDays(5),
            'window_end' => now()->subMinute(),
            'status' => 'open',
            'is_active' => true,
        ]);

        // Attempting to save monthly accomplishments auto-closes the period and blocks encoding
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 2,
                'action' => 'submit',
                'items' => [['bed2_plan_id' => $plan->id, 'actual' => 10]],
            ])
            ->assertSessionHas('error');

        $expiredPeriod->refresh();
        $this->assertSame('closed', $expiredPeriod->status);
        $this->assertFalse($expiredPeriod->is_active);
        $this->assertFalse($expiredPeriod->isCurrentlyOpen());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reporting_period.auto_closed',
            'auditable_id' => $expiredPeriod->id,
        ]);

        // Uploading MOV must also fail with 422
        $this->actingAs($encoder)
            ->postJson(route('monthly-reports.mov.store'), [
                'bed2_plan_id' => $plan->id,
                'year' => 2026,
                'month' => 2,
                'file' => UploadedFile::fake()->create('late.pdf', 10),
            ])
            ->assertStatus(422);

        // Encoder CAN now submit an Unlock Request because the expired period closed cleanly
        $this->actingAs($encoder)
            ->post(route('unlock-requests.store'), [
                'year' => 2026,
                'month' => 2,
                'reason' => 'Window expired before final submission.',
            ])
            ->assertRedirect(route('unlock-requests.index'));

        $this->assertDatabaseHas('unlock_requests', [
            'operating_unit_id' => $unit->id,
            'status' => 'pending',
        ]);
    }

    public function test_future_window_start_cannot_encode_and_due_upcoming_period_auto_opens_via_command(): void
    {
        $unit = OperatingUnit::factory()->create();
        $encoder = $this->createUserWithRole('encoder', [
            'operating_unit_id' => $unit->id,
            'email' => 'encoder.sync@bpi.gov.ph',
        ]);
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

        // Future period even if seeded with status='open' gets reverted to 'upcoming' and blocked
        $futurePeriod = ReportingPeriod::create([
            'year' => 2026,
            'month' => 8,
            'name' => 'August 2026 Cycle',
            'window_start' => now()->addHours(2),
            'window_end' => now()->addDays(4),
            'status' => 'open',
            'is_active' => true,
        ]);

        $this->actingAs($encoder)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 8]))
            ->assertOk()
            ->assertSee('Reporting Period Locked');

        $this->assertSame('upcoming', $futurePeriod->fresh()->status);

        // Upcoming period whose window_start has now arrived auto-opens via scheduler command & notifies divisions
        $duePeriod = ReportingPeriod::create([
            'year' => 2026,
            'month' => 9,
            'name' => 'September 2026 Cycle',
            'window_start' => now()->subMinute(),
            'window_end' => now()->addDays(5),
            'status' => 'upcoming',
            'is_active' => false,
        ]);

        $this->artisan('reporting-periods:sync')->assertExitCode(0);

        $duePeriod->refresh();
        $this->assertSame('open', $duePeriod->status);
        $this->assertTrue($duePeriod->is_active);
        $this->assertTrue($duePeriod->isCurrentlyOpen());

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($encoder): bool {
            return $mail->eventKey === 'reporting_period.opened' && $mail->hasTo($encoder->email);
        });

        // Encoder can now submit accomplishments against the auto-opened period
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 9,
                'action' => 'submit',
                'items' => [['bed2_plan_id' => $plan->id, 'actual' => 10]],
            ])
            ->assertSessionHas('status');
    }

    public function test_pmo_cannot_create_or_activate_open_period_outside_window_start_and_end(): void
    {
        $admin = $this->createUserWithRole('admin');

        // Past window_end with status=open rejected
        $this->actingAs($admin)->post(route('admin.reporting-periods.store'), [
            'year' => 2026,
            'month' => 10,
            'name' => 'October 2026 Cycle',
            'window_start' => now()->subDays(5)->format('Y-m-d H:i:s'),
            'window_end' => now()->subHour()->format('Y-m-d H:i:s'),
            'status' => 'open',
            'is_active' => 1,
        ])->assertSessionHasErrors('window_end');

        // Future window_start with status=open rejected
        $this->actingAs($admin)->post(route('admin.reporting-periods.store'), [
            'year' => 2026,
            'month' => 11,
            'name' => 'November 2026 Cycle',
            'window_start' => now()->addDay()->format('Y-m-d H:i:s'),
            'window_end' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'status' => 'open',
            'is_active' => 1,
        ])->assertSessionHasErrors('window_start');

        // toggleActive on expired period rejected
        $expired = ReportingPeriod::create([
            'year' => 2026,
            'month' => 1,
            'name' => 'January 2026 Cycle',
            'window_start' => now()->subDays(10),
            'window_end' => now()->subDays(2),
            'status' => 'closed',
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.reporting-periods.toggle-active', $expired))
            ->assertRedirect(route('admin.reporting-periods.index'))
            ->assertSessionHasErrors('error');
    }
}
