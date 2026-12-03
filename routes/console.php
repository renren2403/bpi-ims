<?php

// console.php
use App\Models\ReportingPeriod;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('admin:reset {password=password123}', function ($password = 'password123') {
    $user = User::firstOrNew(['email' => 'admin@bpi.gov.ph']);
    $user->name = 'PMO Administrator';
    $user->password = $password;
    $user->approval_status = 'approved';
    $user->is_active = true;
    $user->save();
    $user->syncRoles(['superadmin', 'admin']);

    $this->info("✓ Superadmin account 'admin@bpi.gov.ph' password reset to: {$password}");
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

Schedule::command('reporting-periods:sync')->everyFiveMinutes();
