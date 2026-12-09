<?php

namespace Tests\Feature;

use App\Http\Middleware\LogRequests;
use App\Mail\WorkflowAlertMail;
use App\Models\AuditLog;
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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ProductionReadinessAndAutomationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var array<int, string>
     */
    private array $preexistingBackups = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $backupDir = storage_path('app/private/backups');
        if (File::isDirectory($backupDir)) {
            $this->preexistingBackups = collect(File::files($backupDir))
                ->map(fn (\SplFileInfo $file): string => $file->getPathname())
                ->all();
        }
    }

    protected function tearDown(): void
    {
        $backupDir = storage_path('app/private/backups');
        if (File::isDirectory($backupDir)) {
            foreach (File::files($backupDir) as $file) {
                if (! in_array($file->getPathname(), $this->preexistingBackups, true)) {
                    File::delete($file->getPathname());
                }
            }
        }

        parent::tearDown();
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

    public function test_security_headers_auth_rate_limiting_and_log_scrubbing(): void
    {
        $loginPage = $this->get(route('login'));
        $loginPage->assertOk();
        $loginPage->assertHeader('X-Content-Type-Options', 'nosniff');
        $loginPage->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $loginPage->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $loginPage->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $probeEmail = 'throttle-probe@bpi.gov.ph';
        $limiterKey = $probeEmail.'|127.0.0.1';
        RateLimiter::clear($limiterKey);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', [
                'email' => $probeEmail,
                'password' => 'WrongPass123!',
            ])->assertStatus(302);
        }

        $this->post('/login', [
            'email' => $probeEmail,
            'password' => 'WrongPass123!',
        ])->assertStatus(429);

        RateLimiter::clear($limiterKey);

        Log::spy();
        $req = Request::create('/profile/password', 'PUT', [
            'current_password' => 'OldSecret123!',
            'new_password' => 'NewSecret123!',
            'new_password_confirmation' => 'NewSecret123!',
            'token' => 'reset-token-abc',
            'note' => 'visible-field',
        ]);
        app(LogRequests::class)->handle($req, fn (): Response => response('ok', 200));

        Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context): bool {
            $payload = $context['payload'] ?? [];

            return str_contains($message, 'HTTP PUT /profile/password [200]')
                && ($payload['note'] ?? null) === 'visible-field'
                && ! array_key_exists('current_password', $payload)
                && ! array_key_exists('new_password', $payload)
                && ! array_key_exists('new_password_confirmation', $payload)
                && ! array_key_exists('token', $payload);
        });
    }

    public function test_deadline_reminder_command_targets_only_pending_ous_and_avoids_duplicates(): void
    {
        Mail::fake();

        $aed = OperatingUnit::factory()->create(['code' => 'AED', 'name' => 'Agricultural Engineering Division']);
        $rfo = OperatingUnit::factory()->create(['code' => 'RFO1', 'name' => 'Regional Field Office I']);

        $aedEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $aed->id, 'email' => 'aed.enc@bpi.gov.ph']);
        $aedChief = $this->createUserWithRole('ou-head', ['operating_unit_id' => $aed->id, 'email' => 'aed.chief@bpi.gov.ph']);
        $rfoEncoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $rfo->id, 'email' => 'rfo.enc@bpi.gov.ph']);

        $gaa = FundSource::firstWhere('code', FundSource::DEFAULT_CODE);
        $pap = PAP::factory()->create();
        $aedKpi = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $aed->id]);
        $rfoKpi = PerformanceIndicator::factory()->create(['pap_id' => $pap->id, 'operating_unit_id' => $rfo->id]);

        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $aed->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $aedKpi->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
        ]);
        Bed2Plan::factory()->approved()->create([
            'operating_unit_id' => $rfo->id,
            'pap_id' => $pap->id,
            'performance_indicator_id' => $rfoKpi->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
        ]);

        $period = ReportingPeriod::create([
            'year' => 2026,
            'month' => 3,
            'name' => 'March 2026 Cycle',
            'window_start' => now()->subDays(3),
            'window_end' => now()->addHours(20),
            'is_active' => true,
            'status' => 'open',
        ]);

        // RFO1 already submitted; AED is still pending.
        MonthlyReport::create([
            'operating_unit_id' => $rfo->id,
            'reporting_period_id' => $period->id,
            'fund_source_id' => $gaa->id,
            'year' => 2026,
            'month' => 3,
            'status' => 'submitted',
            'submitted_by' => $rfoEncoder->id,
        ]);

        // 1. Dry-run previews AED without sending any email.
        $this->artisan('reporting-periods:remind', ['--hours' => 48, '--dry-run' => true])
            ->expectsOutputToContain('AED')
            ->assertExitCode(0);
        Mail::assertNothingQueued();

        // 2. Live reminder sends only to AED encoder + chief (not RFO1).
        $this->artisan('reporting-periods:remind', ['--hours' => 48])
            ->assertExitCode(0);

        Mail::assertQueuedCount(1);
        Mail::assertQueued(WorkflowAlertMail::class, function (WorkflowAlertMail $mail) use ($aedEncoder, $aedChief, $rfoEncoder): bool {
            return $mail->eventKey === 'reporting_period.auto_reminder'
                && $mail->hasTo($aedEncoder->email)
                && $mail->hasTo($aedChief->email)
                && ! $mail->hasTo($rfoEncoder->email);
        });

        // 3. Re-running within the same window bucket sends 0 duplicate reminders.
        $this->artisan('reporting-periods:remind', ['--hours' => 48])
            ->assertExitCode(0);
        Mail::assertQueuedCount(1);
    }

    public function test_database_backup_command_creates_and_prunes_archives(): void
    {
        $backupDir = storage_path('app/private/backups');
        File::ensureDirectoryExists($backupDir);

        $oldOne = $backupDir.DIRECTORY_SEPARATOR.'bpi-ims-sqlite-20260101-010000.sql.gz';
        $oldTwo = $backupDir.DIRECTORY_SEPARATOR.'bpi-ims-sqlite-20260102-010000.sql.gz';
        File::put($oldOne, 'old1');
        File::put($oldTwo, 'old2');
        @touch($oldOne, time() - 7200);
        @touch($oldTwo, time() - 3600);

        $this->artisan('bpi:backup-database', ['--keep' => 2])
            ->expectsOutputToContain('Database backup created:')
            ->assertExitCode(0);

        $this->assertFalse(File::exists($oldOne));
        $this->assertTrue(File::exists($oldTwo));

        $createdBackup = collect(File::files($backupDir))
            ->first(fn (\SplFileInfo $f): bool => str_starts_with($f->getFilename(), 'bpi-ims-')
                && $f->getPathname() !== $oldTwo
                && ! in_array($f->getPathname(), $this->preexistingBackups, true));

        $this->assertNotNull($createdBackup);
        $this->assertGreaterThan(0, $createdBackup->getSize());

        $this->assertTrue(
            AuditLog::where('action', 'system.database_backup')->exists()
        );
    }

    public function test_preflight_and_admin_reset_production_safety(): void
    {
        OperatingUnit::factory()->create(['is_active' => true]);
        FundSource::defaultId();

        $this->artisan('bpi:preflight')
            ->expectsOutputToContain('Application Key')
            ->expectsOutputToContain('Database Connection')
            ->expectsOutputToContain('PHP Extensions')
            ->assertExitCode(0);

        $originalEnv = app()->environment();
        app()->detectEnvironment(fn (): string => 'production');
        try {
            $this->artisan('admin:reset', ['password' => 'TempPass123!'])
                ->expectsOutputToContain('Refusing to reset superadmin credentials in production')
                ->assertExitCode(1);
        } finally {
            app()->detectEnvironment(fn (): string => $originalEnv);
        }
    }

    public function test_system_health_dashboard_authorization_operations_and_path_traversal_protection(): void
    {
        Mail::fake();

        $unit = OperatingUnit::factory()->create(['is_active' => true]);
        $admin = $this->createUserWithRole('admin');
        $evaluator = $this->createUserWithRole('evaluator');
        $head = $this->createUserWithRole('ou-head', ['operating_unit_id' => $unit->id]);
        $encoder = $this->createUserWithRole('encoder', ['operating_unit_id' => $unit->id]);

        foreach ([$evaluator, $head, $encoder] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get(route('admin.system-health.index'))->assertForbidden();
            $this->actingAs($nonAdmin)->post(route('admin.system-health.backup'))->assertForbidden();
        }

        // Admin views System Health dashboard, sidebar link, and global search entry.
        $this->actingAs($admin)
            ->get(route('admin.system-health.index'))
            ->assertOk()
            ->assertSee('System Health &amp; Operations', false)
            ->assertSee('System Health &amp; Ops', false)
            ->assertSee('One-Click Operations');

        $this->actingAs($admin)
            ->getJson(route('global-search', ['q' => 'system health']))
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'System Health & Operations',
                'url' => route('admin.system-health.index'),
            ]);

        // Trigger period sync & reminders from dashboard.
        $this->actingAs($admin)
            ->post(route('admin.system-health.sync-periods'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->actingAs($admin)
            ->post(route('admin.system-health.send-reminders'), ['hours' => 48, 'dry_run' => 1])
            ->assertRedirect()
            ->assertSessionHas('status');

        // Create backup and download it safely.
        $this->actingAs($admin)
            ->post(route('admin.system-health.backup'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $backupLog = AuditLog::where('action', 'system.database_backup')->latest()->firstOrFail();
        $filename = (string) ($backupLog->new_values['filename'] ?? '');
        $this->assertNotSame('', $filename);

        $this->actingAs($admin)
            ->get(route('admin.system-health.backups.download', $filename))
            ->assertOk();

        // Path traversal attempt is rejected.
        $this->actingAs($admin)
            ->get('/admin/system-health/backups/..laravel.log')
            ->assertNotFound();

        // Failed jobs flush workflow.
        DB::table('failed_jobs')->insert([
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Mail\\WorkflowAlertMail']),
            'exception' => 'Simulated SMTP failure',
            'failed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.system-health.flush-failed-jobs'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(0, DB::table('failed_jobs')->count());
    }
}
