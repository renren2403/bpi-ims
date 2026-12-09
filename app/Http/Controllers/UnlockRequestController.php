<?php
#UnlockRequestController.php
namespace App\Http\Controllers;

use App\Mail\WorkflowAlertMail;
use App\Mail\WorkflowNotifier;
use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class UnlockRequestController extends Controller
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
     * Display the Unlock Requests inbox & request submission desk.
     */
    public function index(Request $request): View
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $isPmoReviewer = $this->canReviewUnlockRequests($currentUser);
        $isExecutive = $currentUser->hasRole('higher-up');
        $canViewAll = $isPmoReviewer || $isExecutive || $currentUser->can('bed2.manage_all_units');

        if (! $canViewAll
            && ! $currentUser->hasAnyRole(['encoder', 'ou-head'])
            && ! $currentUser->can('unlock_requests.view')
            && ! $currentUser->can('unlock_requests.create')) {
            abort(403, 'Unauthorized to access unlock requests.');
        }

        $statusFilter = $request->input('status', '');
        $ouFilter = $request->filled('operating_unit_id') ? (int) $request->input('operating_unit_id') : null;

        $baseQuery = UnlockRequest::query();
        if (! $canViewAll) {
            $baseQuery->where('operating_unit_id', $currentUser->operating_unit_id);
        } elseif ($ouFilter) {
            $baseQuery->where('operating_unit_id', $ouFilter);
        }

        $metrics = [
            'total' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->where('status', 'pending')->count(),
            'approved' => (clone $baseQuery)->where('status', 'approved')->count(),
            'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
        ];

        $listQuery = (clone $baseQuery)->with([
            'operatingUnit',
            'requestedBy',
            'reviewedBy',
            'monthlyReport.reportingPeriod',
            'monthlyReport.fundSource',
        ]);

        if (in_array($statusFilter, ['pending', 'approved', 'rejected'], true)) {
            $listQuery->where('status', $statusFilter);
        }

        $unlockRequests = $listQuery
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        $operatingUnits = OperatingUnit::coveredForReporting()
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $defaultYear = $request->filled('year') ? (int) $request->input('year') : (int) date('Y');
        $defaultMonth = $request->filled('month') ? max(1, min(12, (int) $request->input('month'))) : (int) date('n');
        $fundSources = FundSource::where('is_active', true)
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
            ->orderBy('code')
            ->get();
        $defaultFundSourceId = $request->filled('fund_source_id')
            ? (int) $request->input('fund_source_id')
            : FundSource::defaultId();
        $canCreateRequest = ! $isExecutive
            && ($currentUser->hasAnyRole(['encoder', 'ou-head', 'superadmin', 'admin', 'evaluator'])
                || $currentUser->can('unlock_requests.create'));

        $months = self::MONTHS;

        return view('unlock-requests.index', compact(
            'unlockRequests',
            'metrics',
            'operatingUnits',
            'fundSources',
            'statusFilter',
            'ouFilter',
            'isPmoReviewer',
            'canViewAll',
            'canCreateRequest',
            'defaultYear',
            'defaultMonth',
            'defaultFundSourceId',
            'months'
        ));
    }

    /**
     * Submit a formal unlock request for a closed/locked Monthly Report period.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if ($currentUser->hasRole('higher-up')) {
            abort(403, 'Executives cannot create unlock requests.');
        }

        $isPrivileged = $this->canReviewUnlockRequests($currentUser) || $currentUser->can('bed2.manage_all_units');
        if (! $isPrivileged
            && ! $currentUser->hasAnyRole(['encoder', 'ou-head'])
            && ! $currentUser->can('unlock_requests.create')) {
            abort(403, 'Unauthorized to submit unlock requests.');
        }

        $validated = $request->validate([
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
            'year' => ['required', 'integer', 'min:2020', 'max:2099'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $fundSourceId = FundSource::resolveId(! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null);
        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id']))
            ? (int) $validated['operating_unit_id']
            : (int) $currentUser->operating_unit_id;

        if (! $ouId) {
            return back()->with('error', 'Operating unit is required to request an unlock.');
        }
        if (! $isPrivileged && (int) $currentUser->operating_unit_id !== $ouId) {
            abort(403, 'You may only submit unlock requests for your own Operating Unit.');
        }

        $hasApprovedBed2 = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->where('fund_source_id', $fundSourceId)
            ->where('status', 'approved')
            ->exists();
        if (! $hasApprovedBed2) {
            return back()->withInput()->with('error', "Cannot request unlock: No PMO-approved FY {$year} BED-2 baseline exists for this operating unit and funding source yet.");
        }

        $monthName = self::MONTHS[$month] ?? "Month {$month}";
        ReportingPeriod::syncWindowStatuses();

        $period = ReportingPeriod::firstOrCreate(
            [
                'year' => $year,
                'month' => $month,
            ],
            [
                'name' => "{$monthName} {$year}",
                'window_start' => Carbon::create($year, $month, 21, 0, 0, 0),
                'window_end' => Carbon::create($year, $month, 26, 23, 59, 59),
                'status' => 'closed',
                'is_active' => false,
            ]
        );

        $report = MonthlyReport::firstOrCreate(
            [
                'operating_unit_id' => $ouId,
                'reporting_period_id' => $period->id,
                'fund_source_id' => $fundSourceId,
            ],
            [
                'year' => $year,
                'month' => $month,
                'status' => 'draft',
            ]
        );

        if ($period->isCurrentlyOpen() && in_array($report->status, ['draft', 'returned'], true)) {
            return back()->withInput()->with('error', "{$monthName} {$year} is already open for encoding on Monthly Reports.");
        }

        $hasPending = UnlockRequest::where('monthly_report_id', $report->id)
            ->where('operating_unit_id', $ouId)
            ->where('status', 'pending')
            ->exists();
        if ($hasPending) {
            return back()->withInput()->with('error', "A pending unlock request already exists for {$monthName} {$year}.");
        }

        $unlockRequest = UnlockRequest::create([
            'monthly_report_id' => $report->id,
            'operating_unit_id' => $ouId,
            'requested_by' => $currentUser->id,
            'reason' => trim($validated['reason']),
            'status' => 'pending',
        ]);

        try {
            AuditLog::record(
                action: 'unlock_request.created',
                auditable: $unlockRequest,
                newValues: ['year' => $year, 'month' => $month, 'operating_unit_id' => $ouId],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyUnlockWorkflowEvent('requested', $unlockRequest, $currentUser);

        return redirect()
            ->route('unlock-requests.index')
            ->with('status', "Unlock request submitted for {$monthName} {$year}. Waiting for PMO approval.");
    }

    /**
     * PMO approves an unlock request with an optional expiration window and reopens the report if locked.
     */
    public function approve(Request $request, UnlockRequest $unlockRequest): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $this->canReviewUnlockRequests($currentUser)) {
            abort(403, 'Only PMO Evaluators or Administrators can approve unlock requests.');
        }

        if ($unlockRequest->status !== 'pending') {
            return back()->with('error', 'Only pending unlock requests can be approved.');
        }

        $validated = $request->validate([
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'review_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $hours = ! empty($validated['duration_hours']) ? (int) $validated['duration_hours'] : 48;
        $expiresAt = now()->addHours($hours);
        $remarks = trim((string) ($validated['review_remarks'] ?? ''));

        DB::transaction(function () use ($unlockRequest, $currentUser, $expiresAt, $remarks): void {
            $unlockRequest->update([
                'status' => 'approved',
                'reviewed_by' => $currentUser->id,
                'reviewed_at' => now(),
                'review_remarks' => $remarks !== '' ? $remarks : "Approved for {$expiresAt->diffForHumans()}",
                'expires_at' => $expiresAt,
            ]);

            $report = $unlockRequest->monthlyReport;
            if ($report && in_array($report->status, ['submitted', 'head_approved', 'evaluated'], true)) {
                $report->update([
                    'status' => 'returned',
                    'remarks' => $remarks !== ''
                        ? "Unlocked by PMO: {$remarks}"
                        : 'Unlocked by PMO via approved unlock request.',
                ]);
            }
        });

        try {
            AuditLog::record(
                action: 'unlock_request.approved',
                auditable: $unlockRequest,
                newValues: ['status' => 'approved', 'expires_at' => $expiresAt->toDateTimeString()],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyUnlockWorkflowEvent('approved', $unlockRequest, $currentUser);

        return back()->with('status', "Unlock request approved! Access granted until {$expiresAt->format('M d, Y g:i A')}.");
    }

    /**
     * PMO rejects a pending unlock request with review remarks.
     */
    public function reject(Request $request, UnlockRequest $unlockRequest): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $this->canReviewUnlockRequests($currentUser)) {
            abort(403, 'Only PMO Evaluators or Administrators can reject unlock requests.');
        }

        if ($unlockRequest->status !== 'pending') {
            return back()->with('error', 'Only pending unlock requests can be rejected.');
        }

        $validated = $request->validate([
            'review_remarks' => ['required', 'string', 'max:1000'],
        ]);

        $unlockRequest->update([
            'status' => 'rejected',
            'reviewed_by' => $currentUser->id,
            'reviewed_at' => now(),
            'review_remarks' => trim($validated['review_remarks']),
        ]);

        try {
            AuditLog::record(
                action: 'unlock_request.rejected',
                auditable: $unlockRequest,
                newValues: ['status' => 'rejected', 'review_remarks' => $unlockRequest->review_remarks],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyUnlockWorkflowEvent('rejected', $unlockRequest, $currentUser);

        return back()->with('status', 'Unlock request declined.');
    }

    /**
     * PMO revokes an active approved unlock override early to immediately re-lock the period.
     */
    public function revoke(Request $request, UnlockRequest $unlockRequest): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if ($currentUser->hasRole('higher-up') || ! $this->canReviewUnlockRequests($currentUser)) {
            abort(403, 'Only PMO Evaluators or Administrators can revoke unlock access.');
        }

        if ($unlockRequest->status !== 'approved' || ($unlockRequest->expires_at !== null && $unlockRequest->expires_at->isPast())) {
            return back()->with('error', 'Only active approved unlock overrides can be revoked early.');
        }

        $validated = $request->validate([
            'review_remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $note = trim((string) ($validated['review_remarks'] ?? ''));
        $revokedAt = now()->subSecond();
        $revokedText = "Revoked early by {$currentUser->name}".($note !== '' ? ": {$note}" : '.');
        $existingRemarks = trim((string) $unlockRequest->review_remarks);

        $unlockRequest->update([
            'expires_at' => $revokedAt,
            'reviewed_by' => $currentUser->id,
            'reviewed_at' => now(),
            'review_remarks' => $existingRemarks !== '' ? "{$existingRemarks} | {$revokedText}" : $revokedText,
        ]);

        try {
            AuditLog::record(
                action: 'unlock_request.revoked',
                auditable: $unlockRequest,
                newValues: [
                    'expires_at' => $revokedAt->toDateTimeString(),
                    'revoked_by' => $currentUser->id,
                    'note' => $note !== '' ? $note : null,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return back()->with('status', 'Unlock override revoked early. The closed monthly sheet is now re-locked.');
    }

    private function canReviewUnlockRequests(User $user): bool
    {
        return $user->hasAnyRole(['superadmin', 'admin', 'evaluator'])
            || $user->can('unlock_requests.review');
    }

    /**
     * Dispatch workflow alerts when unlock requests are submitted, approved, or declined.
     */
    private function notifyUnlockWorkflowEvent(string $event, UnlockRequest $unlockRequest, User $actor): void
    {
        $unlockRequest->loadMissing(['operatingUnit', 'requestedBy', 'monthlyReport.fundSource']);
        $unit = $unlockRequest->operatingUnit;
        $report = $unlockRequest->monthlyReport;
        if (! $unit || ! $report) {
            return;
        }

        $unitCode = $unit->code ?? 'OU';
        $unitLabel = "{$unit->name} ({$unitCode})";
        $monthName = self::MONTHS[(int) $report->month] ?? "Month {$report->month}";
        $periodLabel = "{$monthName} {$report->year}";
        $fundSourceLabel = $report->fundSource
            ? "[{$report->fundSource->code}] {$report->fundSource->name}"
            : FundSource::DEFAULT_CODE;

        $details = [
            'Operating Unit' => $unitLabel,
            'Funding Source' => $fundSourceLabel,
            'Reporting Cycle' => $periodLabel,
        ];

        if ($event === 'requested') {
            $details['Requested By'] = "{$actor->name} ({$actor->email})";
            $details['Reason'] = $unlockRequest->reason;
            WorkflowNotifier::send(
                WorkflowNotifier::pmoReviewerEmails(),
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Action Required] Unlock Request Submitted ({$unitCode} - {$periodLabel})",
                    heading: 'New Monthly Report Unlock Request',
                    intro: "{$actor->name} submitted a formal request to unlock the closed/locked {$periodLabel} reporting window for {$unitLabel}.",
                    details: $details,
                    closingText: 'Please review the justification in Unlock Requests to approve a temporary window or decline.',
                    actionLabel: 'Review Unlock Request',
                    actionUrl: route('unlock-requests.index', ['status' => 'pending']),
                    eventKey: 'unlock.requested'
                )
            );

            return;
        }

        $recipients = WorkflowNotifier::mergeRecipients(
            WorkflowNotifier::encoderEmails($unit, $unlockRequest->requestedBy),
            WorkflowNotifier::divisionChiefEmails($unit)
        );

        if ($event === 'approved') {
            $details['Approved By'] = "{$actor->name} ({$actor->email})";
            if ($unlockRequest->expires_at) {
                $details['Unlock Expires'] = $unlockRequest->expires_at->format('M d, Y g:i A');
            }
            if (! empty($unlockRequest->review_remarks)) {
                $details['PMO Notes'] = $unlockRequest->review_remarks;
            }
            WorkflowNotifier::send(
                $recipients,
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Approved] Unlock Granted for {$periodLabel} ({$unitCode})",
                    heading: 'Monthly Report Unlock Request Approved',
                    intro: "PMO approved the unlock request for {$unitLabel} ({$periodLabel}). Encoding is temporarily open for revision.",
                    details: $details,
                    closingText: 'Please complete and re-submit your updates before the temporary unlock window expires.',
                    actionLabel: 'Open Monthly Report',
                    actionUrl: route('monthly-reports.index', array_filter([
                        'year' => $report->year,
                        'month' => $report->month,
                        'operating_unit_id' => $unit->id,
                        'fund_source_id' => $report->fund_source_id,
                    ])),
                    eventKey: 'unlock.approved'
                )
            );

            return;
        }

        if ($event === 'rejected') {
            $details['Declined By'] = "{$actor->name} ({$actor->email})";
            $details['Decline Remarks'] = $unlockRequest->review_remarks ?? '';
            WorkflowNotifier::send(
                $recipients,
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Declined] Unlock Request Declined for {$periodLabel} ({$unitCode})",
                    heading: 'Monthly Report Unlock Request Declined',
                    intro: "PMO declined the unlock request for {$unitLabel} ({$periodLabel}).",
                    details: $details,
                    closingText: 'Please review PMO feedback or submit a clarified request if needed.',
                    actionLabel: 'View Unlock Requests',
                    actionUrl: route('unlock-requests.index'),
                    eventKey: 'unlock.rejected'
                )
            );
        }
    }
}
