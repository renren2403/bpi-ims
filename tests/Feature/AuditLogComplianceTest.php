<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Bed2DraftComment;
use App\Models\Bed2Plan;
use App\Models\Bed2PlanComment;
use App\Models\FundSource;
use App\Models\MeansOfVerification;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Spreadsheet\XlsxReader;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuditLogComplianceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $createdMovPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdMovPaths as $relativePath) {
            $abs = storage_path('app/'.$relativePath);
            if (is_file($abs)) {
                @unlink($abs);
            }
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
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

    public function test_operating_unit_leadership_and_reporting_period_changes_record_before_and_after_audit_diffs(): void
    {
        $admin = $this->createUserWithRole('admin');
        $chiefA = $this->createUserWithRole('ou-head', ['name' => 'Chief Alpha']);
        $chiefB = $this->createUserWithRole('ou-head', ['name' => 'Chief Bravo']);

        $unit = OperatingUnit::factory()->create([
            'code' => 'CPMD',
            'name' => 'Crop Pest Management Division',
            'type' => 'Division',
            'division_chief_id' => $chiefA->id,
            'is_active' => true,
        ]);

        // Update OU leadership from Chief Alpha -> Chief Bravo
        $this->actingAs($admin)
            ->put(route('admin.operating-units.update', $unit), [
                'name' => 'Crop Pest Management Division',
                'code' => 'CPMD',
                'type' => 'Division',
                'division_chief_id' => $chiefB->id,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.operating-units.index'));

        $ouLog = AuditLog::where('action', 'operating_unit.updated')
            ->where('auditable_type', OperatingUnit::class)
            ->where('auditable_id', $unit->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('Chief Alpha', $ouLog->old_values['division_chief_name']);
        $this->assertSame('Chief Bravo', $ouLog->new_values['division_chief_name']);

        // Toggle OU active status
        $this->actingAs($admin)
            ->patch(route('admin.operating-units.toggle-status', $unit))
            ->assertRedirect();

        $toggleLog = AuditLog::where('action', 'operating_unit.status_toggled')
            ->where('auditable_id', $unit->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertTrue((bool) $toggleLog->old_values['is_active']);
        $this->assertFalse((bool) $toggleLog->new_values['is_active']);

        // Create and update Reporting Period deadline
        Mail::fake();
        $this->actingAs($admin)
            ->post(route('admin.reporting-periods.store'), [
                'year' => 2026,
                'month' => 8,
                'name' => 'August 2026 Cycle',
                'window_start' => '2026-08-20 08:00:00',
                'window_end' => '2026-08-26 17:00:00',
                'status' => 'closed',
            ])
            ->assertRedirect(route('admin.reporting-periods.index'));

        $period = ReportingPeriod::where('year', 2026)->where('month', 8)->firstOrFail();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reporting_period.created',
            'auditable_type' => ReportingPeriod::class,
            'auditable_id' => $period->id,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.reporting-periods.update', $period), [
                'year' => 2026,
                'month' => 8,
                'name' => 'August 2026 Extended Cycle',
                'window_start' => '2026-08-20 08:00:00',
                'window_end' => '2026-08-30 17:00:00',
                'status' => 'closed',
            ])
            ->assertRedirect(route('admin.reporting-periods.index'));

        $periodLog = AuditLog::where('action', 'reporting_period.updated')
            ->where('auditable_id', $period->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('2026-08-26 17:00:00', $periodLog->old_values['window_end']);
        $this->assertSame('2026-08-30 17:00:00', $periodLog->new_values['window_end']);
    }

    public function test_mov_upload_and_deletion_are_recorded_in_audit_logs(): void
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
            'annual_target' => 20,
            'q3_target' => 20, 'm7_target' => 20,
        ]);

        $this->actingAs($encoder)->postJson(route('monthly-reports.mov.store'), [
            'bed2_plan_id' => $plan->id,
            'year' => 2026,
            'month' => 7,
            'file' => UploadedFile::fake()->create('coa-tally.pdf', 80, 'application/pdf'),
        ])->assertOk();

        $mov = MeansOfVerification::where('file_name', 'coa-tally.pdf')->firstOrFail();
        $this->createdMovPaths[] = $mov->file_path;

        $uploadLog = AuditLog::where('action', 'mov.uploaded')
            ->where('auditable_type', MeansOfVerification::class)
            ->where('auditable_id', $mov->id)
            ->firstOrFail();
        $this->assertSame('coa-tally.pdf', $uploadLog->new_values['file_name']);

        $this->actingAs($encoder)
            ->deleteJson(route('monthly-reports.mov.destroy', $mov))
            ->assertOk();

        $deleteLog = AuditLog::where('action', 'mov.deleted')
            ->where('auditable_type', MeansOfVerification::class)
            ->where('auditable_id', $mov->id)
            ->firstOrFail();
        $this->assertSame('coa-tally.pdf', $deleteLog->old_values['file_name']);
    }

    public function test_failed_logins_and_password_resets_are_audited_without_leaking_passwords(): void
    {
        Mail::fake();

        $activeUser = $this->createUserWithRole('encoder', [
            'email' => 'active.encoder@bpi.gov.ph',
            'password' => Hash::make('CorrectPass123!'),
        ]);
        $pendingUser = User::factory()->create([
            'email' => 'pending.user@bpi.gov.ph',
            'is_active' => false,
            'approval_status' => 'pending',
            'password' => Hash::make('SomePass123!'),
        ]);

        // 1. Failed login (wrong password)
        $this->post('/login', [
            'email' => 'active.encoder@bpi.gov.ph',
            'password' => 'WrongPassword999!',
        ])->assertSessionHasErrors('email');

        $failedCredLog = AuditLog::where('action', 'auth.login_failed')
            ->where('auditable_id', $activeUser->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('invalid_credentials', $failedCredLog->new_values['reason']);
        $this->assertArrayNotHasKey('password', $failedCredLog->new_values);

        // 2. Restricted / pending account login attempt
        $this->post('/login', [
            'email' => 'pending.user@bpi.gov.ph',
            'password' => 'SomePass123!',
        ])->assertSessionHasErrors('email');

        $restrictedLog = AuditLog::where('action', 'auth.login_failed')
            ->where('auditable_id', $pendingUser->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('account_restricted', $restrictedLog->new_values['reason']);

        // 3. Password reset link request
        $this->post(route('password.email'), [
            'email' => 'active.encoder@bpi.gov.ph',
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.password_reset_requested',
            'auditable_type' => User::class,
            'auditable_id' => $activeUser->id,
        ]);

        // 4. Password reset completion
        $token = Password::createToken($activeUser);
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'active.encoder@bpi.gov.ph',
            'password' => 'NewStrongPass456!',
            'password_confirmation' => 'NewStrongPass456!',
        ])->assertRedirect(route('login'));

        $resetCompletedLog = AuditLog::where('action', 'auth.password_reset_completed')
            ->where('auditable_id', $activeUser->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertArrayNotHasKey('password', $resetCompletedLog->new_values);
        $this->assertArrayNotHasKey('token', $resetCompletedLog->new_values);
    }

    public function test_audit_log_console_supports_resource_type_filter_diff_display_and_csv_xlsx_exports(): void
    {
        $admin = $this->createUserWithRole('admin');
        $encoder = $this->createUserWithRole('encoder');
        $chiefOld = $this->createUserWithRole('ou-head', ['name' => 'Old Division Chief']);
        $chiefNew = $this->createUserWithRole('ou-head', ['name' => 'New Division Chief']);

        $unit = OperatingUnit::factory()->create([
            'code' => 'NSQCS',
            'division_chief_id' => $chiefOld->id,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.operating-units.update', $unit), [
                'name' => $unit->name,
                'code' => 'NSQCS',
                'type' => 'Division',
                'division_chief_id' => $chiefNew->id,
                'is_active' => '1',
            ])
            ->assertRedirect();

        Mail::fake();
        $this->actingAs($admin)
            ->post(route('admin.reporting-periods.store'), [
                'year' => 2026,
                'month' => 9,
                'name' => 'September 2026',
                'window_start' => '2026-09-20 08:00:00',
                'window_end' => '2026-09-25 17:00:00',
                'status' => 'closed',
            ])
            ->assertRedirect();

        // Filter UI by OperatingUnit resource_type
        $indexRes = $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', ['resource_type' => 'OperatingUnit']));
        $indexRes->assertOk()
            ->assertSee('operating unit updated')
            ->assertSee('Old Division Chief')
            ->assertSee('New Division Chief')
            ->assertSee('Export CSV')
            ->assertSee('Export Excel (.xlsx)')
            ->assertDontSee('reporting period created');

        // Filtered CSV export
        $csvRes = $this->actingAs($admin)
            ->get(route('admin.audit-logs.export.csv', ['resource_type' => 'OperatingUnit']));
        $csvRes->assertOk();
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('operating_unit.updated', $csvContent);
        $this->assertStringContainsString('Old Division Chief', $csvContent);
        $this->assertStringNotContainsString('reporting_period.created', $csvContent);

        // Filtered XLSX export readable via XlsxReader
        $xlsxRes = $this->actingAs($admin)
            ->get(route('admin.audit-logs.export.xlsx', ['resource_type' => 'OperatingUnit']));
        $xlsxRes->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xlsxBinary = $xlsxRes->streamedContent();
        $this->assertStringStartsWith('PK', $xlsxBinary);

        $tmpPath = storage_path('framework/cache/test_audit_export_'.uniqid('', true).'.xlsx');
        file_put_contents($tmpPath, $xlsxBinary);
        try {
            $parsedSheet = (new XlsxReader)->readSheet($tmpPath);
            $flatCells = collect($parsedSheet['rows'])->flatten()->implode(' | ');
            $this->assertStringContainsString('operating_unit.updated', $flatCells);
            $this->assertStringContainsString('New Division Chief', $flatCells);
            $this->assertStringNotContainsString('reporting_period.created', $flatCells);
        } finally {
            @unlink($tmpPath);
        }

        // Non-admin roles are forbidden from exporting audit logs
        $this->actingAs($encoder)->get(route('admin.audit-logs.export.csv'))->assertForbidden();
        $this->actingAs($encoder)->get(route('admin.audit-logs.export.xlsx'))->assertForbidden();
    }

    public function test_bed2_comment_and_catalog_mutations_record_before_and_after_audit_logs(): void
    {
        $admin = $this->createUserWithRole('admin');
        $evaluator = $this->createUserWithRole('evaluator');
        $unit = OperatingUnit::factory()->create(['code' => 'NPQSD']);
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $gaaId = FundSource::defaultId();

        $plan = Bed2Plan::factory()->create([
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $gaaId,
            'year' => 2026,
            'status' => 'submitted_to_head',
        ]);

        // 1. Head ReviewController cell comment create -> update -> delete
        $this->actingAs($head)
            ->postJson(route('head.reviews.comments.store', $plan), [
                'cell_key' => 'm1_target',
                'comment' => 'Check Jan quota.',
            ])
            ->assertOk();

        $headSaveLog = AuditLog::where('action', 'bed2.comment_saved')
            ->where('user_id', $head->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertNull($headSaveLog->old_values);
        $this->assertSame('Check Jan quota.', $headSaveLog->new_values['comment']);

        // Update same cell comment via Bed2PlanController (PMO evaluator)
        $this->actingAs($evaluator)
            ->postJson(route('bed2-plans.comments.store', $plan), [
                'cell_key' => 'm1_target',
                'comment' => 'Adjusted Jan quota verified.',
            ])
            ->assertOk();

        $pmoUpdateLog = AuditLog::where('action', 'bed2.comment_saved')
            ->where('user_id', $evaluator->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('Check Jan quota.', $pmoUpdateLog->old_values['comment']);
        $this->assertSame('Adjusted Jan quota verified.', $pmoUpdateLog->new_values['comment']);

        // Delete cell comment via Head ReviewController
        $this->actingAs($head)
            ->deleteJson(route('head.reviews.comments.destroy', [$plan, 'm1_target']))
            ->assertOk();

        $headDeleteLog = AuditLog::where('action', 'bed2.comment_deleted')
            ->where('auditable_type', Bed2PlanComment::class)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('Adjusted Jan quota verified.', $headDeleteLog->old_values['comment']);

        // 2. Bed2PlanController cell comment create & delete
        $this->actingAs($evaluator)
            ->postJson(route('bed2-plans.comments.store', $plan), [
                'cell_key' => 'annual_target',
                'comment' => 'Verify annual sum.',
            ])
            ->assertOk();

        $this->actingAs($evaluator)
            ->deleteJson(route('bed2-plans.comments.destroy', [$plan, 'annual_target']))
            ->assertOk();

        $pmoDeleteLog = AuditLog::where('action', 'bed2.comment_deleted')
            ->where('user_id', $evaluator->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('annual_target', $pmoDeleteLog->old_values['cell_key']);

        // 3. Overall comment create -> update -> delete across both controllers
        $this->actingAs($head)
            ->postJson(route('head.reviews.overall-comment.store', 2026), [
                'comment' => 'Initial chief review note.',
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $gaaId,
            ])
            ->assertOk();

        $this->actingAs($evaluator)
            ->postJson(route('bed2-plans.overall-comment.store', 2026), [
                'comment' => 'PMO follow-up note.',
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $gaaId,
            ])
            ->assertOk();

        $overallUpdateLog = AuditLog::where('action', 'bed2.overall_comment_saved')
            ->where('user_id', $evaluator->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('Initial chief review note.', $overallUpdateLog->old_values['comment']);
        $this->assertSame('PMO follow-up note.', $overallUpdateLog->new_values['comment']);

        $this->actingAs($evaluator)
            ->deleteJson(route('bed2-plans.overall-comment.destroy', 2026), [
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $gaaId,
            ])
            ->assertOk();

        $overallDeleteLog = AuditLog::where('action', 'bed2.overall_comment_deleted')
            ->where('auditable_type', Bed2DraftComment::class)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('PMO follow-up note.', $overallDeleteLog->old_values['comment']);

        // 4. FundSource description Before -> After diff & PAP / Indicator toggle Before -> After diffs
        $fundSource = FundSource::create([
            'code' => 'TESTFS',
            'name' => 'Test Fund Source',
            'description' => 'Original FS description',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.fund-sources.update', $fundSource), [
                'code' => 'TESTFS',
                'name' => 'Test Fund Source',
                'description' => 'Updated FS description',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.fund-sources.index'));

        $fsLog = AuditLog::where('action', 'fund_source.updated')
            ->where('auditable_id', $fundSource->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('Original FS description', $fsLog->old_values['description']);
        $this->assertSame('Updated FS description', $fsLog->new_values['description']);

        $pap = PAP::factory()->create(['is_active' => true]);
        $this->actingAs($admin)
            ->patch(route('admin.paps.toggle-status', $pap))
            ->assertRedirect();

        $papToggleLog = AuditLog::where('action', 'pap.status_toggled')
            ->where('auditable_type', PAP::class)
            ->where('auditable_id', $pap->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertTrue((bool) $papToggleLog->old_values['is_active']);
        $this->assertFalse((bool) $papToggleLog->new_values['is_active']);

        $indicator = PerformanceIndicator::factory()->create([
            'pap_id' => $pap->id,
            'operating_unit_id' => $unit->id,
            'is_active' => true,
        ]);
        $this->actingAs($admin)
            ->patch(route('admin.indicators.toggle-status', $indicator))
            ->assertRedirect();

        $indToggleLog = AuditLog::where('action', 'indicator.status_toggled')
            ->where('auditable_type', PerformanceIndicator::class)
            ->where('auditable_id', $indicator->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertTrue((bool) $indToggleLog->old_values['is_active']);
        $this->assertFalse((bool) $indToggleLog->new_values['is_active']);
    }
}
