<?php
#Bed2PlanAmendmentController.php
namespace App\Http\Controllers;

use App\Mail\WorkflowAlertMail;
use App\Mail\WorkflowNotifier;
use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\Bed2PlanAmendment;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class Bed2PlanAmendmentController extends Controller
{
    /**
     * Display the BED-2 Baseline Amendments & Version History ledger.
     */
    public function index(Request $request): View
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $isPrivileged = $this->canViewAllUnits($currentUser);

        $year = (int) $request->input('year', date('Y'));
        $statusFilter = trim((string) $request->input('status', ''));
        $planIdFilter = $request->filled('bed2_plan_id') ? (int) $request->input('bed2_plan_id') : null;
        $scopedOuId = $isPrivileged
            ? ($request->filled('operating_unit_id') ? (int) $request->input('operating_unit_id') : null)
            : (int) $currentUser->operating_unit_id;

        $baseQuery = Bed2PlanAmendment::query()
            ->when(! $planIdFilter, fn ($q) => $q->where('year', $year))
            ->when($scopedOuId, fn ($q) => $q->where('operating_unit_id', $scopedOuId))
            ->when($planIdFilter, fn ($q) => $q->where('bed2_plan_id', $planIdFilter));

        $metrics = [
            'total' => (clone $baseQuery)->count(),
            'pending_head' => (clone $baseQuery)->where('status', Bed2PlanAmendment::STATUS_PENDING_HEAD)->count(),
            'head_endorsed' => (clone $baseQuery)->where('status', Bed2PlanAmendment::STATUS_HEAD_ENDORSED)->count(),
            'approved' => (clone $baseQuery)->where('status', Bed2PlanAmendment::STATUS_APPROVED)->count(),
            'rejected' => (clone $baseQuery)->where('status', Bed2PlanAmendment::STATUS_REJECTED)->count(),
        ];

        $amendments = (clone $baseQuery)
            ->with([
                'bed2Plan.performanceIndicator',
                'bed2Plan.pap',
                'operatingUnit',
                'fundSource',
                'requestedBy',
                'headEndorsedBy',
                'reviewedBy',
            ])
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->orderByRaw("CASE status WHEN 'pending_head' THEN 1 WHEN 'head_endorsed' THEN 2 WHEN 'approved' THEN 3 ELSE 4 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $operatingUnits = OperatingUnit::coveredForReporting()->where('is_active', true)->orderBy('name')->get();
        $availableYears = collect([
            ...Bed2Plan::select('year')->distinct()->pluck('year')->map(fn (mixed $y): int => (int) $y)->all(),
            ...Bed2PlanAmendment::select('year')->distinct()->pluck('year')->map(fn (mixed $y): int => (int) $y)->all(),
            (int) date('Y'),
            $year,
        ])->unique()->sortDesc()->values()->all();

        $filteredPlan = $planIdFilter
            ? Bed2Plan::with(['performanceIndicator', 'operatingUnit', 'fundSource'])->find($planIdFilter)
            : null;

        return view('bed2-plans.amendments', compact(
            'amendments',
            'metrics',
            'operatingUnits',
            'availableYears',
            'year',
            'scopedOuId',
            'statusFilter',
            'planIdFilter',
            'filteredPlan',
            'isPrivileged',
        ));
    }

    /**
     * Submit a formal mid-year baseline amendment request on an approved BED-2 plan.
     */
    public function store(Request $request, Bed2Plan $bed2Plan): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if ($currentUser->hasRole('higher-up')) {
            abort(403, 'Executives cannot request BED-2 baseline amendments.');
        }

        $isPrivileged = $this->isPmoAuthority($currentUser);
        if (! $isPrivileged && ! $currentUser->hasAnyRole(['encoder', 'ou-head']) && ! $currentUser->can('bed2.create') && ! $currentUser->can('bed2.edit') && ! $currentUser->can('bed2.head_endorse')) {
            abort(403, 'Unauthorized to request BED-2 baseline amendments.');
        }

        if (! $isPrivileged && (int) $currentUser->operating_unit_id !== (int) $bed2Plan->operating_unit_id) {
            abort(403, 'Unauthorized to request amendments for another Operating Unit.');
        }

        if ($bed2Plan->status !== 'approved') {
            return back()->with('error', 'Only approved BED-2 baselines can be formally amended. Edit drafts directly instead.');
        }

        if ($bed2Plan->hasPendingAmendment()) {
            return back()->with('error', 'An amendment request is already pending for this indicator.');
        }

        $rules = [
            'amendment_type' => ['required', 'in:'.implode(',', array_keys(Bed2PlanAmendment::TYPES))],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'justification' => ['required', 'string', 'min:10', 'max:2000'],
            'target_mode' => ['required', 'in:cumulative,maintained'],
            'annual_target' => ['required', 'numeric', 'min:0'],
        ];
        for ($m = 1; $m <= 12; $m++) {
            $rules["m{$m}_target"] = ['required', 'numeric', 'min:0'];
        }

        $validated = $request->validate($rules);

        $targetMode = (string) $validated['target_mode'];
        $mTargets = [];
        for ($m = 1; $m <= 12; $m++) {
            $mTargets["m{$m}_target"] = round((float) $validated["m{$m}_target"], 2);
        }
        $qTargets = Bed2Plan::computeQuarterTargets($mTargets, $targetMode);

        $probePlan = new Bed2Plan(array_merge([
            'target_mode' => $targetMode,
            'annual_target' => round((float) $validated['annual_target'], 2),
        ], $qTargets, $mTargets));

        if (! $probePlan->isBalanced()) {
            return back()->withInput()->with(
                'error',
                'Proposed milestone targets are unbalanced against the proposed Annual Target. Verify monthly targets match the selected cumulative/maintained mode.'
            );
        }

        $previousSnapshot = Bed2PlanAmendment::snapshotFromPlan($bed2Plan);
        $proposedSnapshot = array_merge([
            'target_mode' => $targetMode,
            'annual_target' => round((float) $validated['annual_target'], 2),
            'q1_target' => round($qTargets['q1_target'], 2),
            'q2_target' => round($qTargets['q2_target'], 2),
            'q3_target' => round($qTargets['q3_target'], 2),
            'q4_target' => round($qTargets['q4_target'], 2),
        ], $mTargets);

        if (! $this->snapshotsDiffer($previousSnapshot, $proposedSnapshot)) {
            return back()->withInput()->with(
                'error',
                'No changes detected between the current approved baseline and your proposed amendment.'
            );
        }

        $fromVersion = max(1, (int) ($bed2Plan->baseline_version ?? 1));
        $toVersion = $fromVersion + 1;

        $autoEndorse = $isPrivileged
            || $currentUser->hasRole('ou-head')
            || $currentUser->can('bed2.head_endorse');

        $amendment = Bed2PlanAmendment::create([
            'bed2_plan_id' => $bed2Plan->id,
            'operating_unit_id' => $bed2Plan->operating_unit_id,
            'fund_source_id' => $bed2Plan->fund_source_id,
            'year' => $bed2Plan->year,
            'from_version' => $fromVersion,
            'to_version' => $toVersion,
            'amendment_type' => $validated['amendment_type'],
            'reference_no' => ! empty($validated['reference_no']) ? trim((string) $validated['reference_no']) : null,
            'justification' => trim((string) $validated['justification']),
            'previous_snapshot' => $previousSnapshot,
            'proposed_snapshot' => $proposedSnapshot,
            'status' => $autoEndorse ? Bed2PlanAmendment::STATUS_HEAD_ENDORSED : Bed2PlanAmendment::STATUS_PENDING_HEAD,
            'requested_by' => $currentUser->id,
            'head_endorsed_by' => $autoEndorse ? $currentUser->id : null,
            'head_endorsed_at' => $autoEndorse ? now() : null,
        ]);

        try {
            AuditLog::record(
                action: 'bed2_plan.amendment_requested',
                auditable: $bed2Plan,
                oldValues: $previousSnapshot,
                newValues: [
                    'amendment_id' => $amendment->id,
                    'from_version' => $fromVersion,
                    'to_version' => $toVersion,
                    'amendment_type' => $amendment->amendment_type,
                    'reference_no' => $amendment->reference_no,
                    'proposed' => $proposedSnapshot,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyAmendmentEvent('requested', $amendment, $bed2Plan, $currentUser);

        $msg = $autoEndorse
            ? "Baseline amendment request (v{$fromVersion} -> v{$toVersion}) endorsed and queued for PMO approval."
            : "Baseline amendment request (v{$fromVersion} -> v{$toVersion}) submitted to Division Chief for review.";

        return back()->with('status', $msg);
    }

    /**
     * Division Chief endorses a pending baseline amendment request to PMO.
     */
    public function endorse(Request $request, Bed2PlanAmendment $amendment): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if ($currentUser->hasRole('higher-up')) {
            abort(403, 'Executives cannot endorse BED-2 amendments.');
        }

        $isPrivileged = $this->isPmoAuthority($currentUser);
        $canEndorse = $isPrivileged || $currentUser->hasRole('ou-head') || $currentUser->can('bed2.head_endorse');
        if (! $canEndorse) {
            abort(403, 'Only Division Chiefs or authorized reviewers may endorse baseline amendments.');
        }

        if (! $isPrivileged && (int) $currentUser->operating_unit_id !== (int) $amendment->operating_unit_id) {
            abort(403, 'Unauthorized to endorse amendments for another Operating Unit.');
        }

        if ($amendment->status !== Bed2PlanAmendment::STATUS_PENDING_HEAD) {
            return back()->with('error', 'Only pending Division review amendments can be endorsed to PMO.');
        }

        $amendment->update([
            'status' => Bed2PlanAmendment::STATUS_HEAD_ENDORSED,
            'head_endorsed_by' => $currentUser->id,
            'head_endorsed_at' => now(),
        ]);

        $plan = $amendment->bed2Plan;
        if ($plan) {
            try {
                AuditLog::record(
                    action: 'bed2_plan.amendment_endorsed',
                    auditable: $plan,
                    newValues: [
                        'amendment_id' => $amendment->id,
                        'from_version' => $amendment->from_version,
                        'to_version' => $amendment->to_version,
                    ],
                    request: $request
                );
            } catch (Throwable $e) {
                report($e);
            }

            $this->notifyAmendmentEvent('endorsed', $amendment, $plan, $currentUser);
        }

        return back()->with('status', "Amendment (v{$amendment->from_version} -> v{$amendment->to_version}) endorsed to PMO.");
    }

    /**
     * PMO approves and applies a baseline amendment, bumping version and syncing un-certified monthly reports.
     */
    public function approve(Request $request, Bed2PlanAmendment $amendment): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if ($currentUser->hasRole('higher-up') || ! $this->isPmoAuthority($currentUser)) {
            abort(403, 'Only authorized PMO Evaluators or Administrators may approve BED-2 amendments.');
        }

        if (! $amendment->isOpen()) {
            return back()->with('error', 'Only open baseline amendment requests can be approved.');
        }

        $validated = $request->validate([
            'review_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $remarks = ! empty($validated['review_remarks']) ? trim((string) $validated['review_remarks']) : null;

        /** @var Bed2Plan $updatedPlan */
        $updatedPlan = DB::transaction(function () use ($amendment, $currentUser, $remarks): Bed2Plan {
            $plan = Bed2Plan::findOrFail($amendment->bed2_plan_id);
            $originalAnnual = $plan->original_annual_target ?? $plan->annual_target;

            /** @var array<string, mixed> $proposed */
            $proposed = $amendment->proposed_snapshot;
            $updatePayload = [
                'target_mode' => (string) ($proposed['target_mode'] ?? $plan->target_mode),
                'annual_target' => round((float) ($proposed['annual_target'] ?? $plan->annual_target), 2),
                'q1_target' => round((float) ($proposed['q1_target'] ?? $plan->q1_target), 2),
                'q2_target' => round((float) ($proposed['q2_target'] ?? $plan->q2_target), 2),
                'q3_target' => round((float) ($proposed['q3_target'] ?? $plan->q3_target), 2),
                'q4_target' => round((float) ($proposed['q4_target'] ?? $plan->q4_target), 2),
                'baseline_version' => max(2, (int) $amendment->to_version),
                'original_annual_target' => $originalAnnual,
                'pmo_approved_by' => $currentUser->id,
            ];
            for ($m = 1; $m <= 12; $m++) {
                $updatePayload["m{$m}_target"] = round((float) ($proposed["m{$m}_target"] ?? $plan->{"m{$m}_target"}), 2);
            }

            $plan->update($updatePayload);

            // Safely sync editable (draft/returned) monthly reports; never alter certified/submitted records.
            $editableItems = MonthlyReportItem::with('monthlyReport')
                ->where('bed2_plan_id', $plan->id)
                ->whereHas('monthlyReport', function ($q): void {
                    $q->whereIn('status', ['draft', 'returned']);
                })
                ->get();

            foreach ($editableItems as $item) {
                $month = (int) ($item->monthlyReport?->month ?? 0);
                if ($month < 1 || $month > 12) {
                    continue;
                }

                $newTarget = round((float) ($updatePayload["m{$month}_target"] ?? $item->target), 2);
                $actual = (float) $item->actual;
                $variance = round($actual - $newTarget, 2);
                $pct = $newTarget > 0 ? ($actual / $newTarget) * 100 : 100.0;
                $slippageRate = $newTarget > 0 ? round(max(0.0, 100.0 - $pct), 2) : 0.0;
                $itemStatus = match (true) {
                    $newTarget <= 0 || $pct >= 100.0 => 'on_track',
                    $pct >= 80.0 => 'caution',
                    default => 'critical_slippage',
                };

                $item->update([
                    'target' => $newTarget,
                    'variance' => $variance,
                    'slippage_rate' => $slippageRate,
                    'status' => $itemStatus,
                ]);
            }

            $amendment->update([
                'status' => Bed2PlanAmendment::STATUS_APPROVED,
                'reviewed_by' => $currentUser->id,
                'reviewed_at' => now(),
                'review_remarks' => $remarks,
            ]);

            return $plan;
        });

        try {
            AuditLog::record(
                action: 'bed2_plan.amendment_approved',
                auditable: $updatedPlan,
                oldValues: $amendment->previous_snapshot,
                newValues: [
                    'amendment_id' => $amendment->id,
                    'baseline_version' => $updatedPlan->baseline_version,
                    'original_annual_target' => $updatedPlan->original_annual_target,
                    'proposed' => $amendment->proposed_snapshot,
                    'review_remarks' => $remarks,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyAmendmentEvent('approved', $amendment, $updatedPlan, $currentUser, $remarks);

        return back()->with(
            'status',
            "Baseline amendment approved! Target updated from v{$amendment->from_version} to v{$amendment->to_version}."
        );
    }

    /**
     * Reject a pending baseline amendment request while preserving the active approved baseline unchanged.
     */
    public function reject(Request $request, Bed2PlanAmendment $amendment): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if ($currentUser->hasRole('higher-up')) {
            abort(403, 'Executives cannot reject BED-2 amendments.');
        }

        $isPmo = $this->isPmoAuthority($currentUser);
        $isOuHead = $currentUser->hasRole('ou-head') || $currentUser->can('bed2.head_endorse');

        if (! $isPmo && ! $isOuHead) {
            abort(403, 'Unauthorized to reject BED-2 baseline amendments.');
        }

        if (! $isPmo && (int) $currentUser->operating_unit_id !== (int) $amendment->operating_unit_id) {
            abort(403, 'Unauthorized to reject amendments for another Operating Unit.');
        }

        if (! $amendment->isOpen()) {
            return back()->with('error', 'This amendment request has already been resolved.');
        }

        if (! $isPmo && $amendment->status !== Bed2PlanAmendment::STATUS_PENDING_HEAD) {
            abort(403, 'Division Chiefs may only reject amendments while pending Division review.');
        }

        $validated = $request->validate([
            'review_remarks' => ['required', 'string', 'max:1000'],
        ]);

        $remarks = trim((string) $validated['review_remarks']);
        $amendment->update([
            'status' => Bed2PlanAmendment::STATUS_REJECTED,
            'reviewed_by' => $currentUser->id,
            'reviewed_at' => now(),
            'review_remarks' => $remarks,
        ]);

        $plan = $amendment->bed2Plan;
        if ($plan) {
            try {
                AuditLog::record(
                    action: 'bed2_plan.amendment_rejected',
                    auditable: $plan,
                    newValues: [
                        'amendment_id' => $amendment->id,
                        'from_version' => $amendment->from_version,
                        'to_version' => $amendment->to_version,
                        'review_remarks' => $remarks,
                    ],
                    request: $request
                );
            } catch (Throwable $e) {
                report($e);
            }

            $this->notifyAmendmentEvent('rejected', $amendment, $plan, $currentUser, $remarks);
        }

        return back()->with('status', 'Baseline amendment request rejected. Original baseline remains unchanged.');
    }

    private function canViewAllUnits(User $user): bool
    {
        return $user->hasRole('higher-up') || $this->isPmoAuthority($user);
    }

    private function isPmoAuthority(User $user): bool
    {
        if ($user->hasRole('higher-up')) {
            return false;
        }

        return $user->hasAnyRole(['superadmin', 'admin', 'evaluator'])
            || $user->can('bed2.manage_all_units')
            || $user->can('bed2.pmo_approve');
    }

    /**
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $proposed
     */
    private function snapshotsDiffer(array $previous, array $proposed): bool
    {
        if (($previous['target_mode'] ?? '') !== ($proposed['target_mode'] ?? '')) {
            return true;
        }

        if (abs((float) ($previous['annual_target'] ?? 0) - (float) ($proposed['annual_target'] ?? 0)) >= 0.001) {
            return true;
        }

        for ($m = 1; $m <= 12; $m++) {
            $key = "m{$m}_target";
            if (abs((float) ($previous[$key] ?? 0) - (float) ($proposed[$key] ?? 0)) >= 0.001) {
                return true;
            }
        }

        return false;
    }

    private function notifyAmendmentEvent(
        string $event,
        Bed2PlanAmendment $amendment,
        Bed2Plan $plan,
        User $actor,
        ?string $remarks = null
    ): void {
        try {
            $plan->loadMissing(['operatingUnit', 'performanceIndicator', 'fundSource']);
            $amendment->loadMissing(['requestedBy']);

            $unit = $plan->operatingUnit;
            if (! $unit) {
                return;
            }

            $indicatorName = $plan->performanceIndicator?->name ?? 'BED-2 Indicator';
            $ledgerUrl = route('bed2-plans.amendments.index', ['year' => $plan->year, 'bed2_plan_id' => $plan->id]);

            $details = [
                'Operating Unit' => "{$unit->name} ({$unit->code})",
                'Fiscal Year' => (string) $plan->year,
                'Indicator' => $indicatorName,
                'Version' => "v{$amendment->from_version} → v{$amendment->to_version}",
                'Amendment Type' => $amendment->typeLabel(),
            ];

            if ($event === 'requested') {
                $recipients = $amendment->status === Bed2PlanAmendment::STATUS_PENDING_HEAD
                    ? WorkflowNotifier::divisionChiefEmails($unit)
                    : WorkflowNotifier::pmoReviewerEmails();

                WorkflowNotifier::send(
                    $recipients,
                    new WorkflowAlertMail(
                        subjectLine: "[BPI-IPMS Amendment] FY {$plan->year} BED-2 Baseline Amendment Requested ({$unit->code})",
                        heading: 'BED-2 Baseline Amendment Requested',
                        intro: "{$actor->name} proposed a baseline amendment (v{$amendment->from_version} to v{$amendment->to_version}) for {$indicatorName}.",
                        details: $details,
                        closingText: 'Review the v1 vs. v2 comparison on the Amendments Ledger.',
                        actionLabel: 'Review Amendment',
                        actionUrl: $ledgerUrl,
                        eventKey: 'bed2.amendment_requested'
                    )
                );

                return;
            }

            if ($event === 'endorsed') {
                WorkflowNotifier::send(
                    WorkflowNotifier::pmoReviewerEmails(),
                    new WorkflowAlertMail(
                        subjectLine: "[BPI-IPMS Amendment] Endorsed for PMO Approval ({$unit->code} FY {$plan->year})",
                        heading: 'BED-2 Baseline Amendment Endorsed',
                        intro: "{$actor->name} endorsed a v{$amendment->from_version} → v{$amendment->to_version} baseline amendment for {$indicatorName}.",
                        details: $details,
                        closingText: 'Approve to bump baseline version or reject with remarks.',
                        actionLabel: 'Review & Approve',
                        actionUrl: $ledgerUrl,
                        eventKey: 'bed2.amendment_endorsed'
                    )
                );

                return;
            }

            $recipientEmails = WorkflowNotifier::mergeRecipients(
                WorkflowNotifier::encoderEmails($unit, $amendment->requestedBy),
                WorkflowNotifier::divisionChiefEmails($unit)
            );

            if ($event === 'approved') {
                WorkflowNotifier::send(
                    $recipientEmails,
                    new WorkflowAlertMail(
                        subjectLine: "[BPI-IPMS Amendment Approved] BED-2 Baseline Updated to v{$amendment->to_version} ({$unit->code})",
                        heading: 'BED-2 Baseline Amendment Approved',
                        intro: "PMO ({$actor->name}) approved your v{$amendment->to_version} baseline target amendment for {$indicatorName}.",
                        details: $details,
                        closingText: 'Editable monthly sheets now reflect the v'.$amendment->to_version.' targets.',
                        actionLabel: 'View Amended Matrix',
                        actionUrl: route('bed2-plans.index', ['year' => $plan->year, 'operating_unit_id' => $unit->id]),
                        eventKey: 'bed2.amendment_approved'
                    )
                );

                return;
            }

            if ($event === 'rejected') {
                if ($remarks) {
                    $details['Remarks'] = $remarks;
                }
                WorkflowNotifier::send(
                    $recipientEmails,
                    new WorkflowAlertMail(
                        subjectLine: "[BPI-IPMS Amendment Rejected] FY {$plan->year} BED-2 Amendment Declined ({$unit->code})",
                        heading: 'BED-2 Baseline Amendment Rejected',
                        intro: "{$actor->name} declined the proposed amendment for {$indicatorName}.",
                        details: $details,
                        closingText: 'The existing approved v'.$amendment->from_version.' baseline remains unchanged.',
                        actionLabel: 'View Amendments Ledger',
                        actionUrl: $ledgerUrl,
                        eventKey: 'bed2.amendment_rejected'
                    )
                );
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
