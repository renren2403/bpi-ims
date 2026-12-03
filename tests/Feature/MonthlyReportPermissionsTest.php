<?php

namespace Tests\Feature;

use App\Models\Bed2Plan;
use App\Models\MeansOfVerification;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MonthlyReportPermissionsTest extends TestCase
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
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    /**
     * @param  list<string>  $permissions
     */
    private function createCustomRoleUser(string $roleName, array $permissions, array $attributes = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $role->syncPermissions($permissions);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        /** @var User $user */
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    public function test_borrowed_bed2_permissions_do_not_grant_monthly_report_endorse_evaluate_or_return(): void
    {
        $unit = OperatingUnit::factory()->create();
        $period = ReportingPeriod::create([
            'year' => 2026,
            'month' => 3,
            'name' => 'March 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'status' => 'open',
            'is_active' => true,
        ]);

        $report = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $period->id,
            'year' => 2026,
            'month' => 3,
            'status' => 'submitted',
        ]);

        $bed2OnlyHead = $this->createCustomRoleUser('custom-bed2-head', ['reports.view', 'bed2.head_endorse', 'bed2.return'], ['operating_unit_id' => $unit->id]);
        $bed2OnlyPmo = $this->createCustomRoleUser('custom-bed2-pmo', ['reports.view', 'bed2.pmo_approve', 'bed2.return']);

        $this->actingAs($bed2OnlyHead)
            ->post(route('monthly-reports.head-approve'), ['monthly_report_id' => $report->id])
            ->assertForbidden();

        $this->actingAs($bed2OnlyHead)
            ->post(route('monthly-reports.return'), ['monthly_report_id' => $report->id, 'remarks' => 'No permission'])
            ->assertForbidden();

        $this->actingAs($bed2OnlyPmo)
            ->post(route('monthly-reports.evaluate'), ['monthly_report_id' => $report->id])
            ->assertForbidden();

        $this->actingAs($bed2OnlyPmo)
            ->post(route('monthly-reports.return'), ['monthly_report_id' => $report->id, 'remarks' => 'No permission'])
            ->assertForbidden();
    }

    public function test_granular_reports_endorse_evaluate_and_return_permissions_work_without_bed2_permissions(): void
    {
        $unit = OperatingUnit::factory()->create();
        $period = ReportingPeriod::create([
            'year' => 2026,
            'month' => 4,
            'name' => 'April 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'status' => 'open',
            'is_active' => true,
        ]);

        $report = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $period->id,
            'year' => 2026,
            'month' => 4,
            'status' => 'submitted',
        ]);

        $reportsEndorser = $this->createCustomRoleUser('reports-endorser', ['reports.view', 'reports.head_endorse'], ['operating_unit_id' => $unit->id]);
        $reportsReturner = $this->createCustomRoleUser('reports-returner', ['reports.view', 'reports.return'], ['operating_unit_id' => $unit->id]);
        $reportsEvaluator = $this->createCustomRoleUser('reports-evaluator', ['reports.view', 'reports.evaluate']);

        $this->actingAs($reportsEndorser)
            ->post(route('monthly-reports.head-approve'), ['monthly_report_id' => $report->id])
            ->assertRedirect();
        $this->assertSame('head_approved', $report->fresh()->status);

        $this->actingAs($reportsEvaluator)
            ->post(route('monthly-reports.evaluate'), ['monthly_report_id' => $report->id])
            ->assertRedirect();
        $this->assertSame('evaluated', $report->fresh()->status);

        // Reset to submitted to verify reports.return works independently without reports.head_endorse
        $report->refresh();
        $report->update(['status' => 'submitted']);
        $this->actingAs($reportsReturner)
            ->post(route('monthly-reports.return'), [
                'monthly_report_id' => $report->id,
                'remarks' => 'Returned via granular reports.return permission.',
            ])
            ->assertRedirect();
        $this->assertSame('returned', $report->fresh()->status);
    }

    public function test_revoking_reports_submit_or_edit_or_mov_permissions_is_strictly_enforced(): void
    {
        $unit = OperatingUnit::factory()->create();

        ReportingPeriod::create([
            'year' => 2026,
            'month' => 5,
            'name' => 'May 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'status' => 'open',
            'is_active' => true,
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

        $encoderRole = Role::where('name', 'encoder')->firstOrFail();
        $encoderRole->revokePermissionTo(['reports.submit', 'reports.edit', 'reports.upload_mov', 'reports.delete_mov']);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        // UI hides Submit to Chief and + Attach MOV when those permissions are revoked
        $this->actingAs($encoder)
            ->get(route('monthly-reports.index', ['year' => 2026, 'month' => 5]))
            ->assertOk()
            ->assertDontSee('Submit to Chief')
            ->assertDontSee('+ Attach MOV');

        // Submitting is forbidden without reports.submit
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 5,
                'action' => 'submit',
                'items' => [['bed2_plan_id' => $plan->id, 'actual' => 10]],
            ])
            ->assertForbidden();

        // Creating initial draft succeeds with reports.create
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 5,
                'action' => 'draft',
                'items' => [['bed2_plan_id' => $plan->id, 'actual' => 10]],
            ])
            ->assertRedirect();

        // Editing the existing draft is forbidden without reports.edit
        $this->actingAs($encoder)
            ->post(route('monthly-reports.save'), [
                'year' => 2026,
                'month' => 5,
                'action' => 'draft',
                'items' => [['bed2_plan_id' => $plan->id, 'actual' => 11]],
            ])
            ->assertForbidden();

        // Uploading MOV is forbidden without reports.upload_mov
        $this->actingAs($encoder)
            ->postJson(route('monthly-reports.mov.store'), [
                'bed2_plan_id' => $plan->id,
                'year' => 2026,
                'month' => 5,
                'file' => UploadedFile::fake()->create('evidence.pdf', 25),
            ])
            ->assertForbidden();

        // Deleting MOV is forbidden without reports.delete_mov
        $item = MonthlyReportItem::firstOrFail();
        $mov = MeansOfVerification::create([
            'monthly_report_item_id' => $item->id,
            'file_name' => 'existing.pdf',
            'file_path' => 'mov/2026/5/unit-'.$unit->id.'/existing.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 1024,
            'uploaded_by' => $encoder->id,
        ]);

        $this->actingAs($encoder)
            ->deleteJson(route('monthly-reports.mov.destroy', $mov))
            ->assertForbidden();
    }

    public function test_revoking_reports_view_blocks_index_exports_and_mov_downloads(): void
    {
        $unit = OperatingUnit::factory()->create();
        $period = ReportingPeriod::create([
            'year' => 2026,
            'month' => 6,
            'name' => 'June 2026',
            'window_start' => now()->subDay(),
            'window_end' => now()->addDays(5),
            'status' => 'open',
            'is_active' => true,
        ]);

        $plan = Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $unit->id,
            'year' => 2026,
        ]);
        $report = MonthlyReport::create([
            'operating_unit_id' => $unit->id,
            'reporting_period_id' => $period->id,
            'year' => 2026,
            'month' => 6,
            'status' => 'submitted',
        ]);
        $item = MonthlyReportItem::create([
            'monthly_report_id' => $report->id,
            'bed2_plan_id' => $plan->id,
            'performance_indicator_id' => $plan->performance_indicator_id,
            'target' => 10,
            'actual' => 10,
            'variance' => 0,
            'slippage_rate' => 0,
            'status' => 'on_track',
        ]);
        $mov = MeansOfVerification::create([
            'monthly_report_item_id' => $item->id,
            'file_name' => 'proof.pdf',
            'file_path' => 'mov/2026/6/proof.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 512,
        ]);

        $userWithoutView = $this->createCustomRoleUser('no-reports-view', ['bed2.view']);

        $this->actingAs($userWithoutView)->get(route('monthly-reports.index'))->assertForbidden();
        $this->actingAs($userWithoutView)->get(route('monthly-reports.export.print'))->assertForbidden();
        $this->actingAs($userWithoutView)->get(route('monthly-reports.export.csv'))->assertForbidden();
        $this->actingAs($userWithoutView)->get(route('monthly-reports.mov.download', $mov))->assertForbidden();
    }
}
