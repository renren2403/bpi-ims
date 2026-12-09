<?php
#SystemPreflightCommand.php
namespace App\Console\Commands;

use App\Models\FundSource;
use App\Models\OperatingUnit;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemPreflightCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bpi:preflight {--strict : Exit non-zero if any warnings are present}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verify production readiness configuration, database connectivity, queue health, and scheduler heartbeat';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $strict = (bool) $this->option('strict');
        $rows = [];
        $hasFail = false;
        $hasWarn = false;

        $record = function (string $check, string $status, string $details) use (&$rows, &$hasFail, &$hasWarn): void {
            if ($status === 'FAIL') {
                $hasFail = true;
            } elseif ($status === 'WARN') {
                $hasWarn = true;
            }

            $rows[] = [$check, $status, $details];
        };

        // 1. Application Key
        $appKey = (string) config('app.key');
        if ($appKey !== '') {
            $record('Application Key', 'PASS', 'APP_KEY is configured.');
        } else {
            $record('Application Key', 'FAIL', 'APP_KEY is missing. Run php artisan key:generate.');
        }

        // 2. Debug Mode
        $debug = (bool) config('app.debug');
        if (app()->isProduction() && $debug) {
            $record('Debug Mode', 'FAIL', 'APP_DEBUG=true while APP_ENV=production.');
        } elseif ($debug) {
            $record('Debug Mode', 'WARN', 'APP_DEBUG=true (acceptable locally; set false in production).');
        } else {
            $record('Debug Mode', 'PASS', 'APP_DEBUG=false.');
        }

        // 3. Database Connection
        $dbDriver = (string) config('database.default');
        try {
            DB::select('SELECT 1');
            $record('Database Connection', 'PASS', "Connected using [{$dbDriver}].");
        } catch (Throwable $e) {
            $record('Database Connection', 'FAIL', "Connection error [{$dbDriver}]: {$e->getMessage()}");
        }

        // 4. Storage & Backups Directory
        $logsPath = storage_path('logs');
        $backupsPath = storage_path('app/private/backups');
        File::ensureDirectoryExists($logsPath);
        File::ensureDirectoryExists($backupsPath);
        if ($this->canWriteToDirectory($logsPath) && $this->canWriteToDirectory($backupsPath)) {
            $record('Storage & Backups Dir', 'PASS', 'storage/logs and storage/app/private/backups are writable.');
        } else {
            $record('Storage & Backups Dir', 'FAIL', 'Logs or backups directory is not writable.');
        }

        // 5. Queue Configuration
        $queueDriver = (string) config('queue.default');
        if ($queueDriver === 'sync') {
            $record('Queue Configuration', 'WARN', 'QUEUE_CONNECTION=sync; use database/redis + queue:work in production.');
        } else {
            $record('Queue Configuration', 'PASS', "QUEUE_CONNECTION={$queueDriver}.");
        }

        // 6. Failed Queue Jobs
        try {
            if (Schema::hasTable('failed_jobs')) {
                $failedCount = DB::table('failed_jobs')->count();
                if ($failedCount > 0) {
                    $record('Failed Queue Jobs', 'WARN', "{$failedCount} failed job(s) waiting in failed_jobs.");
                } else {
                    $record('Failed Queue Jobs', 'PASS', '0 failed jobs.');
                }
            } else {
                $record('Failed Queue Jobs', 'WARN', 'failed_jobs table does not exist yet.');
            }
        } catch (Throwable $e) {
            $record('Failed Queue Jobs', 'WARN', "Unable to inspect failed_jobs: {$e->getMessage()}");
        }

        // 7. Scheduler Heartbeat
        $heartbeatRaw = Cache::get('system:scheduler_last_run');
        if (is_string($heartbeatRaw) && $heartbeatRaw !== '') {
            try {
                $heartbeatAt = Carbon::parse($heartbeatRaw);
                if ($heartbeatAt->gte(now()->subMinutes(15))) {
                    $record('Scheduler Heartbeat', 'PASS', 'Last tick '.$heartbeatAt->diffForHumans().'.');
                } else {
                    $record('Scheduler Heartbeat', 'WARN', 'Last tick '.$heartbeatAt->diffForHumans().' (>15m ago).');
                }
            } catch (Throwable) {
                $record('Scheduler Heartbeat', 'WARN', 'Invalid heartbeat timestamp recorded.');
            }
        } else {
            $record('Scheduler Heartbeat', 'WARN', 'No scheduler tick recorded yet (ensure schedule:run cron is active).');
        }

        // 8. Baseline Seed Data
        try {
            $hasDefaultFs = Schema::hasTable('fund_sources')
                && FundSource::where('code', FundSource::DEFAULT_CODE)->exists();
            $activeOus = Schema::hasTable('operating_units')
                ? OperatingUnit::where('is_active', true)->count()
                : 0;

            if ($hasDefaultFs && $activeOus > 0) {
                $record('Baseline Seed Data', 'PASS', "Default GAA fund source present; {$activeOus} active OU(s).");
            } else {
                $record('Baseline Seed Data', 'WARN', 'Default GAA fund source or active Operating Units missing.');
            }
        } catch (Throwable $e) {
            $record('Baseline Seed Data', 'WARN', "Unable to inspect seed data: {$e->getMessage()}");
        }

        // 9. Required PHP Extensions
        $requiredExtensions = ['fileinfo', 'pdo_mysql', 'zip', 'mbstring', 'openssl'];
        $missingExtensions = array_values(array_filter(
            $requiredExtensions,
            static fn (string $ext): bool => ! extension_loaded($ext)
        ));

        if ($missingExtensions === []) {
            $record('PHP Extensions', 'PASS', 'All required extensions loaded ('.implode(', ', $requiredExtensions).').');
        } else {
            $record('PHP Extensions', 'WARN', 'Missing PHP extension(s): '.implode(', ', $missingExtensions).'.');
        }

        $this->table(['Check', 'Status', 'Details'], $rows);

        if ($hasFail || ($strict && $hasWarn)) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function canWriteToDirectory(string $directory): bool
    {
        $probeFile = $directory.DIRECTORY_SEPARATOR.'.preflight_write_probe_'.uniqid('', true);

        try {
            $written = @file_put_contents($probeFile, 'ok');
            if ($written === false) {
                return false;
            }

            @unlink($probeFile);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
