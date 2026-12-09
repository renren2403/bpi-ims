<?php
#SystemHealthController.php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FundSource;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SystemHealthController extends Controller
{
    public function index(): View
    {
        $this->authorizeAdmin();

        $dbConnected = false;
        $dbError = null;
        $dbDriver = (string) config('database.default');
        try {
            DB::select('SELECT 1');
            $dbConnected = true;
        } catch (Throwable $e) {
            $dbError = $e->getMessage();
        }

        $pendingJobsCount = 0;
        $failedJobsCount = 0;
        $recentFailedJobs = collect();
        try {
            if (Schema::hasTable('jobs')) {
                $pendingJobsCount = DB::table('jobs')->count();
            }
            if (Schema::hasTable('failed_jobs')) {
                $failedJobsCount = DB::table('failed_jobs')->count();
                $recentFailedJobs = DB::table('failed_jobs')
                    ->orderByDesc('failed_at')
                    ->limit(10)
                    ->get();
            }
        } catch (Throwable) {
            // Keep safe defaults if queue tables are unavailable.
        }

        $heartbeatRaw = Cache::get('system:scheduler_last_run');
        $heartbeatAt = null;
        if (is_string($heartbeatRaw) && $heartbeatRaw !== '') {
            try {
                $heartbeatAt = Carbon::parse($heartbeatRaw);
            } catch (Throwable) {
                $heartbeatAt = null;
            }
        }
        $schedulerHealthy = $heartbeatAt !== null && $heartbeatAt->gte(now()->subMinutes(15));

        $backupDir = storage_path('app/private/backups');
        File::ensureDirectoryExists($backupDir);
        $backups = collect(File::files($backupDir))
            ->filter(fn (\SplFileInfo $file): bool => preg_match('/^bpi-ims-.*\.(sql|sqlite)(\.gz)?$/i', $file->getFilename()) === 1)
            ->sortByDesc(fn (\SplFileInfo $file): int => $file->getMTime())
            ->values()
            ->map(function (\SplFileInfo $file): array {
                $bytes = $file->getSize();

                return [
                    'filename' => $file->getFilename(),
                    'size_bytes' => $bytes,
                    'size_human' => $this->formatBytes($bytes),
                    'modified_at' => Carbon::createFromTimestamp($file->getMTime()),
                ];
            });

        $activePeriod = ReportingPeriod::where('is_active', true)->first();
        $openPeriodsCount = ReportingPeriod::where('status', 'open')->count();
        $diskFreeBytes = @disk_free_space(storage_path());

        $checks = [
            [
                'label' => 'Application Key (APP_KEY)',
                'ok' => ! empty(config('app.key')),
                'detail' => ! empty(config('app.key')) ? 'Configured' : 'Missing APP_KEY',
            ],
            [
                'label' => 'Debug Mode Protection',
                'ok' => ! (app()->isProduction() && (bool) config('app.debug')),
                'detail' => config('app.debug') ? 'APP_DEBUG=true (disable in production)' : 'APP_DEBUG=false',
            ],
            [
                'label' => 'Queue Worker Connection',
                'ok' => config('queue.default') !== 'sync',
                'detail' => 'Driver: '.config('queue.default'),
            ],
            [
                'label' => 'Baseline GAA & Operating Units',
                'ok' => FundSource::where('code', FundSource::DEFAULT_CODE)->exists() && OperatingUnit::where('is_active', true)->exists(),
                'detail' => OperatingUnit::where('is_active', true)->count().' active OU(s)',
            ],
        ];

        $recentSystemLogs = AuditLog::with('user')
            ->whereIn('action', [
                'reporting_period.auto_opened',
                'reporting_period.auto_closed',
                'reporting_period.auto_reminder',
                'system.manual_period_sync',
                'system.database_backup',
                'system.database_backup_downloaded',
                'system.failed_jobs_retried',
                'system.failed_jobs_flushed',
            ])
            ->latest()
            ->limit(15)
            ->get();

        return view('admin.system-health.index', [
            'phpVersion' => PHP_VERSION,
            'laravelVersion' => app()->version(),
            'appEnv' => (string) config('app.env'),
            'appDebug' => (bool) config('app.debug'),
            'dbDriver' => $dbDriver,
            'dbConnected' => $dbConnected,
            'dbError' => $dbError,
            'queueConnection' => (string) config('queue.default'),
            'mailMailer' => (string) config('mail.default'),
            'pendingJobsCount' => $pendingJobsCount,
            'failedJobsCount' => $failedJobsCount,
            'recentFailedJobs' => $recentFailedJobs,
            'heartbeatAt' => $heartbeatAt,
            'schedulerHealthy' => $schedulerHealthy,
            'activePeriod' => $activePeriod,
            'openPeriodsCount' => $openPeriodsCount,
            'diskFreeHuman' => $diskFreeBytes !== false ? $this->formatBytes((int) $diskFreeBytes) : 'Unknown',
            'backups' => $backups,
            'checks' => $checks,
            'recentSystemLogs' => $recentSystemLogs,
        ]);
    }

    public function syncPeriods(): RedirectResponse
    {
        $this->authorizeAdmin();

        $result = ReportingPeriod::syncWindowStatuses(notifyOnAutoOpen: true);

        try {
            AuditLog::record(
                action: 'system.manual_period_sync',
                newValues: $result
            );
        } catch (Throwable $e) {
            report($e);
        }

        return back()->with('status', sprintf(
            'Reporting periods synchronized: %d auto-opened, %d auto-closed, %d reverted, %d email notice(s) queued.',
            $result['opened'],
            $result['closed'],
            $result['reverted_to_upcoming'],
            $result['notified_recipients']
        ));
    }

    public function sendReminders(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'hours' => ['nullable', 'integer', 'in:24,48'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $hours = (int) ($validated['hours'] ?? 48);
        $dryRun = $request->boolean('dry_run');

        Artisan::call('reporting-periods:remind', [
            '--hours' => $hours,
            '--dry-run' => $dryRun,
        ]);

        $output = trim(Artisan::output());

        return back()->with('status', $output !== '' ? $output : 'Reminder sweep executed.');
    }

    public function createBackup(): RedirectResponse
    {
        $this->authorizeAdmin();

        $exitCode = Artisan::call('bpi:backup-database', ['--keep' => 14]);
        $output = trim(Artisan::output());

        if ($exitCode !== 0) {
            return back()->with('error', $output !== '' ? $output : 'Database backup failed.');
        }

        return back()->with('status', $output !== '' ? $output : 'Database backup created successfully.');
    }

    public function downloadBackup(string $filename): StreamedResponse
    {
        $this->authorizeAdmin();

        if (basename($filename) !== $filename || preg_match('/^[A-Za-z0-9._-]+\.(sql|sqlite)(\.gz)?$/i', $filename) !== 1) {
            abort(404);
        }

        $path = storage_path('app/private/backups'.DIRECTORY_SEPARATOR.$filename);
        if (! File::isFile($path)) {
            abort(404);
        }

        try {
            AuditLog::record(
                action: 'system.database_backup_downloaded',
                newValues: ['filename' => $filename]
            );
        } catch (Throwable $e) {
            report($e);
        }

        return response()->streamDownload(function () use ($path): void {
            $stream = fopen($path, 'rb');
            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }
        }, $filename, [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    public function retryFailedJobs(): RedirectResponse
    {
        $this->authorizeAdmin();

        Artisan::call('queue:retry', ['id' => ['all']]);

        try {
            AuditLog::record(action: 'system.failed_jobs_retried');
        } catch (Throwable $e) {
            report($e);
        }

        return back()->with('status', 'All failed queue jobs have been pushed back onto the queue for retry.');
    }

    public function flushFailedJobs(): RedirectResponse
    {
        $this->authorizeAdmin();

        Artisan::call('queue:flush');

        try {
            AuditLog::record(action: 'system.failed_jobs_flushed');
        } catch (Throwable $e) {
            report($e);
        }

        return back()->with('status', 'All failed queue job records have been cleared.');
    }

    private function authorizeAdmin(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->hasAnyRole(['superadmin', 'admin'])) {
            abort(403, 'Unauthorized access to System Health & Operations.');
        }
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' KB';
        }
        if ($bytes < 1073741824) {
            return round($bytes / 1048576, 2).' MB';
        }

        return round($bytes / 1073741824, 2).' GB';
    }
}
