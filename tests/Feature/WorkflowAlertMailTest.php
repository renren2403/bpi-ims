<?php

namespace Tests\Feature;

use App\Mail\WorkflowAlertMail;
use App\Models\Bed2Plan;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WorkflowAlertMailTest extends TestCase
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
        /** @var User $user */
        $user = User::factory()->createOne(array_merge([
            'is_active' => true,
            'approval_status' => 'approved',
        ], $attributes));
        $user->assignRole($role);

        return $user;
    }

    public function test_bed2_endorse_approve_and_return_dispatch_scoped_workflow_emails(): void
    {
        Mail::fake();

        $unit = OperatingUnit::factory()->create(['name' => 'Agricultural Engineering Division', 'code' => 'AED']);
        $otherUnit = OperatingUnit::factory()->create(['name' => 'Other Unit', 'code' => 'OTH']);

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id, 'email' => 'enc@bpi.gov.ph']);
        $otherEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $otherUnit->id, 'email' => 'other@bpi.gov.ph']);
        $inactiveEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id, 'is_active' => false, 'email' => 'inactive@bpi.gov.ph']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id, 'email' => 'chief@bpi.gov.ph']);
        $evaluator = $this->createUserWithRole('evaluator', ['email' => 'pmo@bpi.gov.ph']);

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'status' => 'submitted_to_head',
            'submitted_by' => $encoder->id,
        ]);

        // 1. Chief endorses to PMO -> emails PMO evaluators
        $this->actingAs($head)
            ->post(route('bed2-plans.batch-head-approve'), ['year' => 2026])
            ->assertSessionHas('status');

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($evaluator, $otherEncoder): bool {
            return $mail->eventKey === 'bed2.endorsed'
                && $mail->hasTo($evaluator->email)
                && ! $mail->hasTo($otherEncoder->email);
        });

        // 2. PMO approves baseline -> emails OU encoder + chief (not inactive or other OU)
        $this->actingAs($evaluator)
            ->post(route('bed2-plans.batch-pmo-approve'), ['year' => 2026, 'operating_unit_id' => $unit->id])
            ->assertSessionHas('status');

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($encoder, $head, $inactiveEncoder, $otherEncoder): bool {
            if ($mail->eventKey !== 'bed2.approved') {
                return false;
            }
            $mail->assertHasSubject('[BPI-IPMS Approved] FY 2026 BED-2 Baseline Locked (AED)');
            $mail->assertSeeInHtml('Agricultural Engineering Division (AED)');
            $mail->assertDontSeeInHtml('<code>', false);

            return $mail->hasTo($encoder->email)
                && $mail->hasTo($head->email)
                && ! $mail->hasTo($inactiveEncoder->email)
                && ! $mail->hasTo($otherEncoder->email);
        });

        // 3. PMO returns submitted plan -> emails OU encoder + chief with remarks
        $plan->update(['status' => 'head_approved']);
        $this->actingAs($evaluator)
            ->post(route('bed2-plans.batch-return'), [
                'year' => 2026,
                'operating_unit_id' => $unit->id,
                'remarks' => 'Please balance Q2 monthly breakdown.',
            ])
            ->assertSessionHas('status');

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($encoder, $head): bool {
            if ($mail->eventKey !== 'bed2.returned') {
                return false;
            }
            $mail->assertSeeInHtml('Please balance Q2 monthly breakdown.');

            return $mail->hasTo($encoder->email) && $mail->hasTo($head->email);
        });
    }

    public function test_monthly_report_lifecycle_dispatches_emails_on_submit_endorse_evaluate_and_return(): void
    {
        Mail::fake();

        $unit = OperatingUnit::factory()->create(['name' => 'Seed Quality Division', 'code' => 'SQD']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id, 'email' => 'sqd-enc@bpi.gov.ph']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id, 'email' => 'sqd-head@bpi.gov.ph']);
        $evaluator = $this->createUserWithRole('evaluator', ['email' => 'pmo-eval@bpi.gov.ph']);

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 4,
            'name' => 'April 2026',
            'window_start' => now()->subDays(2),
            'window_end' => now()->addDays(2),
            'is_active' => true,
            'status' => 'open',
        ]);

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
            'annual_target' => 20,
            'q2_target' => 20,
            'm4_target' => 20,
            'q1_target' => 0, 'q3_target' => 0, 'q4_target' => 0,
            'm1_target' => 0, 'm2_target' => 0, 'm3_target' => 0,
            'm5_target' => 0, 'm6_target' => 0, 'm7_target' => 0,
            'm8_target' => 0, 'm9_target' => 0, 'm10_target' => 0,
            'm11_target' => 0, 'm12_target' => 0,
        ]);

        // 1. Submit by encoder -> emails Division Chief
        $this->actingAs($encoder)->post(route('monthly-reports.save'), [
            'year' => 2026,
            'month' => 4,
            'action' => 'submit',
            'items' => [
                ['bed2_plan_id' => $plan->id, 'actual' => 20],
            ],
        ])->assertSessionHas('status');

        $report = MonthlyReport::where('operating_unit_id', $unit->id)->firstOrFail();

        Mail::assertQueued(WorkflowAlertMail::class, fn (WorkflowAlertMail $mail): bool => $mail->eventKey === 'monthly.submitted' && $mail->hasTo($head->email));

        // 2. Endorse by chief -> emails PMO
        $this->actingAs($head)
            ->post(route('monthly-reports.head-approve'), ['monthly_report_id' => $report->id])
            ->assertSessionHas('status');

        Mail::assertQueued(WorkflowAlertMail::class, fn (WorkflowAlertMail $mail): bool => $mail->eventKey === 'monthly.head_approved' && $mail->hasTo($evaluator->email));

        // 3. Return by PMO -> emails encoder & chief with remarks
        $this->actingAs($evaluator)
            ->post(route('monthly-reports.return'), [
                'monthly_report_id' => $report->id,
                'remarks' => 'Attach signed lab logbook MOV.',
            ])
            ->assertSessionHas('status');

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($encoder, $head): bool {
            if ($mail->eventKey !== 'monthly.returned') {
                return false;
            }
            $mail->assertSeeInHtml('Attach signed lab logbook MOV.');

            return $mail->hasTo($encoder->email) && $mail->hasTo($head->email);
        });

        // 4. Re-endorse and certify by PMO -> emails encoder & chief
        $report->update(['status' => 'head_approved']);
        $this->actingAs($evaluator)
            ->post(route('monthly-reports.evaluate'), ['monthly_report_id' => $report->id])
            ->assertSessionHas('status');

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($encoder, $head): bool {
            if ($mail->eventKey !== 'monthly.evaluated') {
                return false;
            }
            $mail->assertHasSubject('[BPI-IPMS Validated] April 2026 Monthly Report Certified by PMO (SQD)');

            return $mail->hasTo($encoder->email) && $mail->hasTo($head->email);
        });
    }

    public function test_unlock_request_lifecycle_dispatches_emails_on_request_approve_and_reject(): void
    {
        Mail::fake();

        $unit = OperatingUnit::factory()->create(['name' => 'Crop Research Division', 'code' => 'CRD']);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id, 'email' => 'crd-enc@bpi.gov.ph']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id, 'email' => 'crd-head@bpi.gov.ph']);
        $evaluator = $this->createUserWithRole('evaluator', ['email' => 'crd-eval@bpi.gov.ph']);

        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
        ]);

        // 1. Submit unlock request -> emails PMO
        $this->actingAs($encoder)->post(route('unlock-requests.store'), [
            'year' => 2026,
            'month' => 2,
            'reason' => 'Late field validation docs arrived after cutoff.',
        ])->assertRedirect(route('unlock-requests.index'));

        $req = UnlockRequest::firstOrFail();

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($evaluator): bool {
            if ($mail->eventKey !== 'unlock.requested') {
                return false;
            }
            $mail->assertSeeInHtml('Late field validation docs arrived after cutoff.');

            return $mail->hasTo($evaluator->email);
        });

        // 2. Approve unlock request -> emails encoder & chief
        $this->actingAs($evaluator)->post(route('unlock-requests.approve', $req), [
            'duration_hours' => 48,
            'review_remarks' => 'Granted 48 hours to attach MOV.',
        ])->assertRedirect();

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($encoder, $head): bool {
            if ($mail->eventKey !== 'unlock.approved') {
                return false;
            }
            $mail->assertSeeInHtml('Granted 48 hours to attach MOV.');

            return $mail->hasTo($encoder->email) && $mail->hasTo($head->email);
        });

        // 3. Reject a second unlock request -> emails encoder & chief with decline reason
        $req2 = UnlockRequest::create([
            'monthly_report_id' => $req->monthly_report_id,
            'operating_unit_id' => $unit->id,
            'requested_by' => $encoder->id,
            'reason' => 'Duplicate test request',
            'status' => 'pending',
        ]);

        $this->actingAs($evaluator)->post(route('unlock-requests.reject', $req2), [
            'review_remarks' => 'Insufficient justification provided.',
        ])->assertRedirect();

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($encoder, $head): bool {
            if ($mail->eventKey !== 'unlock.rejected') {
                return false;
            }
            $mail->assertSeeInHtml('Insufficient justification provided.');

            return $mail->hasTo($encoder->email) && $mail->hasTo($head->email);
        });
    }

    public function test_opening_or_reminding_reporting_period_broadcasts_emails_to_all_ou_heads_and_encoders(): void
    {
        Mail::fake();

        $admin = $this->createUserWithRole('admin', ['email' => 'pmo-admin@bpi.gov.ph']);
        $unitA = OperatingUnit::factory()->create(['code' => 'AED']);
        $unitB = OperatingUnit::factory()->create(['code' => 'CPMD']);

        $encA = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitA->id, 'email' => 'aed-enc@bpi.gov.ph']);
        $headA = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unitA->id, 'email' => 'aed-head@bpi.gov.ph']);
        $encB = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitB->id, 'email' => 'cpmd-enc@bpi.gov.ph']);
        $inactiveEnc = $this->createUserWithRole('encoder', ['operating_unit_id' => $unitB->id, 'is_active' => false, 'email' => 'old@bpi.gov.ph']);

        // 1. Creating an open period broadcasts opening email to all active heads & encoders
        $this->actingAs($admin)->post(route('admin.reporting-periods.store'), [
            'year' => 2026,
            'month' => 5,
            'name' => 'May 2026 Cycle',
            'window_start' => now()->format('Y-m-d H:i:s'),
            'window_end' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'status' => 'open',
            'is_active' => 1,
            'notify_divisions' => 1,
            'remarks' => 'Submit on or before the 26th.',
        ])->assertRedirect(route('admin.reporting-periods.index'));

        $period = ReportingPeriod::where('year', 2026)->where('month', 5)->firstOrFail();

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($encA, $headA, $encB, $inactiveEnc): bool {
            if ($mail->eventKey !== 'reporting_period.opened') {
                return false;
            }
            $mail->assertSeeInHtml('Submit on or before the 26th.');
            $mail->assertDontSeeInHtml('<code>', false);

            return $mail->hasTo($encA->email)
                && $mail->hasTo($headA->email)
                && $mail->hasTo($encB->email)
                && ! $mail->hasTo($inactiveEnc->email);
        });

        // 2. Manual Remind button sends a reminder email for open period
        $this->actingAs($admin)
            ->post(route('admin.reporting-periods.notify', $period))
            ->assertSessionHas('status');

        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($encA, $headA, $encB): bool {
            if ($mail->eventKey !== 'reporting_period.reminder') {
                return false;
            }
            $mail->assertHasSubject('[BPI-IPMS Reminder] May 2026 Cycle — Monthly Accomplishment Submission Due (May 2026)');

            return $mail->hasTo($encA->email)
                && $mail->hasTo($headA->email)
                && $mail->hasTo($encB->email);
        });

        // 3. Re-activating a closed period via toggleActive also broadcasts opening notice
        $period->update(['is_active' => false, 'status' => 'closed']);
        $this->actingAs($admin)
            ->patch(route('admin.reporting-periods.toggle-active', $period))
            ->assertRedirect(route('admin.reporting-periods.index'));

        Mail::assertQueued(WorkflowAlertMail::class, 3);
    }
}
