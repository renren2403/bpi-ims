<?php

// console.php
use App\Models\ReportingPeriod;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('admin:reset {password=password123} {--force : Allow resetting the superadmin password in production}', function ($password = 'password123'): int {
    if (app()->isProduction() && ! $this->option('force')) {
        $this->error('Refusing to reset superadmin credentials in production without --force.');

        return self::FAILURE;
    }

    $user = User::firstOrNew(['email' => 'admin@bpi.gov.ph']);
    $user->name = 'PMO Administrator';
    $user->password = $password;
    $user->approval_status = 'approved';
    $user->is_active = true;
    $user->save();
    $user->syncRoles(['superadmin', 'admin']);

    $this->info("✓ Superadmin account 'admin@bpi.gov.ph' password reset to: {$password}");

    return self::SUCCESS;
})->purpose('Reset or create the superadmin user credentials');

Artisan::command('reporting-periods:sync {--no-notify : Do not broadcast opening email alerts on auto-open}', function (): void {
    $result = ReportingPeriod::syncWindowStatuses(notifyOnAutoOpen: ! $this->option('no-notify'));

    $this->info(sprintf(
        'Reporting periods synced: %d auto-opened, %d auto-closed, %d reverted to upcoming, %d notifications dispatched.',
        $result['opened'],
        $result['closed'],
        $result['reverted_to_upcoming'],
        $result['notified_recipients']
    ));
})->purpose('Automatically open/close reporting periods based on window_start and window_end timestamps');

Schedule::call(fn () => Cache::put('system:scheduler_last_run', now()->toIso8601String(), now()->addDays(7)))
    ->name('system:scheduler-heartbeat')
    ->everyMinute();

Schedule::command('reporting-periods:sync')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('reporting-periods:remind --hours=48')
    ->hourly()
    ->withoutOverlapping(15);

Schedule::command('reporting-periods:remind --hours=24')
    ->hourly()
    ->withoutOverlapping(15);

Schedule::command('bpi:backup-database --keep=14')
    ->dailyAt('02:00')
    ->withoutOverlapping(30);

Schedule::command('queue:prune-failed --hours=168')
    ->dailyAt('02:30');

Schedule::command('bpi:archive-audit-logs --days=1095 --prune')
    ->monthlyOn(1, '03:00')
    ->withoutOverlapping(60);
