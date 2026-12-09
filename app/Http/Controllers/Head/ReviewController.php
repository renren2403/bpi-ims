<?php
#ReviewController.php
namespace App\Http\Controllers\Head;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Bed2DraftComment;
use App\Models\Bed2Plan;
use App\Models\Bed2PlanComment;
use App\Models\FundSource;
use App\Models\PAP;
use App\Models\ReportingPeriod;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class ReviewController extends Controller
{
    /**
     * Display the OU Head 'For Review' inbox listing whole BED-2 submissions per Fiscal Year.
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();
        $operatingUnit = $user->operatingUnit;

        $activeCycle = $this->resolveActiveCycle();
        $statusTab = $request->input('status', 'submitted_to_head');
        $selectedYear = $request->filled('year') ? (int) $request->input('year') : null;

        $baseQuery = Bed2Plan::with(['fundSource', 'submittedBy', 'headApprovedBy', 'pmoApprovedBy', 'comments'])
            ->where('status', '!=', 'draft');

        if ($operatingUnit) {
            $baseQuery->where('operating_unit_id', $operatingUnit->id);
        }

        // Counts BED-2 document submissions (unique OU + Year) across the review lifecycle
        $metrics = [
            'pending' => Bed2Plan::countWholeSubmissions($baseQuery, 'submitted_to_head'),
            'endorsed' => Bed2Plan::countWholeSubmissions($baseQuery, 'head_approved'),
            'approved' => Bed2Plan::countWholeSubmissions($baseQuery, 'approved'),
            'returned' => Bed2Plan::countWholeSubmissions($baseQuery, 'returned'),
            'total' => Bed2Plan::countWholeSubmissions($baseQuery),
        ];

        $query = clone $baseQuery;
        if ($selectedYear !== null) {
            $query->where('year', $selectedYear);
        }

        if (in_array($statusTab, ['submitted_to_head', 'head_approved', 'approved', 'returned'], true)) {
            $query->where('status', $statusTab);
        }

        /** @var Collection<int, Bed2Plan> $matchingPlans */
        $matchingPlans = $query->orderByDesc('year')->orderByDesc('updated_at')->get();

        $overallCommentsByGroup = $operatingUnit
            ? Bed2DraftComment::where('operating_unit_id', $operatingUnit->id)
                ->get()
                ->keyBy(fn (Bed2DraftComment $comment): string => "{$comment->year}:".($comment->fund_source_id ?? FundSource::defaultId()))
            : collect();

        // Group indicators into one clickable BED-2 document submission per Fiscal Year + Funding Source
        $submissions = $matchingPlans
            ->groupBy(fn (Bed2Plan $plan): string => "{$plan->year}:".($plan->fund_source_id ?? FundSource::defaultId()))
            ->map(function (Collection $group, string $groupKey) use ($statusTab, $overallCommentsByGroup): object {
                $latestItem = $group->sortByDesc('updated_at')->first();
                $planYear = (int) ($latestItem?->year ?? date('Y'));
                $fundSource = $latestItem?->fundSource;
                $fundSourceId = $latestItem?->fund_source_id ?? FundSource::defaultId();
                $fundCode = $fundSource?->code ?? FundSource::DEFAULT_CODE;
                $fundName = $fundSource?->name ?? 'Regular / GAA';
                $pendingCount = $group->where('status', 'submitted_to_head')->count();
                $endorsedCount = $group->where('status', 'head_approved')->count();
                $approvedCount = $group->where('status', 'approved')->count();
                $returnedCount = $group->where('status', 'returned')->count();
                $hasOverallComment = $overallCommentsByGroup->has($groupKey);

                $summaryStatus = match (true) {
                    $statusTab === 'submitted_to_head' || $pendingCount > 0 => 'submitted_to_head',
                    $statusTab === 'returned' || $returnedCount > 0 => 'returned',
                    $statusTab === 'head_approved' || $endorsedCount > 0 => 'head_approved',
                    $approvedCount > 0 => 'approved',
                    default => 'submitted_to_head',
                };

                [$statusLabel, $statusBadgeClass] = match ($summaryStatus) {
                    'submitted_to_head' => ['Pending Division Review', 'bg-amber-50 text-amber-800 border-amber-200'],
                    'head_approved' => ['Endorsed to PMO', 'bg-indigo-50 text-indigo-800 border-indigo-200'],
                    'approved' => ['Approved Official Baseline', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                    'returned' => ['Returned for Revision', 'bg-rose-50 text-rose-800 border-rose-200'],
                    default => ['For Review', 'bg-slate-50 text-slate-700 border-slate-200'],
                };

                return (object) [
                    'year' => $planYear,
                    'fund_source_id' => (int) $fundSourceId,
                    'fund_source_code' => $fundCode,
                    'fund_source_name' => $fundName,
                    'title' => "FY {$planYear} BED-2 Physical Target Plan",
                    'indicator_count' => $group->count(),
                    'pap_count' => $group->pluck('pap_id')->filter()->unique()->count(),
                    'total_annual_target' => (float) $group->sum('annual_target'),
                    'pending_count' => $pendingCount,
                    'unbalanced_count' => $group->filter(fn (Bed2Plan $p): bool => ! $p->isBalanced())->count(),
                    'comment_count' => $group->sum(fn (Bed2Plan $p): int => $p->comments->count()) + ($hasOverallComment ? 1 : 0),
                    'has_overall_comment' => $hasOverallComment,
                    'submitted_by' => $latestItem?->submittedBy?->name ?? 'Division Encoder',
                    'updated_at' => $latestItem?->updated_at,
                    'status' => $summaryStatus,
                    'status_label' => $statusLabel,
                    'status_badge_class' => $statusBadgeClass,
                ];
            })
            ->values();

        $availableYears = $this->resolveAvailableYears();

        return view('head.reviews.index', compact(
            'user',
            'operatingUnit',
            'activeCycle',
            'selectedYear',
            'statusTab',
            'metrics',
            'submissions',
            'availableYears'
        ));
    }

    /**
     * Display the full BED-2 contents and whole-BED endorsement controls for a specific Fiscal Year.
     */
    public function show(Request $request, int $year): View
    {
        /** @var User $user */
        $user = Auth::user();
        $operatingUnit = $user->operatingUnit;
        $activeCycle = $this->resolveActiveCycle();

        $selectedYear = $year;
        $statusTab = $request->input('status', 'submitted_to_head');

        $yearUnitPlansQuery = Bed2Plan::with(['fundSource', 'pap', 'performanceIndicator', 'submittedBy', 'headApprovedBy', 'comments.user'])
            ->where('year', $selectedYear);

        if ($operatingUnit) {
            $yearUnitPlansQuery->where('operating_unit_id', $operatingUnit->id);
        }

        $fundSourceIdsForYear = (clone $yearUnitPlansQuery)
            ->select('fund_source_id')
            ->distinct()
            ->pluck('fund_source_id')
            ->filter()
            ->values();
        $fundSourcesForYear = FundSource::whereIn('id', $fundSourceIdsForYear)
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
            ->orderBy('code')
            ->get();

        $requestedFundSourceId = $request->filled('fund_source_id') ? (int) $request->input('fund_source_id') : null;
        if ($requestedFundSourceId) {
            $selectedFundSourceId = $requestedFundSourceId;
        } else {
            $pendingFundSourceId = (clone $yearUnitPlansQuery)
                ->where('status', $statusTab)
                ->value('fund_source_id');
            $selectedFundSourceId = (int) ($pendingFundSourceId ?: ($fundSourcesForYear->first()?->id ?? FundSource::defaultId()));
        }
        $selectedFundSource = FundSource::find($selectedFundSourceId);

        $baseQuery = (clone $yearUnitPlansQuery)->where('fund_source_id', $selectedFundSourceId);

        $metrics = [
            'pending' => Bed2Plan::countWholeSubmissions($baseQuery, 'submitted_to_head'),
            'endorsed' => Bed2Plan::countWholeSubmissions($baseQuery, 'head_approved'),
            'approved' => Bed2Plan::countWholeSubmissions($baseQuery, 'approved'),
            'returned' => Bed2Plan::countWholeSubmissions($baseQuery, 'returned'),
            'total' => Bed2Plan::countWholeSubmissions($baseQuery),
        ];

        $query = clone $baseQuery;
        if (in_array($statusTab, ['submitted_to_head', 'head_approved', 'returned', 'approved'], true)) {
            $query->where('status', $statusTab);
        }

        if ($papFilter = $request->input('pap_id')) {
            $query->where('pap_id', $papFilter);
        }

        $plans = $query->orderBy('pap_id')->orderBy('id')->paginate(200)->withQueryString();

        $pendingPlans = (clone $baseQuery)->with('comments')->where('status', 'submitted_to_head')->get();
        $pendingIndicatorCount = $pendingPlans->count();
        $totalPendingTarget = (float) $pendingPlans->sum('annual_target');
        $unbalancedPendingCount = $pendingPlans->filter(fn (Bed2Plan $plan): bool => ! $plan->isBalanced())->count();
        $pendingCommentCount = $pendingPlans->sum(fn (Bed2Plan $plan): int => $plan->comments->count());

        $overallComment = $operatingUnit
            ? Bed2DraftComment::with('user')
                ->where('operating_unit_id', $operatingUnit->id)
                ->where('year', $selectedYear)
                ->where('fund_source_id', $selectedFundSourceId)
                ->first()
            : null;

        $pendingReturnRemark = $pendingPlans
            ->pluck('remarks')
            ->map(fn (?string $remark): string => trim((string) $remark))
            ->first(fn (string $remark): bool => str_starts_with($remark, 'Returned by Division Chief:'));

        $hasPendingReturnRemarks = $pendingReturnRemark !== null;
        $pendingReturnRemarkText = $pendingReturnRemark
            ? trim(Str::after($pendingReturnRemark, 'Returned by Division Chief:'))
            : null;

        $availableYears = $this->resolveAvailableYears();
        $paps = PAP::where('is_active', true)->orderBy('code')->get();

        return view('head.reviews.show', compact(
            'user',
            'operatingUnit',
            'activeCycle',
            'selectedYear',
            'fundSourcesForYear',
            'selectedFundSourceId',
            'selectedFundSource',
            'statusTab',
            'metrics',
            'plans',
            'pendingPlans',
            'overallComment',
            'hasPendingReturnRemarks',
            'pendingReturnRemarkText',
            'pendingIndicatorCount',
            'totalPendingTarget',
            'unbalancedPendingCount',
            'pendingCommentCount',
            'availableYears',
            'paps'
        ));
    }

    /**
     * Save or update an individual cell comment on a BED-2 plan row.
     */
    public function saveComment(Request $request, Bed2Plan $bed2Plan): JsonResponse
    {
        $this->authorizeHeadUnitAccess($bed2Plan);

        $validated = $request->validate([
            'cell_key' => ['required', 'string', Rule::in(array_keys(Bed2PlanComment::CELL_LABELS))],
            'comment' => ['required', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = Auth::user();

        $existing = Bed2PlanComment::where('bed2_plan_id', $bed2Plan->id)
            ->where('cell_key', $validated['cell_key'])
            ->first();
        $oldValues = $existing ? [
            'bed2_plan_id' => $bed2Plan->id,
            'cell_key' => $existing->cell_key,
            'cell_label' => $existing->cellLabel(),
            'comment' => $existing->comment,
        ] : null;

        $comment = Bed2PlanComment::updateOrCreate(
            [
                'bed2_plan_id' => $bed2Plan->id,
                'cell_key' => $validated['cell_key'],
            ],
            [
                'user_id' => $user->id,
                'comment' => trim($validated['comment']),
            ]
        );
        $comment->load('user');

        try {
            AuditLog::record(
                action: 'bed2.comment_saved',
                auditable: $comment,
                oldValues: $oldValues,
                newValues: [
                    'bed2_plan_id' => $bed2Plan->id,
                    'cell_key' => $comment->cell_key,
                    'cell_label' => $comment->cellLabel(),
                    'comment' => $comment->comment,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'comment' => [
                'id' => $comment->id,
                'bed2_plan_id' => $comment->bed2_plan_id,
                'cell_key' => $comment->cell_key,
                'cell_label' => $comment->cellLabel(),
                'comment' => $comment->comment,
                'author' => $comment->user?->name ?? 'Division Chief',
                'updated_at' => $comment->updated_at?->format('M d, Y g:i A'),
            ],
        ]);
    }

    /**
     * Delete/resolve a cell comment on a BED-2 plan row.
     */
    public function deleteComment(Bed2Plan $bed2Plan, string $cellKey): JsonResponse
    {
        $this->authorizeHeadUnitAccess($bed2Plan);

        if (! array_key_exists($cellKey, Bed2PlanComment::CELL_LABELS)) {
            return response()->json(['success' => false, 'message' => 'Invalid cell key.'], 422);
        }

        $existing = Bed2PlanComment::where('bed2_plan_id', $bed2Plan->id)
            ->where('cell_key', $cellKey)
            ->first();

        if ($existing !== null) {
            $oldValues = [
                'bed2_plan_id' => $bed2Plan->id,
                'cell_key' => $existing->cell_key,
                'cell_label' => $existing->cellLabel(),
                'comment' => $existing->comment,
            ];
            $existing->delete();

            try {
                AuditLog::record(
                    action: 'bed2.comment_deleted',
                    auditable: $existing,
                    oldValues: $oldValues,
                    request: request()
                );
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * Save or update the overall review comment for a Division's whole FY BED-2 draft.
     */
    public function saveOverallComment(Request $request, int $year): JsonResponse
    {
        $validated = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
        ]);

        $ouId = $this->resolveAuthorizedUnitId($request->input('operating_unit_id'));
        if (! $ouId) {
            return response()->json(['success' => false, 'message' => 'Operating unit is required.'], 422);
        }

        $fundSourceId = FundSource::resolveId(! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null);

        /** @var User $user */
        $user = Auth::user();

        $existing = Bed2DraftComment::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->where('fund_source_id', $fundSourceId)
            ->first();
        $oldValues = $existing ? [
            'operating_unit_id' => $ouId,
            'year' => $year,
            'fund_source_id' => $fundSourceId,
            'comment' => $existing->comment,
        ] : null;

        $overallComment = Bed2DraftComment::updateOrCreate(
            [
                'operating_unit_id' => $ouId,
                'year' => $year,
                'fund_source_id' => $fundSourceId,
            ],
            [
                'user_id' => $user->id,
                'comment' => trim($validated['comment']),
            ]
        );
        $overallComment->load('user');

        try {
            AuditLog::record(
                action: 'bed2.overall_comment_saved',
                auditable: $overallComment,
                oldValues: $oldValues,
                newValues: [
                    'operating_unit_id' => $ouId,
                    'year' => $year,
                    'fund_source_id' => $fundSourceId,
                    'comment' => $overallComment->comment,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'overall_comment' => [
                'id' => $overallComment->id,
                'operating_unit_id' => $overallComment->operating_unit_id,
                'year' => $overallComment->year,
                'fund_source_id' => $overallComment->fund_source_id,
                'comment' => $overallComment->comment,
                'author' => $overallComment->user?->name ?? 'Division Chief',
                'updated_at' => $overallComment->updated_at?->format('M d, Y g:i A'),
            ],
        ]);
    }

    /**
     * Clear/delete the overall review comment for a Division's whole FY BED-2 draft.
     */
    public function deleteOverallComment(Request $request, int $year): JsonResponse
    {
        $ouId = $this->resolveAuthorizedUnitId($request->input('operating_unit_id'));
        if (! $ouId) {
            return response()->json(['success' => false, 'message' => 'Operating unit is required.'], 422);
        }

        $fundSourceId = FundSource::resolveId($request->filled('fund_source_id') ? (int) $request->input('fund_source_id') : null);

        $existing = Bed2DraftComment::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->where('fund_source_id', $fundSourceId)
            ->first();

        if ($existing !== null) {
            $existing->delete();
        }

        $clearedRemarksCount = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->where('fund_source_id', $fundSourceId)
            ->where('remarks', 'like', 'Returned by Division Chief:%')
            ->update(['remarks' => null]);

        if ($existing !== null || $clearedRemarksCount > 0) {
            try {
                AuditLog::record(
                    action: 'bed2.overall_comment_deleted',
                    auditable: $existing,
                    oldValues: [
                        'operating_unit_id' => $ouId,
                        'year' => $year,
                        'fund_source_id' => $fundSourceId,
                        'comment' => $existing?->comment,
                        'cleared_return_remarks' => $clearedRemarksCount,
                    ],
                    request: $request
                );
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json(['success' => true]);
    }

    private function resolveAuthorizedUnitId(mixed $requestedOuId): ?int
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->operating_unit_id) {
            if ($requestedOuId !== null && (int) $requestedOuId !== (int) $user->operating_unit_id) {
                abort(403, 'Unauthorized access to another Operating Unit BED-2 submission.');
            }

            return (int) $user->operating_unit_id;
        }

        return $requestedOuId ? (int) $requestedOuId : null;
    }

    private function authorizeHeadUnitAccess(Bed2Plan $bed2Plan): void
    {
        /** @var User $user */
        $user = Auth::user();
        if ($user->operating_unit_id && $bed2Plan->operating_unit_id !== $user->operating_unit_id) {
            abort(403, 'Unauthorized access to another Operating Unit target plan.');
        }
    }

    private function resolveActiveCycle(): ?ReportingPeriod
    {
        ReportingPeriod::syncWindowStatuses();

        return ReportingPeriod::where('is_active', true)
            ->orWhere('status', 'open')
            ->orderByDesc('is_active')
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();
    }

    /**
     * @return list<int>
     */
    private function resolveAvailableYears(): array
    {
        $availableYears = Bed2Plan::select('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn (mixed $y): int => (int) $y)
            ->all();

        $currentYear = (int) date('Y');
        if (empty($availableYears)) {
            return [$currentYear, $currentYear + 1];
        }

        if (! in_array($currentYear, $availableYears, true)) {
            $availableYears[] = $currentYear;
            rsort($availableYears);
        }

        return $availableYears;
    }
}
