<?php

namespace App\Http\Controllers;

use App\Mail\WorkflowAlertMail;
use App\Mail\WorkflowNotifier;
use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MeansOfVerification;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\Permission;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MonthlyReportController extends Controller
{
    private const MONTHS = [
        1 => 'January',
        2 => 'February',
        3 => 'March',
        4 => 'April',
        5 => 'May',
        6 => 'June',
        7 => 'July',
        8 => 'August',
        9 => 'September',
        10 => 'October',
        11 => 'November',
        12 => 'December',
    ];

    /**
     * Display the Monthly Physical Accomplishment encoding & review sheet.
     */
    public function index(Request $request): View
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $canViewReports = $this->hasReportPermission($currentUser, 'reports.view', ['admin', 'evaluator', 'higher-up', 'ou-head', 'encoder'])
            || $this->hasReportPermission($currentUser, 'reports.create', ['admin', 'encoder']);

        if (! $canViewReports) {
            abort(403, 'Unauthorized to view monthly accomplishment reports.');
        }

        $isPmoOrExec = $this->canAccessAllUnitsForReports($currentUser);

        ReportingPeriod::syncWindowStatuses();

        $activePeriod = ReportingPeriod::where('is_active', true)
            ->where('status', 'open')
            ->first()
            ?? ReportingPeriod::where('status', 'open')
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->first();

        $year = $request->filled('year')
            ? (int) $request->input('year')
            : ($activePeriod?->year ?? (int) date('Y'));
        $month = $request->filled('month')
            ? max(1, min(12, (int) $request->input('month')))
            : ($activePeriod?->month ?? (int) date('n'));

        $operatingUnits = OperatingUnit::coveredForReporting()
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        if ($isPmoOrExec) {
            $requestedOuId = $request->filled('operating_unit_id') ? (int) $request->input('operating_unit_id') : null;
            if ($requestedOuId && $operatingUnits->contains('id', $requestedOuId)) {
                $selectedOuId = $requestedOuId;
            } else {
                $ouWithApproved = Bed2Plan::where('year', $year)
                    ->where('status', 'approved')
                    ->value('operating_unit_id');
                $selectedOuId = $ouWithApproved ?: $operatingUnits->first()?->id;
            }
        } else {
            $selectedOuId = $currentUser->operating_unit_id;
        }

        $selectedOu = $selectedOuId ? OperatingUnit::find($selectedOuId) : null;

        FundSource::defaultId();
        $approvedFundSourceIds = $selectedOuId
            ? Bed2Plan::where('operating_unit_id', $selectedOuId)
                ->where('year', $year)
                ->where('status', 'approved')
                ->select('fund_source_id')
                ->distinct()
                ->pluck('fund_source_id')
                ->filter()
                ->values()
            : collect();

        $fundSources = $approvedFundSourceIds->isNotEmpty()
            ? FundSource::whereIn('id', $approvedFundSourceIds)
                ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
                ->orderBy('code')
                ->get()
            : FundSource::where('is_active', true)
                ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
                ->orderBy('code')
                ->get();

        $requestedFundSourceId = $request->filled('fund_source_id') ? (int) $request->input('fund_source_id') : null;
        $selectedFundSource = ($requestedFundSourceId && $fundSources->contains('id', $requestedFundSourceId))
            ? $fundSources->firstWhere('id', $requestedFundSourceId)
            : ($fundSources->first() ?? FundSource::find(FundSource::defaultId()));
        $selectedFundSourceId = (int) ($selectedFundSource?->id ?? FundSource::defaultId());

        $reportingPeriodsByMonth = ReportingPeriod::where('year', $year)
            ->get()
            ->keyBy('month');
        $reportingPeriod = $reportingPeriodsByMonth->get($month);
        $isPeriodOpen = $reportingPeriod !== null && $reportingPeriod->isCurrentlyOpen();

        $approvedPlans = $selectedOuId
            ? Bed2Plan::with(['pap', 'performanceIndicator', 'fundSource'])
                ->where('operating_unit_id', $selectedOuId)
                ->where('year', $year)
                ->where('fund_source_id', $selectedFundSourceId)
                ->where('status', 'approved')
                ->orderBy('pap_id')
                ->orderBy('id')
                ->get()
            : collect();

        $monthlyReport = ($selectedOuId)
            ? MonthlyReport::with(['fundSource', 'items.meansOfVerification', 'submittedBy', 'headApprovedBy', 'evaluatedBy'])
                ->where('operating_unit_id', $selectedOuId)
                ->where('year', $year)
                ->where('month', $month)
                ->where('fund_source_id', $selectedFundSourceId)
                ->first()
            : null;

        $reportItemsByPlan = $monthlyReport
            ? $monthlyReport->items->keyBy('bed2_plan_id')
            : collect();

        $otherMonthsActuals = $this->getOtherMonthsActuals($approvedPlans->pluck('id'), $year, $month);

        $hasActiveUnlock = $this->hasActiveUnlock($monthlyReport);
        $reportStatus = $monthlyReport?->status ?? 'draft';
        $canCreateReport = ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.create', ['admin', 'encoder']);
        $canEditReport = ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.edit', ['admin', 'encoder']);
        $canSubmitReport = ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.submit', ['admin', 'encoder']);
        $canUploadMov = ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.upload_mov', ['admin', 'encoder']);
        $canDeleteMov = ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.delete_mov', ['admin', 'encoder']);

        $canSaveDraft = ($monthlyReport ? $canEditReport : $canCreateReport)
            && $selectedOuId !== null
            && $approvedPlans->isNotEmpty()
            && ($isPeriodOpen || $hasActiveUnlock)
            && in_array($reportStatus, ['draft', 'returned'], true);
        $canSubmitToChief = $canSubmitReport
            && $selectedOuId !== null
            && $approvedPlans->isNotEmpty()
            && ($isPeriodOpen || $hasActiveUnlock)
            && in_array($reportStatus, ['draft', 'returned'], true);
        $canEncode = $canSaveDraft || $canSubmitToChief || $canUploadMov || $canDeleteMov;

        $availableYears = collect([
            ...Bed2Plan::select('year')->distinct()->pluck('year')->map(fn (mixed $y): int => (int) $y)->all(),
            ...ReportingPeriod::select('year')->distinct()->pluck('year')->map(fn (mixed $y): int => (int) $y)->all(),
            (int) date('Y'),
            $year,
        ])->unique()->sortDesc()->values()->all();

        $months = self::MONTHS;
        $isHead = $this->hasReportPermission($currentUser, 'reports.head_endorse', ['admin', 'ou-head']);
        $isPmoReviewer = $this->hasReportPermission($currentUser, 'reports.evaluate', ['admin', 'evaluator']);
        $canReturnReport = $this->hasReportPermission($currentUser, 'reports.return', ['admin', 'evaluator', 'ou-head']);

        return view('monthly-reports.index', compact(
            'months',
            'year',
            'month',
            'availableYears',
            'operatingUnits',
            'selectedOu',
            'selectedOuId',
            'fundSources',
            'selectedFundSource',
            'selectedFundSourceId',
            'reportingPeriodsByMonth',
            'reportingPeriod',
            'isPeriodOpen',
            'hasActiveUnlock',
            'approvedPlans',
            'monthlyReport',
            'reportItemsByPlan',
            'otherMonthsActuals',
            'reportStatus',
            'canEncode',
            'canSaveDraft',
            'canSubmitToChief',
            'canUploadMov',
            'canDeleteMov',
            'isPmoOrExec',
            'isHead',
            'isPmoReviewer',
            'canReturnReport',
        ));
    }

    /**
     * Save draft or submit monthly accomplishment report with strict RCA validation.
     */
    public function save(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if ($currentUser->hasRole('higher-up')) {
            abort(403, 'Executives cannot encode monthly accomplishment reports.');
        }
        $isPrivileged = $this->canAccessAllUnitsForReports($currentUser);
        if (! $this->hasReportPermission($currentUser, 'reports.create', ['admin', 'encoder'])
            && ! $this->hasReportPermission($currentUser, 'reports.edit', ['admin', 'encoder'])
            && ! $this->hasReportPermission($currentUser, 'reports.submit', ['admin', 'encoder'])) {
            abort(403, 'Unauthorized to encode monthly accomplishment reports.');
        }

        $validated = $request->validate([
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
            'year' => ['required', 'integer', 'min:2020', 'max:2099'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'action' => ['required', 'in:draft,submit'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.bed2_plan_id' => ['required', 'integer', 'exists:bed2_plans,id'],
            'items.*.actual' => ['nullable', 'numeric', 'min:0'],
            'items.*.root_cause' => ['nullable', 'string', 'max:2000'],
            'items.*.immediate_correction' => ['nullable', 'string', 'max:2000'],
            'items.*.preventative_action' => ['nullable', 'string', 'max:2000'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $action = $validated['action'];
        $fundSourceId = FundSource::resolveId(! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null);

        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id']))
            ? (int) $validated['operating_unit_id']
            : (int) $currentUser->operating_unit_id;

        if (! $ouId) {
            return back()->with('error', 'Operating unit is required to save monthly accomplishments.');
        }
        if (! $isPrivileged && (int) $currentUser->operating_unit_id !== $ouId) {
            abort(403, 'You may only encode monthly accomplishments for your own Operating Unit.');
        }

        ReportingPeriod::syncWindowStatuses();

        $reportingPeriod = ReportingPeriod::where('year', $year)
            ->where('month', $month)
            ->first();

        $existingReport = MonthlyReport::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('fund_source_id', $fundSourceId)
            ->first();

        if ($action === 'submit') {
            if (! $this->hasReportPermission($currentUser, 'reports.submit', ['admin', 'encoder'])) {
                abort(403, 'Unauthorized to submit monthly accomplishment reports.');
            }
        } elseif ($existingReport) {
            if (! $this->hasReportPermission($currentUser, 'reports.edit', ['admin', 'encoder'])) {
                abort(403, 'Unauthorized to edit monthly accomplishment entries.');
            }
        } elseif (! $this->hasReportPermission($currentUser, 'reports.create', ['admin', 'encoder'])) {
            abort(403, 'Unauthorized to create monthly accomplishment reports.');
        }

        $isPeriodOpen = $reportingPeriod !== null && $reportingPeriod->isCurrentlyOpen();
        $hasActiveUnlock = $this->hasActiveUnlock($existingReport);

        if (! $isPeriodOpen && ! $hasActiveUnlock) {
            $monthName = self::MONTHS[$month] ?? "Month {$month}";
            $lockReason = $this->describePeriodLockReason($reportingPeriod, $monthName, $year);

            return back()->withInput()->with('error', $lockReason);
        }

        if ($existingReport && ! in_array($existingReport->status, ['draft', 'returned'], true)) {
            return back()->with('error', 'Only draft or returned monthly reports can be edited.');
        }

        $approvedPlans = Bed2Plan::with('performanceIndicator')
            ->where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->where('fund_source_id', $fundSourceId)
            ->where('status', 'approved')
            ->get()
            ->keyBy('id');

        if ($approvedPlans->isEmpty()) {
            return back()->with('error', 'No approved BED-2 baseline plans exist for this operating unit and fiscal year.');
        }

        $otherMonthsActuals = $this->getOtherMonthsActuals($approvedPlans->keys(), $year, $month);
        $submittedItems = collect($validated['items'])->keyBy(fn (array $row): int => (int) $row['bed2_plan_id']);

        $rcaErrors = [];
        $missingActualIndicators = [];
        $preparedItems = [];

        foreach ($approvedPlans as $planId => $plan) {
            $rowInput = $submittedItems->get($planId, []);
            $rawActual = $rowInput['actual'] ?? null;

            if ($action === 'submit' && ($rawActual === null || $rawActual === '')) {
                $missingActualIndicators[] = $plan->performanceIndicator?->name ?? "Indicator #{$planId}";
            }

            $monthlyActual = $rawActual !== null && $rawActual !== '' ? (float) $rawActual : 0.0;
            $monthlyTarget = (float) $plan->{"m{$month}_target"};
            $annualTarget = (float) $plan->annual_target;
            $isMaintained = $plan->isMaintainedTarget();
            $annualActual = $isMaintained
                ? $monthlyActual
                : (((float) ($otherMonthsActuals[$planId] ?? 0)) + $monthlyActual);

            $rootCause = trim((string) ($rowInput['root_cause'] ?? ''));
            $correction = trim((string) ($rowInput['immediate_correction'] ?? ''));
            $correctiveAction = trim((string) ($rowInput['preventative_action'] ?? ''));

            $needsRca = self::requiresRootCauseAnalysis($monthlyTarget, $monthlyActual, $annualTarget, $annualActual, $isMaintained);

            if ($action === 'submit' && $needsRca && ($rootCause === '' || $correction === '' || $correctiveAction === '')) {
                $rcaErrors[] = $plan->performanceIndicator?->name ?? "Indicator #{$planId}";
            }

            $variance = round($monthlyActual - $monthlyTarget, 2);
            if ($monthlyTarget > 0) {
                $pct = ($monthlyActual / $monthlyTarget) * 100;
                $slippageRate = round(max(0.0, 100.0 - $pct), 2);
            } else {
                $pct = 100.0;
                $slippageRate = 0.0;
            }

            $itemStatus = match (true) {
                ! $needsRca || $pct >= 100.0 => 'on_track',
                $pct >= 80.0 => 'caution',
                default => 'critical_slippage',
            };

            $preparedItems[] = [
                'bed2_plan_id' => $plan->id,
                'performance_indicator_id' => $plan->performance_indicator_id,
                'target' => $monthlyTarget,
                'actual' => $monthlyActual,
                'variance' => $variance,
                'slippage_rate' => $slippageRate,
                'status' => $itemStatus,
                'root_cause' => $rootCause !== '' ? $rootCause : null,
                'immediate_correction' => $correction !== '' ? $correction : null,
                'preventative_action' => $correctiveAction !== '' ? $correctiveAction : null,
            ];
        }

        if ($action === 'submit' && ! empty($missingActualIndicators)) {
            return back()->withInput()->with(
                'error',
                'Please enter monthly accomplishments for all indicators before submitting: '.implode(', ', array_slice($missingActualIndicators, 0, 3)).'.'
            );
        }

        if ($action === 'submit' && ! empty($rcaErrors)) {
            $list = implode(', ', array_slice($rcaErrors, 0, 3));
            $suffix = count($rcaErrors) > 3 ? ' and '.(count($rcaErrors) - 3).' more' : '';

            return back()->withInput()->with(
                'error',
                "Cannot submit: Monthly accomplishment is below 100% and annual target is not yet met. Please fill all 3 Root Cause Analysis fields (Root Cause, Correction, Corrective Action) for: {$list}{$suffix}."
            );
        }

        $report = DB::transaction(function () use ($existingReport, $ouId, $fundSourceId, $reportingPeriod, $year, $month, $action, $currentUser, $preparedItems): MonthlyReport {
            $payload = [
                'reporting_period_id' => $reportingPeriod?->id,
                'fund_source_id' => $fundSourceId,
                'year' => $year,
                'month' => $month,
                'status' => $action === 'submit' ? 'submitted' : 'draft',
            ];

            if ($action === 'submit') {
                $payload['submitted_by'] = $currentUser->id;
                $payload['submitted_at'] = now();
                $payload['remarks'] = null;
            }

            if ($existingReport) {
                $existingReport->update($payload);
                $report = $existingReport;
            } else {
                $report = MonthlyReport::create(array_merge([
                    'operating_unit_id' => $ouId,
                ], $payload));
            }

            foreach ($preparedItems as $itemData) {
                MonthlyReportItem::updateOrCreate(
                    [
                        'monthly_report_id' => $report->id,
                        'performance_indicator_id' => $itemData['performance_indicator_id'],
                    ],
                    $itemData
                );
            }

            return $report;
        });

        try {
            AuditLog::record(
                action: $action === 'submit' ? 'monthly_report.submitted' : 'monthly_report.saved_draft',
                auditable: $report,
                newValues: ['year' => $year, 'month' => $month, 'status' => $report->status, 'items' => count($preparedItems)],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        if ($action === 'submit') {
            $this->notifyMonthlyWorkflowEvent('submitted', $report, $currentUser);
        }

        $monthName = self::MONTHS[$month] ?? "Month {$month}";
        $msg = $action === 'submit'
            ? "{$monthName} {$year} Monthly Accomplishment Report submitted to Division Chief for review."
            : "{$monthName} {$year} Monthly Accomplishment draft saved.";

        return redirect()
            ->route('monthly-reports.index', ['year' => $year, 'month' => $month, 'operating_unit_id' => $ouId, 'fund_source_id' => $fundSourceId])
            ->with('status', $msg);
    }

    /**
     * Division Chief endorses a submitted monthly report to PMO.
     */
    public function headApprove(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $this->hasReportPermission($currentUser, 'reports.head_endorse', ['admin', 'ou-head'])) {
            abort(403, 'Only users with Division endorsement authority (reports.head_endorse) may endorse monthly reports.');
        }

        $validated = $request->validate([
            'monthly_report_id' => ['required', 'integer', 'exists:monthly_reports,id'],
        ]);

        $report = MonthlyReport::findOrFail($validated['monthly_report_id']);
        $canManageAnyUnit = $currentUser->hasAnyRole(['superadmin', 'admin']) || $currentUser->can('bed2.manage_all_units');
        if (! $canManageAnyUnit && (int) $report->operating_unit_id !== (int) $currentUser->operating_unit_id) {
            abort(403, 'Unauthorized access to another Operating Unit monthly report.');
        }

        if ($report->status !== 'submitted') {
            return back()->with('error', 'Only submitted monthly reports can be endorsed to PMO.');
        }

        $report->update([
            'status' => 'head_approved',
            'head_approved_by' => $currentUser->id,
            'head_approved_at' => now(),
        ]);

        try {
            AuditLog::record(
                action: 'monthly_report.head_approved',
                auditable: $report,
                newValues: ['status' => 'head_approved'],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyMonthlyWorkflowEvent('head_approved', $report, $currentUser);

        return back()->with('status', 'Monthly Accomplishment Report endorsed to PMO for evaluation.');
    }

    /**
     * PMO Evaluator validates and locks a monthly accomplishment report.
     */
    public function evaluate(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $this->hasReportPermission($currentUser, 'reports.evaluate', ['admin', 'evaluator'])) {
            abort(403, 'Only authorized PMO Evaluators (reports.evaluate) may certify monthly reports.');
        }

        $validated = $request->validate([
            'monthly_report_id' => ['required', 'integer', 'exists:monthly_reports,id'],
        ]);

        $report = MonthlyReport::findOrFail($validated['monthly_report_id']);
        if (! in_array($report->status, ['head_approved', 'submitted'], true)) {
            return back()->with('error', 'Monthly report is not ready for PMO validation.');
        }

        $report->update([
            'status' => 'evaluated',
            'evaluated_by' => $currentUser->id,
            'evaluated_at' => now(),
        ]);

        try {
            AuditLog::record(
                action: 'monthly_report.evaluated',
                auditable: $report,
                newValues: ['status' => 'evaluated'],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyMonthlyWorkflowEvent('evaluated', $report, $currentUser);

        return back()->with('status', 'Monthly Accomplishment Report validated and locked by PMO.');
    }

    /**
     * Return a monthly accomplishment report to the encoder for revision.
     */
    public function returnReport(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $this->hasReportPermission($currentUser, 'reports.return', ['admin', 'evaluator', 'ou-head'])) {
            abort(403, 'Unauthorized to return monthly reports.');
        }

        $isPmo = $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator'])
            || $this->hasReportPermission($currentUser, 'reports.evaluate', ['admin', 'evaluator'])
            || $currentUser->can('bed2.manage_all_units');

        $validated = $request->validate([
            'monthly_report_id' => ['required', 'integer', 'exists:monthly_reports,id'],
            'remarks' => ['required', 'string', 'max:1000'],
        ]);

        $report = MonthlyReport::findOrFail($validated['monthly_report_id']);
        if (! $isPmo && (int) $report->operating_unit_id !== (int) $currentUser->operating_unit_id) {
            abort(403, 'Unauthorized access to another Operating Unit monthly report.');
        }

        if (! in_array($report->status, ['submitted', 'head_approved'], true)) {
            return back()->with('error', 'Only submitted or endorsed monthly reports can be returned for revision.');
        }

        $stage = $isPmo ? 'PMO' : 'Division Chief';
        $report->update([
            'status' => 'returned',
            'remarks' => "Returned by {$stage}: ".trim($validated['remarks']),
        ]);

        try {
            AuditLog::record(
                action: 'monthly_report.returned',
                auditable: $report,
                newValues: ['status' => 'returned', 'remarks' => $report->remarks],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyMonthlyWorkflowEvent('returned', $report, $currentUser, $stage, trim($validated['remarks']));

        return back()->with('status', 'Monthly Accomplishment Report returned to Encoder for revision.');
    }

    /**
     * Upload a Means of Verification (MOV) file onto a monthly indicator row.
     */
    public function uploadMov(Request $request): JsonResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if ($currentUser->hasRole('higher-up')) {
            abort(403, 'Executives cannot upload MOV files.');
        }

        if (! $this->hasReportPermission($currentUser, 'reports.upload_mov', ['admin', 'encoder'])) {
            abort(403, 'Unauthorized to upload MOV files (requires reports.upload_mov).');
        }

        $isPrivileged = $this->canAccessAllUnitsForReports($currentUser);

        $validated = $request->validate([
            'bed2_plan_id' => ['required', 'integer', 'exists:bed2_plans,id'],
            'year' => ['required', 'integer', 'min:2020', 'max:2099'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'file' => ['required', 'file', 'extensions:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv', 'max:10240'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $plan = Bed2Plan::findOrFail((int) $validated['bed2_plan_id']);
        if (! $isPrivileged && (int) $plan->operating_unit_id !== (int) $currentUser->operating_unit_id) {
            abort(403, 'Unauthorized to upload MOV files for another Operating Unit.');
        }
        if ($plan->status !== 'approved') {
            return response()->json(['success' => false, 'message' => 'Only approved BED-2 plans support MOV uploads.'], 422);
        }

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $ouId = (int) $plan->operating_unit_id;
        $fundSourceId = FundSource::resolveId($plan->fund_source_id);

        ReportingPeriod::syncWindowStatuses();

        $reportingPeriod = ReportingPeriod::where('year', $year)->where('month', $month)->first();
        $existingReport = MonthlyReport::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('fund_source_id', $fundSourceId)
            ->first();

        $isPeriodOpen = $reportingPeriod !== null && $reportingPeriod->isCurrentlyOpen();
        $hasActiveUnlock = $this->hasActiveUnlock($existingReport);
        if (! $isPeriodOpen && ! $hasActiveUnlock) {
            $monthName = self::MONTHS[$month] ?? "Month {$month}";

            return response()->json(['success' => false, 'message' => $this->describePeriodLockReason($reportingPeriod, $monthName, $year)], 422);
        }
        if ($existingReport && ! in_array($existingReport->status, ['draft', 'returned'], true)) {
            return response()->json(['success' => false, 'message' => 'Submitted or validated reports cannot accept new MOV uploads.'], 422);
        }
        if (! $reportingPeriod) {
            return response()->json(['success' => false, 'message' => 'Reporting period record is missing for this month.'], 422);
        }

        $report = $existingReport ?? MonthlyReport::create([
            'operating_unit_id' => $ouId,
            'reporting_period_id' => $reportingPeriod->id,
            'fund_source_id' => $fundSourceId,
            'year' => $year,
            'month' => $month,
            'status' => 'draft',
        ]);

        $monthlyTarget = (float) $plan->{"m{$month}_target"};
        $item = MonthlyReportItem::firstOrCreate(
            [
                'monthly_report_id' => $report->id,
                'performance_indicator_id' => $plan->performance_indicator_id,
            ],
            [
                'bed2_plan_id' => $plan->id,
                'target' => $monthlyTarget,
                'actual' => 0,
                'variance' => 0 - $monthlyTarget,
                'slippage_rate' => $monthlyTarget > 0 ? 100.0 : 0.0,
                'status' => $monthlyTarget > 0 ? 'critical_slippage' : 'on_track',
            ]
        );

        $file = $request->file('file');
        $relativeDir = "mov/{$year}/{$month}/unit-{$ouId}";
        $destinationDir = storage_path('app/'.$relativeDir);
        File::ensureDirectoryExists($destinationDir, 0755, true);

        $extension = strtolower((string) $file->getClientOriginalExtension());
        $safeBase = Str::slug(pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'evidence';
        $storedFilename = $safeBase.'-'.Str::random(10).($extension !== '' ? '.'.$extension : '');
        $relativePath = "{$relativeDir}/{$storedFilename}";
        copy($file->getRealPath(), storage_path('app/'.$relativePath));

        $mov = MeansOfVerification::create([
            'monthly_report_item_id' => $item->id,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $relativePath,
            'file_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize(),
            'uploaded_by' => $currentUser->id,
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
        ]);

        return response()->json([
            'success' => true,
            'mov' => [
                'id' => $mov->id,
                'file_name' => $mov->file_name,
                'size_kb' => max(1, (int) ceil(($mov->file_size ?? 0) / 1024)),
                'download_url' => route('monthly-reports.mov.download', $mov),
                'delete_url' => route('monthly-reports.mov.destroy', $mov),
            ],
        ]);
    }

    /**
     * Download an attached Means of Verification (MOV) file.
     */
    public function downloadMov(MeansOfVerification $mov): StreamedResponse
    {
        $mov->loadMissing('monthlyReportItem.monthlyReport');
        $report = $mov->monthlyReportItem?->monthlyReport;
        if (! $report) {
            abort(404);
        }

        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $this->hasReportPermission($currentUser, 'reports.view', ['admin', 'evaluator', 'higher-up', 'ou-head', 'encoder'])) {
            abort(403, 'Unauthorized to download MOV files.');
        }

        $canViewAll = $this->canAccessAllUnitsForReports($currentUser);

        if (! $canViewAll && (int) $currentUser->operating_unit_id !== (int) $report->operating_unit_id) {
            abort(403, 'Unauthorized to download MOV files for another Operating Unit.');
        }

        $absolutePath = storage_path('app/'.$mov->file_path);
        if (! is_file($absolutePath)) {
            abort(404, 'MOV file not found on storage.');
        }

        $headers = [];
        if ($mov->file_type) {
            $headers['Content-Type'] = $mov->file_type;
        }

        return response()->streamDownload(function () use ($absolutePath): void {
            $stream = fopen($absolutePath, 'rb');
            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }
        }, $mov->file_name, $headers);
    }

    /**
     * Delete an attached MOV file while the monthly report is editable.
     */
    public function deleteMov(MeansOfVerification $mov): JsonResponse
    {
        $mov->loadMissing('monthlyReportItem.monthlyReport.reportingPeriod');
        $report = $mov->monthlyReportItem?->monthlyReport;
        if (! $report) {
            return response()->json(['success' => false, 'message' => 'Report record not found.'], 404);
        }

        /** @var User $currentUser */
        $currentUser = Auth::user();
        if ($currentUser->hasRole('higher-up')) {
            abort(403, 'Executives cannot delete MOV files.');
        }

        if (! $this->hasReportPermission($currentUser, 'reports.delete_mov', ['admin', 'encoder'])) {
            abort(403, 'Unauthorized to delete MOV files (requires reports.delete_mov).');
        }

        $isPrivileged = $this->canAccessAllUnitsForReports($currentUser);
        if (! $isPrivileged && (int) $currentUser->operating_unit_id !== (int) $report->operating_unit_id) {
            abort(403, 'Unauthorized to delete MOV files for another Operating Unit.');
        }

        ReportingPeriod::syncWindowStatuses();
        $report->reportingPeriod?->refresh();

        $isPeriodOpen = $report->reportingPeriod !== null && $report->reportingPeriod->isCurrentlyOpen();
        $hasActiveUnlock = $this->hasActiveUnlock($report);
        if (! in_array($report->status, ['draft', 'returned'], true) || (! $isPeriodOpen && ! $hasActiveUnlock)) {
            return response()->json(['success' => false, 'message' => 'MOV files cannot be removed after submission or outside an open window.'], 422);
        }

        $absolutePath = $mov->file_path ? storage_path('app/'.$mov->file_path) : null;
        if ($absolutePath && is_file($absolutePath)) {
            @unlink($absolutePath);
        }
        $mov->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Display the official printable Monthly Physical Accomplishment Report.
     */
    public function printDocument(Request $request): View
    {
        return view('monthly-reports.print', $this->resolveExportContext($request));
    }

    /**
     * Stream a UTF-8 CSV export matching the Monthly Physical Accomplishment worksheet.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $ctx = $this->resolveExportContext($request);
        $year = $ctx['year'];
        $month = $ctx['month'];
        $monthName = $ctx['monthName'];
        $ouCode = $ctx['selectedOu']?->code ?? 'UNIT';
        $fundCode = $ctx['selectedFundSource']?->code ? "-{$ctx['selectedFundSource']->code}" : '';
        $filename = "Monthly-Accomplishment-{$ouCode}{$fundCode}-FY{$year}-M{$month}.csv";

        return response()->streamDownload(function () use ($ctx, $month, $monthName, $year): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Program',
                'Activity',
                'Sub-activity Header',
                'Sub-group',
                'Task / Step',
                'Key Performance Indicator',
                'Annual Target',
                'Annual Accomplishment (YTD)',
                'Annual % Accomp',
                'Annual Variance',
                "{$monthName} {$year} Target",
                "{$monthName} {$year} Accomp",
                "{$monthName} % Accomp",
                "{$monthName} Variance",
                'Root Cause',
                'Correction',
                'Corrective Action',
                'MOV Count',
            ]);

            foreach ($ctx['approvedPlans'] as $plan) {
                $item = $ctx['reportItemsByPlan']->get($plan->id);
                $monthlyTarget = (float) $plan->{"m{$month}_target"};
                $monthlyActual = $item ? (float) $item->actual : 0.0;
                $annualTarget = (float) $plan->annual_target;
                $isMaintained = $plan->isMaintainedTarget();
                $annualActual = $isMaintained
                    ? $monthlyActual
                    : (((float) ($ctx['otherMonthsActuals'][$plan->id] ?? 0.0)) + $monthlyActual);

                $annualPct = $annualTarget > 0 ? round(($annualActual / $annualTarget) * 100, 1).'%' : 'N/A';
                $monthPct = $monthlyTarget > 0 ? round(($monthlyActual / $monthlyTarget) * 100, 1).'%' : 'N/A';
                $needsRca = self::requiresRootCauseAnalysis($monthlyTarget, $monthlyActual, $annualTarget, $annualActual, $isMaintained);

                fputcsv($handle, [
                    $plan->pap?->category ?: $plan->pap?->name,
                    $plan->performanceIndicator?->activity,
                    $plan->performanceIndicator?->sub_program,
                    $plan->performanceIndicator?->sub_group,
                    $plan->performanceIndicator?->sub_activity,
                    $plan->performanceIndicator?->name,
                    number_format($annualTarget, 2, '.', ''),
                    number_format($annualActual, 2, '.', ''),
                    $annualPct,
                    number_format($annualActual - $annualTarget, 2, '.', ''),
                    number_format($monthlyTarget, 2, '.', ''),
                    $item ? number_format($monthlyActual, 2, '.', '') : '0.00',
                    $monthPct,
                    number_format($monthlyActual - $monthlyTarget, 2, '.', ''),
                    $item?->root_cause ?: ($needsRca ? '' : 'GOOD'),
                    $item?->immediate_correction ?: ($needsRca ? '' : 'GOOD'),
                    $item?->preventative_action ?: ($needsRca ? '' : 'GOOD'),
                    $item?->meansOfVerification?->count() ?? 0,
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveExportContext(Request $request): array
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $canViewReports = $this->hasReportPermission($currentUser, 'reports.view', ['admin', 'evaluator', 'higher-up', 'ou-head', 'encoder'])
            || $this->hasReportPermission($currentUser, 'reports.create', ['admin', 'encoder']);

        if (! $canViewReports) {
            abort(403, 'Unauthorized to export monthly accomplishment reports.');
        }

        $isPmoOrExec = $this->canAccessAllUnitsForReports($currentUser);

        $year = (int) $request->input('year', date('Y'));
        $month = max(1, min(12, (int) $request->input('month', date('n'))));
        $ouId = $isPmoOrExec && $request->filled('operating_unit_id')
            ? (int) $request->input('operating_unit_id')
            : (int) $currentUser->operating_unit_id;

        $selectedOu = OperatingUnit::findOrFail($ouId);
        $fundSourceId = $request->filled('fund_source_id')
            ? (int) $request->input('fund_source_id')
            : FundSource::resolveId(
                Bed2Plan::where('operating_unit_id', $ouId)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->value('fund_source_id')
            );
        $selectedFundSource = FundSource::find($fundSourceId);
        $approvedPlans = Bed2Plan::with(['pap', 'performanceIndicator', 'fundSource'])
            ->where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->where('fund_source_id', $fundSourceId)
            ->where('status', 'approved')
            ->orderBy('pap_id')
            ->orderBy('id')
            ->get();

        $monthlyReport = MonthlyReport::with(['fundSource', 'items.meansOfVerification', 'submittedBy', 'headApprovedBy', 'evaluatedBy'])
            ->where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('fund_source_id', $fundSourceId)
            ->first();

        $reportItemsByPlan = $monthlyReport
            ? $monthlyReport->items->keyBy('bed2_plan_id')
            : collect();

        $otherMonthsActuals = $this->getOtherMonthsActuals($approvedPlans->pluck('id'), $year, $month);
        $monthName = self::MONTHS[$month] ?? "Month {$month}";

        return compact(
            'year',
            'month',
            'monthName',
            'selectedOu',
            'selectedFundSource',
            'approvedPlans',
            'monthlyReport',
            'reportItemsByPlan',
            'otherMonthsActuals'
        );
    }

    /**
     * Determine whether all 3 Root Cause Analysis fields are required for an indicator row.
     */
    public static function requiresRootCauseAnalysis(
        float $monthlyTarget,
        float $monthlyActual,
        float $annualTarget,
        float $annualActual,
        bool $isMaintained = false
    ): bool {
        if ($monthlyTarget <= 0.0) {
            return false;
        }

        if (! $isMaintained && $annualTarget > 0.0 && ($annualActual + 0.0001) >= $annualTarget) {
            return false;
        }

        return ($monthlyActual + 0.0001) < $monthlyTarget;
    }

    /**
     * Sum saved actual accomplishments across all other months in the fiscal year per BED-2 plan.
     *
     * @param  Collection<int, int>  $planIds
     * @return Collection<int, float>
     */
    private function getOtherMonthsActuals(Collection $planIds, int $year, int $excludeMonth): Collection
    {
        if ($planIds->isEmpty()) {
            return collect();
        }

        return MonthlyReportItem::query()
            ->join('monthly_reports', 'monthly_reports.id', '=', 'monthly_report_items.monthly_report_id')
            ->whereIn('monthly_report_items.bed2_plan_id', $planIds)
            ->where('monthly_reports.year', $year)
            ->where('monthly_reports.month', '!=', $excludeMonth)
            ->groupBy('monthly_report_items.bed2_plan_id')
            ->selectRaw('monthly_report_items.bed2_plan_id, SUM(monthly_report_items.actual) as total_actual')
            ->pluck('total_actual', 'bed2_plan_id')
            ->map(fn (mixed $val): float => (float) $val);
    }

    private function hasActiveUnlock(?MonthlyReport $report): bool
    {
        if (! $report) {
            return false;
        }

        return UnlockRequest::where('monthly_report_id', $report->id)
            ->where('status', 'approved')
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->exists();
    }

    /**
     * Dispatch email alerts for monthly accomplishment report workflow transitions.
     */
    private function notifyMonthlyWorkflowEvent(
        string $event,
        MonthlyReport $report,
        User $actor,
        ?string $stage = null,
        ?string $remarks = null
    ): void {
        $report->loadMissing(['operatingUnit', 'submittedBy']);
        $unit = $report->operatingUnit;
        if (! $unit) {
            return;
        }

        $unitCode = $unit->code ?? 'OU';
        $unitLabel = "{$unit->name} ({$unitCode})";
        $monthName = self::MONTHS[(int) $report->month] ?? "Month {$report->month}";
        $periodLabel = "{$monthName} {$report->year}";
        $reportUrl = route('monthly-reports.index', [
            'year' => $report->year,
            'month' => $report->month,
            'operating_unit_id' => $unit->id,
        ]);

        $details = [
            'Operating Unit' => $unitLabel,
            'Reporting Month' => $periodLabel,
        ];

        if ($event === 'submitted') {
            $details['Submitted By'] = "{$actor->name} ({$actor->email})";
            WorkflowNotifier::send(
                WorkflowNotifier::divisionChiefEmails($unit),
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Action Required] {$periodLabel} Monthly Report Submitted ({$unitCode})",
                    heading: 'Monthly Accomplishment Report Ready for Chief Review',
                    intro: "{$actor->name} submitted the {$periodLabel} Monthly Physical Accomplishment Report for {$unitLabel} and requires your endorsement before forwarding to PMO.",
                    details: $details,
                    closingText: 'Please review the encoded accomplishments, RCA entries, and attached MOVs in BPI-IPMS.',
                    actionLabel: 'Review & Endorse Monthly Report',
                    actionUrl: $reportUrl,
                    eventKey: 'monthly.submitted'
                )
            );

            return;
        }

        if ($event === 'head_approved') {
            $details['Endorsed By'] = "{$actor->name} ({$actor->email})";
            WorkflowNotifier::send(
                WorkflowNotifier::pmoReviewerEmails(),
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Action Required] {$periodLabel} Monthly Report Endorsed for PMO Validation ({$unitCode})",
                    heading: 'Monthly Accomplishment Report Forwarded to PMO',
                    intro: "The Division Chief of {$unitLabel} has endorsed the {$periodLabel} Monthly Accomplishment Report for final PMO validation.",
                    details: $details,
                    closingText: 'Please validate the accomplishments, RCA narratives, and MOV attachments.',
                    actionLabel: 'Validate Monthly Report',
                    actionUrl: $reportUrl,
                    eventKey: 'monthly.head_approved'
                )
            );

            return;
        }

        if ($event === 'evaluated') {
            $details['Certified By'] = "{$actor->name} ({$actor->email})";
            $recipients = WorkflowNotifier::mergeRecipients(
                WorkflowNotifier::encoderEmails($unit, $report->submittedBy),
                WorkflowNotifier::divisionChiefEmails($unit)
            );
            WorkflowNotifier::send(
                $recipients,
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Validated] {$periodLabel} Monthly Report Certified by PMO ({$unitCode})",
                    heading: 'Monthly Accomplishment Report Certified & Locked',
                    intro: "PMO has validated and officially locked the {$periodLabel} Monthly Accomplishment Report for {$unitLabel}.",
                    details: $details,
                    closingText: 'The report is now archived and reflected in division accomplishment rollups.',
                    actionLabel: 'View Certified Monthly Report',
                    actionUrl: $reportUrl,
                    eventKey: 'monthly.evaluated'
                )
            );

            return;
        }

        if ($event === 'returned') {
            $stageLabel = $stage ?: 'Reviewer';
            $details['Returned By'] = "{$actor->name} ({$stageLabel})";
            if (! empty($remarks)) {
                $details['Revision Remarks'] = $remarks;
            }
            $recipients = WorkflowNotifier::encoderEmails($unit, $report->submittedBy);
            if ($stageLabel === 'PMO') {
                $recipients = WorkflowNotifier::mergeRecipients($recipients, WorkflowNotifier::divisionChiefEmails($unit));
            }
            WorkflowNotifier::send(
                $recipients,
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Revision Required] {$periodLabel} Monthly Report Returned by {$stageLabel} ({$unitCode})",
                    heading: 'Monthly Accomplishment Report Returned for Revision',
                    intro: "The {$periodLabel} Monthly Accomplishment Report for {$unitLabel} was returned by {$stageLabel} for correction.",
                    details: $details,
                    closingText: 'Please update the encoded accomplishments, RCA entries, or MOV attachments and re-submit for review.',
                    actionLabel: 'Revise Monthly Report',
                    actionUrl: $reportUrl,
                    eventKey: 'monthly.returned'
                )
            );
        }
    }

    /**
     * Enforce granular reports.* permissions when seeded, with role fallback when only base roles are seeded.
     *
     * @param  list<string>  $fallbackRoles
     */
    private function hasReportPermission(User $user, string $permission, array $fallbackRoles = []): bool
    {
        if ($user->hasRole('superadmin')) {
            return true;
        }

        if (Permission::query()->where('name', $permission)->exists()) {
            return $user->can($permission);
        }

        return ! empty($fallbackRoles) && $user->hasAnyRole($fallbackRoles);
    }

    /**
     * Determine whether the user can switch across operating units when viewing or certifying monthly reports.
     */
    private function canAccessAllUnitsForReports(User $user): bool
    {
        if ($user->hasAnyRole(['superadmin', 'admin', 'higher-up'])) {
            return true;
        }

        if ($user->hasRole('evaluator') && $this->hasReportPermission($user, 'reports.view', ['evaluator'])) {
            return true;
        }

        return $this->hasReportPermission($user, 'reports.evaluate', ['admin', 'evaluator'])
            || $user->can('bed2.manage_all_units');
    }

    private function describePeriodLockReason(?ReportingPeriod $period, string $monthName, int $year): string
    {
        if (! $period) {
            return "Accomplishment encoding is locked: {$monthName} {$year} does not have an open reporting period.";
        }

        if ($period->window_start && now()->lt($period->window_start)) {
            return "Accomplishment encoding is locked: {$monthName} {$year} opens on {$period->window_start->format('M d, Y g:i A')}.";
        }

        if ($period->window_end && now()->gt($period->window_end)) {
            return "Accomplishment encoding is locked: {$monthName} {$year} submission window closed on {$period->window_end->format('M d, Y g:i A')}. Request an Unlock if revisions are needed.";
        }

        return "Accomplishment encoding is locked: {$monthName} {$year} does not have an open reporting period.";
    }
}
