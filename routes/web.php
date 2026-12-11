<?php

// web.php
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\FundSourceController;
use App\Http\Controllers\Admin\OperatingUnitController;
use App\Http\Controllers\Admin\OuHighlightController;
use App\Http\Controllers\Admin\PAPController;
use App\Http\Controllers\Admin\PerformanceIndicatorController;
use App\Http\Controllers\Admin\ReportingPeriodController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Bed2PlanAmendmentController;
use App\Http\Controllers\Bed2PlanController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\Head\ReviewController as HeadReviewController;
use App\Http\Controllers\MonthlyReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuarterlyReportController;
use App\Http\Controllers\UnlockRequestController;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use App\Models\OuHighlight;
use App\Models\ReportingPeriod;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('dashboard');
    }
    $currentReportingPeriod = null;
    try {
        ReportingPeriod::syncWindowStatuses();
        $currentReportingPeriod = ReportingPeriod::where('is_active', true)
            ->orWhere('status', 'open')
            ->orderByDesc('is_active')
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();
    } catch (Throwable $e) {
        $currentReportingPeriod = null;
    }
    $operatingUnits = collect();
    try {
        $operatingUnits = OperatingUnit::coveredDirectoryUnits();
    } catch (Throwable $e) {
        $operatingUnits = collect();
    }
    $operatingUnitsCount = $operatingUnits->count();

    $activeYear = (int) ($currentReportingPeriod?->year ?? date('Y'));
    $approvedIndicatorsCount = 0;
    $activeFundSourcesCount = 0;
    $submittedUnitsCount = 0;
    $validatedReportsCount = 0;
    $publishedHighlights = collect();

    try {
        $approvedIndicatorsCount = Bed2Plan::where('year', $activeYear)
            ->where('status', 'approved')
            ->count();
        $activeFundSourcesCount = FundSource::where('is_active', true)->count();

        if ($currentReportingPeriod) {
            $submittedUnitsCount = MonthlyReport::where('reporting_period_id', $currentReportingPeriod->id)
                ->whereIn('status', ['submitted', 'head_approved', 'evaluated'])
                ->distinct('operating_unit_id')
                ->count('operating_unit_id');
            $validatedReportsCount = MonthlyReport::where('reporting_period_id', $currentReportingPeriod->id)
                ->where('status', 'evaluated')
                ->count();
        } else {
            $validatedReportsCount = MonthlyReport::where('year', $activeYear)
                ->where('status', 'evaluated')
                ->count();
        }

        $publishedHighlights = OuHighlight::with(['operatingUnit', 'photos'])
            ->visibleOnLanding()
            ->ordered()
            ->get();
    } catch (Throwable $e) {
        // Keep safe zero defaults if tables are unavailable
    }

    return view('landing', compact(
        'currentReportingPeriod',
        'operatingUnits',
        'operatingUnitsCount',
        'activeYear',
        'approvedIndicatorsCount',
        'activeFundSourcesCount',
        'submittedUnitsCount',
        'validatedReportsCount',
        'publishedHighlights'
    ));
})->name('landing');

Route::get('/highlights/{ouHighlight}', function (OuHighlight $ouHighlight) {
    $ouHighlight->loadMissing(['operatingUnit', 'photos', 'createdBy']);

    /** @var \App\Models\User|null $viewer */
    $viewer = Auth::user();
    $canPreviewNonLive = $viewer !== null
        && ($viewer->hasAnyRole(['superadmin', 'admin', 'evaluator']) || $viewer->can('highlights.manage'));

    if ($ouHighlight->scheduleStatus() !== 'live' && ! $canPreviewNonLive) {
        abort(404);
    }

    $otherHighlights = OuHighlight::with(['operatingUnit', 'photos'])
        ->visibleOnLanding()
        ->whereKeyNot($ouHighlight->id)
        ->ordered()
        ->limit(3)
        ->get();

    return view('highlights.show', compact('ouHighlight', 'otherHighlights', 'canPreviewNonLive'));
})->name('highlights.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPasswordForm'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLinkEmail'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset')->name('password.update');
});
// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    // Central Role-Based Dashboard Redirector
    Route::get('/dashboard', function () {
        return app(AuthController::class)->redirectUserByRole(Auth::user());
    })->name('dashboard');
    // User Profile & Notifications
    Route::get('/search', GlobalSearchController::class)->name('global-search');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    // BED-2 Target Plans Module
    Route::get('/bed2-plans/rollover/preview', fn () => redirect()->route('bed2-plans.index'));
    Route::post('/bed2-plans/rollover/preview', [Bed2PlanController::class, 'previewRollover'])->name('bed2-plans.rollover.preview');
    Route::post('/bed2-plans/rollover', [Bed2PlanController::class, 'rolloverYear'])->name('bed2-plans.rollover');
    Route::post('/bed2-plans/batch-submit-head', [Bed2PlanController::class, 'batchSubmitHead'])->name('bed2-plans.batch-submit-head');
    Route::post('/bed2-plans/batch-head-approve', [Bed2PlanController::class, 'batchHeadApprove'])->name('bed2-plans.batch-head-approve');
    Route::post('/bed2-plans/batch-pmo-approve', [Bed2PlanController::class, 'batchPmoApprove'])->name('bed2-plans.batch-pmo-approve');
    Route::post('/bed2-plans/batch-return', [Bed2PlanController::class, 'batchReturn'])->name('bed2-plans.batch-return');
    Route::post('/bed2-plans/batch-destroy', [Bed2PlanController::class, 'batchDestroy'])->name('bed2-plans.batch-destroy');
    Route::post('/bed2-plans/{bed2Plan}/submit-head', [Bed2PlanController::class, 'submitToHead'])->name('bed2-plans.submit-head');
    Route::post('/bed2-plans/{bed2Plan}/head-approve', [Bed2PlanController::class, 'headApprove'])->name('bed2-plans.head-approve');
    Route::post('/bed2-plans/{bed2Plan}/return', [Bed2PlanController::class, 'returnPlan'])->name('bed2-plans.return');
    Route::post('/bed2-plans/{bed2Plan}/pmo-approve', [Bed2PlanController::class, 'pmoApprove'])->name('bed2-plans.pmo-approve');
    Route::post('/bed2-plans/{bed2Plan}/comments', [Bed2PlanController::class, 'saveComment'])->name('bed2-plans.comments.store');
    Route::delete('/bed2-plans/{bed2Plan}/comments/{cellKey}', [Bed2PlanController::class, 'deleteComment'])->name('bed2-plans.comments.destroy');
    Route::post('/bed2-plans/overall-comment/{year}', [Bed2PlanController::class, 'saveOverallComment'])->name('bed2-plans.overall-comment.store')->whereNumber('year');
    Route::delete('/bed2-plans/overall-comment/{year}', [Bed2PlanController::class, 'deleteOverallComment'])->name('bed2-plans.overall-comment.destroy')->whereNumber('year');
    Route::get('/bed2-plans/export/print', [Bed2PlanController::class, 'printDocument'])->name('bed2-plans.export.print');
    Route::get('/bed2-plans/export/csv', [Bed2PlanController::class, 'exportCsv'])->name('bed2-plans.export.csv');
    Route::get('/bed2-plans/export/xlsx', [Bed2PlanController::class, 'exportXlsx'])->name('bed2-plans.export.xlsx');
    Route::get('/bed2-plans/import/template', [Bed2PlanController::class, 'downloadImportTemplate'])->name('bed2-plans.import.template');
    Route::get('/bed2-plans/import/template/xlsx', [Bed2PlanController::class, 'downloadImportTemplateXlsx'])->name('bed2-plans.import.template.xlsx');
    Route::post('/bed2-plans/import/parse', [Bed2PlanController::class, 'parseImportCsv'])->name('bed2-plans.import.parse');
    Route::get('/bed2-plans/amendments', [Bed2PlanAmendmentController::class, 'index'])->name('bed2-plans.amendments.index');
    Route::post('/bed2-plans/{bed2Plan}/amendments', [Bed2PlanAmendmentController::class, 'store'])->name('bed2-plans.amendments.store');
    Route::post('/bed2-plans/amendments/{amendment}/endorse', [Bed2PlanAmendmentController::class, 'endorse'])->name('bed2-plans.amendments.endorse');
    Route::post('/bed2-plans/amendments/{amendment}/approve', [Bed2PlanAmendmentController::class, 'approve'])->name('bed2-plans.amendments.approve');
    Route::post('/bed2-plans/amendments/{amendment}/reject', [Bed2PlanAmendmentController::class, 'reject'])->name('bed2-plans.amendments.reject');
    Route::resource('bed2-plans', Bed2PlanController::class)->parameters(['bed2-plans' => 'bed2Plan']);
    Route::post('/api/quick-pap', [PAPController::class, 'quickStore'])->name('paps.quick-store');
    Route::post('/api/quick-indicator', [PerformanceIndicatorController::class, 'quickStore'])->name('indicators.quick-store');
    Route::get('/monthly-reports', [MonthlyReportController::class, 'index'])->name('monthly-reports.index');
    Route::post('/monthly-reports/save', [MonthlyReportController::class, 'save'])->name('monthly-reports.save');
    Route::post('/monthly-reports/head-approve', [MonthlyReportController::class, 'headApprove'])->name('monthly-reports.head-approve');
    Route::post('/monthly-reports/batch-head-approve', [MonthlyReportController::class, 'batchHeadApprove'])->name('monthly-reports.batch-head-approve');
    Route::post('/monthly-reports/evaluate', [MonthlyReportController::class, 'evaluate'])->name('monthly-reports.evaluate');
    Route::post('/monthly-reports/batch-evaluate', [MonthlyReportController::class, 'batchEvaluate'])->name('monthly-reports.batch-evaluate');
    Route::post('/monthly-reports/return', [MonthlyReportController::class, 'returnReport'])->name('monthly-reports.return');
    Route::get('/monthly-reports/export/print', [MonthlyReportController::class, 'printDocument'])->name('monthly-reports.export.print');
    Route::get('/monthly-reports/export/csv', [MonthlyReportController::class, 'exportCsv'])->name('monthly-reports.export.csv');
    Route::get('/monthly-reports/export/xlsx', [MonthlyReportController::class, 'exportXlsx'])->name('monthly-reports.export.xlsx');
    Route::get('/monthly-reports/export/evidence-pack', [MonthlyReportController::class, 'exportEvidencePack'])->name('monthly-reports.export.evidence-pack');
    Route::post('/monthly-reports/mov/upload', [MonthlyReportController::class, 'uploadMov'])->name('monthly-reports.mov.store');
    Route::get('/monthly-reports/mov/{mov}/preview', [MonthlyReportController::class, 'previewMov'])->name('monthly-reports.mov.preview');
    Route::get('/monthly-reports/mov/{mov}/download', [MonthlyReportController::class, 'downloadMov'])->name('monthly-reports.mov.download');
    Route::delete('/monthly-reports/mov/{mov}', [MonthlyReportController::class, 'deleteMov'])->name('monthly-reports.mov.destroy');
    Route::get('/quarterly-reports', [QuarterlyReportController::class, 'index'])->name('quarterly-reports.index');
    Route::get('/quarterly-reports/export/print', [QuarterlyReportController::class, 'printDocument'])->name('quarterly-reports.export.print');
    Route::get('/quarterly-reports/export/csv', [QuarterlyReportController::class, 'exportCsv'])->name('quarterly-reports.export.csv');
    Route::get('/quarterly-reports/export/xlsx', [QuarterlyReportController::class, 'exportXlsx'])->name('quarterly-reports.export.xlsx');
    Route::get('/quarterly-reports/export/evidence-pack', [QuarterlyReportController::class, 'exportEvidencePack'])->name('quarterly-reports.export.evidence-pack');
    Route::get('/unlock-requests', [UnlockRequestController::class, 'index'])->name('unlock-requests.index');
    Route::post('/unlock-requests', [UnlockRequestController::class, 'store'])->name('unlock-requests.store');
    Route::post('/unlock-requests/{unlockRequest}/approve', [UnlockRequestController::class, 'approve'])->name('unlock-requests.approve');
    Route::post('/unlock-requests/{unlockRequest}/reject', [UnlockRequestController::class, 'reject'])->name('unlock-requests.reject');
    Route::post('/unlock-requests/{unlockRequest}/revoke', [UnlockRequestController::class, 'revoke'])->name('unlock-requests.revoke');
    // 1. PMO GOVERNANCE & ADMINISTRATION Routes (Superadmin, Admin, and PMO Evaluators)
    Route::middleware(['role:superadmin|admin|evaluator'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');
        // User Management Module
        Route::post('users/bulk', [UserController::class, 'bulkAction'])->name('users.bulk');
        Route::resource('users', UserController::class)->except(['show']);
        Route::patch('users/{user}/toggle', [UserController::class, 'toggleStatus'])->name('users.toggle');
        Route::post('users/{user}/approve', [UserController::class, 'approve'])->name('users.approve');
        Route::post('users/{user}/reject', [UserController::class, 'reject'])->name('users.reject');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');

        // Reporting Periods & Cycle Rules Module
        Route::resource('reporting-periods', ReportingPeriodController::class);
        Route::patch('reporting-periods/{reportingPeriod}/toggle-active', [ReportingPeriodController::class, 'toggleActive'])->name('reporting-periods.toggle-active');
        Route::post('reporting-periods/{reportingPeriod}/notify', [ReportingPeriodController::class, 'notifyDivisions'])->name('reporting-periods.notify');
        Route::resource('ou-highlights', OuHighlightController::class)->except(['show', 'create', 'edit']);
        Route::patch('ou-highlights/{ouHighlight}/toggle-publish', [OuHighlightController::class, 'togglePublish'])->name('ou-highlights.toggle-publish');
        Route::resource('operating-units', OperatingUnitController::class)->except(['show']);
        Route::patch('operating-units/{operatingUnit}/toggle-status', [OperatingUnitController::class, 'toggleStatus'])->name('operating-units.toggle-status');

        // Funding Sources Module
        Route::resource('fund-sources', FundSourceController::class)->except(['show', 'create', 'edit']);
        Route::patch('fund-sources/{fundSource}/toggle-status', [FundSourceController::class, 'toggleStatus'])->name('fund-sources.toggle-status');

        // Programs / PAPs & Indicators Module
        Route::resource('paps', PAPController::class)->except(['show']);
        Route::patch('paps/{pap}/toggle-status', [PAPController::class, 'toggleStatus'])->name('paps.toggle-status');
        Route::post('paps/{pap}/indicators', [PerformanceIndicatorController::class, 'store'])->name('paps.indicators.store');
        Route::put('indicators/{indicator}', [PerformanceIndicatorController::class, 'update'])->name('indicators.update');
        Route::patch('indicators/{indicator}/toggle-status', [PerformanceIndicatorController::class, 'toggleStatus'])->name('indicators.toggle-status');
        Route::delete('indicators/{indicator}', [PerformanceIndicatorController::class, 'destroy'])->name('indicators.destroy');

        // Dynamic Roles & Permissions Matrix
        Route::get('/roles-permissions', [RolePermissionController::class, 'index'])->name('roles-permissions.index');
        Route::post('/roles-permissions/toggle', [RolePermissionController::class, 'toggle'])->name('roles-permissions.toggle');
        Route::post('/roles-permissions/permissions', [RolePermissionController::class, 'storePermission'])->name('roles-permissions.permissions.store');
        Route::post('/roles-permissions/roles', [RolePermissionController::class, 'storeRole'])->name('roles-permissions.roles.store');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/audit-logs/export/csv', [AuditLogController::class, 'exportCsv'])->name('audit-logs.export.csv');
        Route::get('/audit-logs/export/xlsx', [AuditLogController::class, 'exportXlsx'])->name('audit-logs.export.xlsx');

        Route::middleware(['role:superadmin|admin'])->group(function () {
            Route::get('/system-health', [SystemHealthController::class, 'index'])->name('system-health.index');
            Route::post('/system-health/sync-periods', [SystemHealthController::class, 'syncPeriods'])->name('system-health.sync-periods');
            Route::post('/system-health/send-reminders', [SystemHealthController::class, 'sendReminders'])->name('system-health.send-reminders');
            Route::post('/system-health/backup', [SystemHealthController::class, 'createBackup'])->name('system-health.backup');
            Route::get('/system-health/backups/{filename}', [SystemHealthController::class, 'downloadBackup'])->name('system-health.backups.download');
            Route::post('/system-health/retry-failed-jobs', [SystemHealthController::class, 'retryFailedJobs'])->name('system-health.retry-failed-jobs');
            Route::delete('/system-health/failed-jobs', [SystemHealthController::class, 'flushFailedJobs'])->name('system-health.flush-failed-jobs');
        });
    });
    // 2. EVALUATOR (PMO) Routes
    Route::middleware(['role:evaluator'])->prefix('evaluator')->name('evaluator.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'evaluator'])->name('dashboard');
    });
    // 3. OU HEAD / DIVISION CHIEF Routes
    Route::middleware(['role:ou-head'])->prefix('head')->name('head.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'head'])->name('dashboard');
        Route::get('/for-review', [HeadReviewController::class, 'index'])->name('reviews.index');
        Route::get('/for-review/bed2/{year}', [HeadReviewController::class, 'show'])->name('reviews.show')->whereNumber('year');
        Route::post('/for-review/plans/{bed2Plan}/comments', [HeadReviewController::class, 'saveComment'])->name('reviews.comments.store');
        Route::delete('/for-review/plans/{bed2Plan}/comments/{cellKey}', [HeadReviewController::class, 'deleteComment'])->name('reviews.comments.destroy');
        Route::post('/for-review/bed2/{year}/overall-comment', [HeadReviewController::class, 'saveOverallComment'])->name('reviews.overall-comment.store')->whereNumber('year');
        Route::delete('/for-review/bed2/{year}/overall-comment', [HeadReviewController::class, 'deleteOverallComment'])->name('reviews.overall-comment.destroy')->whereNumber('year');
    });
    // 4. ENCODER Routes
    Route::middleware(['role:encoder'])->prefix('encoder')->name('encoder.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'encoder'])->name('dashboard');
    });
    // 5. HIGHER-UP / EXECUTIVE Routes
    Route::middleware(['role:higher-up'])->prefix('executive')->name('executive.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'executive'])->name('dashboard');
    });
    // Printable A4 ManCom Executive Briefing (shared across Executive, PMO Evaluators, Admins, Superadmins)
    Route::middleware(['role:superadmin|admin|evaluator|higher-up'])->group(function () {
        Route::get('/executive/briefing/print', [DashboardController::class, 'printExecutiveBriefing'])->name('executive.briefing.print');
    });
});
