<?php
#Bed2PlanController.php
namespace App\Http\Controllers;

use App\Mail\Bed2SubmittedToHeadMail;
use App\Mail\WorkflowAlertMail;
use App\Mail\WorkflowNotifier;
use App\Models\AuditLog;
use App\Models\Bed2DraftComment;
use App\Models\Bed2Plan;
use App\Models\Bed2PlanAmendment;
use App\Models\Bed2PlanComment;
use App\Models\FundSource;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\User;
use App\Services\Spreadsheet\Ims2026WorkbookExporter;
use App\Services\Spreadsheet\XlsxReader;
use App\Services\Spreadsheet\XlsxWorkbook;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class Bed2PlanController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $query = Bed2Plan::with([
            'operatingUnit',
            'fundSource',
            'pap',
            'performanceIndicator',
            'submittedBy',
            'headApprovedBy',
            'pmoApprovedBy',
            'comments.user',
            'amendments',
        ]);
        // Role-based data isolation
        if (! $currentUser->can('bed2.manage_all_units') && ! $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up'])) {
            $query->where('operating_unit_id', $currentUser->operating_unit_id);
        } elseif ($ouId = $request->input('operating_unit_id')) {
            $query->where('operating_unit_id', $ouId);
        }
        // Year filter (default to current year)
        $year = (int) $request->input('year', date('Y'));
        $query->where('year', $year);
        $selectedFundSourceId = $request->filled('fund_source_id') ? (int) $request->input('fund_source_id') : null;
        if ($selectedFundSourceId) {
            $query->where('fund_source_id', $selectedFundSourceId);
        }
        // Status filter
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($papId = $request->input('pap_id')) {
            $query->where('pap_id', $papId);
        }
        if ($search = $request->input('search')) {
            $query->whereHas('performanceIndicator', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }
        $plans = $query->orderBy('operating_unit_id')
            ->orderBy('fund_source_id')
            ->orderBy('pap_id')
            ->paginate(15)
            ->withQueryString();
        $metricsQuery = Bed2Plan::where('year', $year);
        if (! $currentUser->can('bed2.manage_all_units') && ! $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up'])) {
            $metricsQuery->where('operating_unit_id', $currentUser->operating_unit_id);
        } elseif ($ouId = $request->input('operating_unit_id')) {
            $metricsQuery->where('operating_unit_id', $ouId);
        }
        if ($selectedFundSourceId) {
            $metricsQuery->where('fund_source_id', $selectedFundSourceId);
        }
        $metrics = [
            'total' => Bed2Plan::countWholeSubmissions($metricsQuery),
            'approved' => Bed2Plan::countWholeSubmissions($metricsQuery, 'approved'),
            'pending_head' => Bed2Plan::countWholeSubmissions($metricsQuery, 'submitted_to_head'),
            'pending_pmo' => Bed2Plan::countWholeSubmissions($metricsQuery, 'head_approved'),
            'draft' => Bed2Plan::countWholeSubmissions($metricsQuery, 'draft'),
            'returned' => Bed2Plan::countWholeSubmissions($metricsQuery, 'returned'),
        ];
        $operatingUnits = OperatingUnit::coveredForReporting()->where('is_active', true)->orderBy('name')->get();
        $fundSources = FundSource::orderByDesc('is_active')
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
            ->orderBy('code')
            ->get();
        $paps = PAP::where('is_active', true)->orderBy('code')->get();
        $availableYears = Bed2Plan::select('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->all();
        if (empty($availableYears)) {
            $availableYears = [(int) date('Y'), (int) date('Y') + 1];
        } elseif (! in_array((int) date('Y'), $availableYears, true)) {
            $availableYears[] = (int) date('Y');
            rsort($availableYears);
        }

        $pendingHeadForComments = (clone $metricsQuery)
            ->whereIn('status', ['submitted_to_head', 'head_approved'])
            ->with('comments')
            ->get();
        $scopedOuId = ($currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up']))
            ? ($request->filled('operating_unit_id') ? (int) $request->input('operating_unit_id') : null)
            : $currentUser->operating_unit_id;
        $scopedDistinctFundSourceCount = $scopedOuId
            ? Bed2Plan::where('operating_unit_id', $scopedOuId)
                ->where('year', $year)
                ->distinct('fund_source_id')
                ->count('fund_source_id')
            : 0;
        $hasPendingHeadComments = $this->hasPendingReviewComments($pendingHeadForComments, $scopedOuId, $year, $selectedFundSourceId);

        $overallComment = $scopedOuId
            ? Bed2DraftComment::with('user')
                ->where('operating_unit_id', $scopedOuId)
                ->where('year', $year)
                ->when($selectedFundSourceId, fn ($q) => $q->where('fund_source_id', $selectedFundSourceId))
                ->orderByDesc('updated_at')
                ->first()
            : null;

        $pendingReturnRemark = $pendingHeadForComments
            ->pluck('remarks')
            ->map(fn (?string $remark): string => trim((string) $remark))
            ->first(fn (string $remark): bool => str_starts_with($remark, 'Returned by Division Chief:') || str_starts_with($remark, 'Returned by PMO:'));

        $hasPendingReturnRemarks = $pendingReturnRemark !== null;
        $pendingReturnRemarkText = $pendingReturnRemark
            ? trim(Str::after($pendingReturnRemark, ':'))
            : null;

        $scopedUnitPlanComments = (clone $metricsQuery)
            ->with('comments.user')
            ->get();
        $allScopedCellCommentsCount = $scopedUnitPlanComments->sum(fn (Bed2Plan $p): int => $p->comments->count());

        $pendingAmendmentsCount = Bed2PlanAmendment::query()
            ->where('year', $year)
            ->whereIn('status', [
                Bed2PlanAmendment::STATUS_PENDING_HEAD,
                Bed2PlanAmendment::STATUS_HEAD_ENDORSED,
            ])
            ->when($scopedOuId, fn ($q) => $q->where('operating_unit_id', $scopedOuId))
            ->when($selectedFundSourceId, fn ($q) => $q->where('fund_source_id', $selectedFundSourceId))
            ->count();

        return view('bed2-plans.index', compact(
            'plans',
            'metrics',
            'operatingUnits',
            'fundSources',
            'selectedFundSourceId',
            'paps',
            'year',
            'availableYears',
            'hasPendingHeadComments',
            'overallComment',
            'hasPendingReturnRemarks',
            'pendingReturnRemarkText',
            'scopedUnitPlanComments',
            'allScopedCellCommentsCount',
            'scopedDistinctFundSourceCount',
            'pendingAmendmentsCount'
        ));
    }

    public function create(Request $request): View
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        if ($isPrivileged) {
            $operatingUnits = OperatingUnit::coveredForReporting()->where('is_active', true)->orderBy('name')->get();
            $defaultOuId = $request->input('operating_unit_id', $operatingUnits->first()?->id);
        } else {
            $operatingUnits = OperatingUnit::where('id', $currentUser->operating_unit_id)->get();
            $defaultOuId = $currentUser->operating_unit_id;
        }
        $paps = PAP::with(['performanceIndicators' => function ($q) {
            $q->where('is_active', true)->orderBy('code');
        }])->where('is_active', true)->orderBy('code')->get();
        $year = (int) $request->input('year', date('Y'));
        FundSource::defaultId();
        $fundSources = FundSource::where('is_active', true)
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
            ->orderBy('code')
            ->get();
        $requestedFundSourceId = $request->filled('fund_source_id') ? (int) $request->input('fund_source_id') : null;
        $selectedFundSource = ($requestedFundSourceId && $fundSources->contains('id', $requestedFundSourceId))
            ? $fundSources->firstWhere('id', $requestedFundSourceId)
            : ($fundSources->first() ?? FundSource::find(FundSource::defaultId()));
        $selectedFundSourceId = (int) ($selectedFundSource?->id ?? FundSource::defaultId());

        $categories = PAP::distinct()
            ->whereNotNull('category')
            ->pluck('category')
            ->merge(PAP::CATEGORIES)
            ->unique()
            ->filter()
            ->values()
            ->all();
        $existingPlans = Bed2Plan::with(['performanceIndicator', 'pap', 'comments.user', 'fundSource'])
            ->where('operating_unit_id', $defaultOuId)
            ->where('year', $year)
            ->where('fund_source_id', $selectedFundSourceId)
            ->orderBy('pap_id')
            ->orderBy('id')
            ->get();
        $lockedPlans = $existingPlans->filter(fn (Bed2Plan $plan): bool => ! $plan->isEditable());
        $hasLockedPlans = $lockedPlans->isNotEmpty();
        $lockedStatusLabels = $lockedPlans->map(fn (Bed2Plan $plan): string => $plan->statusLabel())->unique()->values()->all();
        $isSheetLockedForUser = ! $isPrivileged && $hasLockedPlans;
        $existingIndicatorIds = $existingPlans->pluck('performance_indicator_id')->all();
        $ouFundSourceCounts = $defaultOuId
            ? Bed2Plan::where('operating_unit_id', $defaultOuId)
                ->where('year', $year)
                ->selectRaw('fund_source_id, COUNT(*) as row_count')
                ->groupBy('fund_source_id')
                ->pluck('row_count', 'fund_source_id')
                ->all()
            : [];
        $overallComment = $defaultOuId
            ? Bed2DraftComment::with('user')
                ->where('operating_unit_id', $defaultOuId)
                ->where('year', $year)
                ->where('fund_source_id', $selectedFundSourceId)
                ->first()
            : null;

        $catalog = $paps->map(function ($pap) {
            $activities = $pap->performanceIndicators
                ->groupBy(function ($ind) {
                    return $ind->activity ? trim($ind->activity) : ($ind->name ? trim($ind->name) : 'General Activity');
                })
                ->map(function ($indByAct, $actName) use ($pap) {
                    return [
                        'name' => $actName,
                        'pap_name' => $pap->name,
                        'sub_program' => $indByAct->first()?->sub_program ? trim($indByAct->first()->sub_program) : null,
                        'operating_unit_ids' => $indByAct->pluck('operating_unit_id')->filter()->unique()->values()->all(),
                        'indicators' => $indByAct->map(function ($ind) {
                            return [
                                'id' => $ind->id,
                                'code' => $ind->code,
                                'name' => $ind->name,
                                'sub_group' => $ind->sub_group,
                                'sub_activity' => $ind->sub_activity,
                                'operating_unit_id' => $ind->operating_unit_id,
                            ];
                        })->values()->all(),
                    ];
                })->values();

            // Include the PAP title (e.g. Modernization and Strengthening...) as an activity option
            if ($pap->name && ! $activities->contains('name', $pap->name)) {
                $activities->prepend([
                    'name' => $pap->name,
                    'pap_name' => $pap->name,
                    'sub_program' => $pap->category,
                    'operating_unit_ids' => $pap->performanceIndicators->pluck('operating_unit_id')->filter()->unique()->values()->all(),
                    'indicators' => [],
                ]);
            }

            return [
                'id' => $pap->id,
                'code' => $pap->code,
                'name' => $pap->name,
                'category' => $pap->category ?: 'III. Operations',
                'program_name' => $pap->category ?: $pap->name,
                'activities' => $activities->values()->all(),
                'operating_unit_ids' => $pap->performanceIndicators->pluck('operating_unit_id')->filter()->unique()->values()->all(),
            ];
        })->values();

        return view('bed2-plans.create', compact(
            'operatingUnits',
            'fundSources',
            'selectedFundSource',
            'selectedFundSourceId',
            'ouFundSourceCounts',
            'paps',
            'defaultOuId',
            'year',
            'categories',
            'existingPlans',
            'existingIndicatorIds',
            'catalog',
            'overallComment',
            'isPrivileged',
            'hasLockedPlans',
            'lockedStatusLabels',
            'isSheetLockedForUser'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $ouId = $isPrivileged ? $request->input('operating_unit_id') : $currentUser->operating_unit_id;
        // 1. Batch Multi-Plan Creation (Smart Spreadsheet Grid)
        if ($request->has('plans') && is_array($request->input('plans'))) {
            $validated = $request->validate([
                'operating_unit_id' => [
                    $isPrivileged ? 'required' : 'nullable',
                    'exists:operating_units,id',
                ],
                'year' => ['required', 'integer', 'min:2020', 'max:2050'],
                'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
                'plans' => ['required', 'array', 'min:1'],
                'plans.*.pap_id' => ['nullable'],
                'plans.*.program_name' => ['nullable', 'string', 'max:500'],
                'plans.*.performance_indicator_id' => ['nullable'],
                'plans.*.indicator_code' => ['nullable', 'string', 'max:50'],
                'plans.*.sub_program' => ['nullable', 'string', 'max:500'],
                'plans.*.sub_group' => ['nullable', 'string', 'max:500'],
                'plans.*.activity' => ['nullable', 'string', 'max:500'],
                'plans.*.sub_activity' => ['nullable', 'string', 'max:1000'],
                'plans.*.indicator_name' => ['nullable', 'string', 'max:1000'],
                'plans.*.indicator_type' => ['nullable', 'in:output,outcome'],
                'plans.*.annual_target' => ['required', 'numeric', 'min:0'],
                'plans.*.target_mode' => ['nullable', 'in:cumulative,maintained'],
                'plans.*.m1_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m2_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m3_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m4_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m5_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m6_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m7_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m8_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m9_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m10_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m11_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.m12_target' => ['nullable', 'numeric', 'min:0'],
                'plans.*.remarks' => ['nullable', 'string', 'max:1000'],
            ]);
            $targetYear = (int) $validated['year'];
            $fundSourceId = FundSource::resolveId(! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null);
            $hasLockedPlans = Bed2Plan::where('operating_unit_id', $ouId)
                ->where('year', $targetYear)
                ->where('fund_source_id', $fundSourceId)
                ->whereNotIn('status', ['draft', 'returned'])
                ->exists();

            if (! $isPrivileged && $hasLockedPlans) {
                return back()->with('error', 'This Funding Source BED-2 is already submitted or approved and cannot be modified by encoders. Switch to another Funding Source or wait for revision return.');
            }

            $createdCount = 0;
            $preservedLockedCount = 0;
            foreach ($validated['plans'] as $planData) {
                // Resolve or create PAP if pap_id is null or empty
                $papId = ! empty($planData['pap_id']) ? (int) $planData['pap_id'] : null;
                $progName = trim($planData['program_name'] ?? '');
                if (! $papId && $progName !== '') {
                    $cleanCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $progName), 0, 8));
                    $code = 'PAP-'.($cleanCode ?: 'GEN').'-'.substr(uniqid(), -4);
                    $pap = PAP::firstOrCreate(
                        ['name' => $progName],
                        [
                            'code' => $code,
                            'category' => $progName,
                            'is_active' => true,
                        ]
                    );
                    $papId = $pap->id;
                } elseif ($papId) {
                    $pap = PAP::find($papId);
                } else {
                    $pap = PAP::firstOrCreate(
                        ['name' => 'General Operations'],
                        ['code' => 'PAP-GEN', 'category' => 'Operations', 'is_active' => true]
                    );
                    $papId = $pap->id;
                }

                // Resolve or create Performance Indicator
                $indId = ! empty($planData['performance_indicator_id']) ? (int) $planData['performance_indicator_id'] : null;
                $previousScopedPlan = null;
                if (! $indId) {
                    $indCode = ! empty($planData['indicator_code'])
                        ? strtoupper(trim($planData['indicator_code']))
                        : ($pap ? $pap->code.'-IND-'.(PerformanceIndicator::where('pap_id', $papId)->count() + 1) : 'IND-'.uniqid());
                    $indicator = PerformanceIndicator::firstOrCreate(
                        [
                            'pap_id' => $papId,
                            'operating_unit_id' => $ouId,
                            'sub_program' => ! empty($planData['sub_program']) ? trim($planData['sub_program']) : null,
                            'sub_group' => ! empty($planData['sub_group']) ? trim($planData['sub_group']) : null,
                            'activity' => ! empty($planData['activity']) ? trim($planData['activity']) : null,
                            'sub_activity' => ! empty($planData['sub_activity']) ? trim($planData['sub_activity']) : null,
                            'name' => trim($planData['indicator_name'] ?? 'Key Indicator'),
                        ],
                        [
                            'code' => $indCode,
                            'type' => $planData['indicator_type'] ?? 'output',
                            'is_active' => true,
                        ]
                    );
                    $indId = $indicator->id;
                } else {
                    $indicator = PerformanceIndicator::find($indId);
                    if ($indicator) {
                        $indUpdates = [];
                        if (array_key_exists('sub_program', $planData)) {
                            $indUpdates['sub_program'] = $planData['sub_program'] ? trim($planData['sub_program']) : null;
                        }
                        if (array_key_exists('sub_group', $planData)) {
                            $indUpdates['sub_group'] = $planData['sub_group'] ? trim($planData['sub_group']) : null;
                        }
                        if (array_key_exists('activity', $planData)) {
                            $indUpdates['activity'] = $planData['activity'] ? trim($planData['activity']) : null;
                        }
                        if (array_key_exists('sub_activity', $planData)) {
                            $indUpdates['sub_activity'] = $planData['sub_activity'] ? trim($planData['sub_activity']) : null;
                        }
                        if (! empty($planData['indicator_name'])) {
                            $indUpdates['name'] = trim($planData['indicator_name']);
                        }

                        $actualChanges = [];
                        foreach ($indUpdates as $field => $value) {
                            $currentValue = $indicator->{$field};
                            $normalizedCurrent = ($currentValue !== null && $currentValue !== '') ? trim((string) $currentValue) : null;
                            if ($normalizedCurrent !== $value) {
                                $actualChanges[$field] = $value;
                            }
                        }

                        if (! empty($actualChanges)) {
                            $isSharedWithOtherPlan = Bed2Plan::where('performance_indicator_id', $indicator->id)
                                ->where(function ($q) use ($ouId, $targetYear, $fundSourceId): void {
                                    $q->where('operating_unit_id', '!=', $ouId)
                                        ->orWhere('year', '!=', $targetYear)
                                        ->orWhere('fund_source_id', '!=', $fundSourceId);
                                })
                                ->exists();

                            if (! $isSharedWithOtherPlan) {
                                $indicator->update($actualChanges);
                            } else {
                                $previousScopedPlan = Bed2Plan::where('operating_unit_id', $ouId)
                                    ->where('performance_indicator_id', $indicator->id)
                                    ->where('year', $targetYear)
                                    ->where('fund_source_id', $fundSourceId)
                                    ->first();

                                $mergedLookup = [
                                    'pap_id' => $papId,
                                    'operating_unit_id' => $ouId,
                                    'sub_program' => array_key_exists('sub_program', $indUpdates) ? $indUpdates['sub_program'] : $indicator->sub_program,
                                    'sub_group' => array_key_exists('sub_group', $indUpdates) ? $indUpdates['sub_group'] : $indicator->sub_group,
                                    'activity' => array_key_exists('activity', $indUpdates) ? $indUpdates['activity'] : $indicator->activity,
                                    'sub_activity' => array_key_exists('sub_activity', $indUpdates) ? $indUpdates['sub_activity'] : $indicator->sub_activity,
                                    'name' => $indUpdates['name'] ?? $indicator->name,
                                ];

                                $clonedIndicator = PerformanceIndicator::firstOrCreate(
                                    $mergedLookup,
                                    [
                                        'code' => ($pap ? $pap->code.'-IND-' : 'IND-').strtoupper(Str::random(6)),
                                        'type' => $planData['indicator_type'] ?? $indicator->type ?? 'output',
                                        'is_active' => true,
                                    ]
                                );
                                $indId = $clonedIndicator->id;
                            }
                        }
                    }
                }
                $mTargets = [];
                for ($i = 1; $i <= 12; $i++) {
                    $mTargets["m{$i}_target"] = (float) ($planData["m{$i}_target"] ?? 0);
                }
                $targetMode = $planData['target_mode'] ?? Bed2Plan::MODE_CUMULATIVE;
                $qTargets = Bed2Plan::computeQuarterTargets($mTargets, $targetMode);

                $existingPlan = Bed2Plan::where('operating_unit_id', $ouId)
                    ->where('performance_indicator_id', $indId)
                    ->where('year', $targetYear)
                    ->where('fund_source_id', $fundSourceId)
                    ->first()
                    ?? $previousScopedPlan;

                $preserveLockedStatus = $isPrivileged && $existingPlan && ! $existingPlan->isEditable();
                $targetStatus = $preserveLockedStatus ? $existingPlan->status : 'draft';
                if ($preserveLockedStatus) {
                    $preservedLockedCount++;
                }
                $targetSubmittedBy = ($existingPlan && $existingPlan->submitted_by)
                    ? $existingPlan->submitted_by
                    : $currentUser->id;

                $planAttributes = [
                    'pap_id' => $papId,
                    'performance_indicator_id' => $indId,
                    'annual_target' => (float) $planData['annual_target'],
                    'target_mode' => $targetMode,
                    'q1_target' => $qTargets['q1_target'],
                    'q2_target' => $qTargets['q2_target'],
                    'q3_target' => $qTargets['q3_target'],
                    'q4_target' => $qTargets['q4_target'],
                    'm1_target' => $mTargets['m1_target'],
                    'm2_target' => $mTargets['m2_target'],
                    'm3_target' => $mTargets['m3_target'],
                    'm4_target' => $mTargets['m4_target'],
                    'm5_target' => $mTargets['m5_target'],
                    'm6_target' => $mTargets['m6_target'],
                    'm7_target' => $mTargets['m7_target'],
                    'm8_target' => $mTargets['m8_target'],
                    'm9_target' => $mTargets['m9_target'],
                    'm10_target' => $mTargets['m10_target'],
                    'm11_target' => $mTargets['m11_target'],
                    'm12_target' => $mTargets['m12_target'],
                    'remarks' => $planData['remarks'] ?? null,
                    'status' => $targetStatus,
                    'submitted_by' => $targetSubmittedBy,
                ];

                if ($existingPlan) {
                    $existingPlan->update($planAttributes);
                    $plan = $existingPlan;
                } else {
                    $plan = Bed2Plan::create(array_merge([
                        'operating_unit_id' => $ouId,
                        'year' => $targetYear,
                        'fund_source_id' => $fundSourceId,
                    ], $planAttributes));
                }

                $createdCount++;
            }
            try {
                AuditLog::record(
                    action: 'bed2.batch_created',
                    auditable: OperatingUnit::find($ouId),
                    newValues: [
                        'count' => $createdCount,
                        'year' => $targetYear,
                        'operating_unit_id' => $ouId,
                        'fund_source_id' => $fundSourceId,
                    ],
                    request: $request
                );
            } catch (Throwable $e) {
                report($e);
            }

            $statusMessage = $preservedLockedCount > 0
                ? "Successfully saved {$createdCount} target plan(s) (existing review/approval statuses preserved)."
                : "Successfully encoded {$createdCount} target plan(s) in Draft status!";

            return redirect()->route('bed2-plans.index', [
                'year' => $targetYear,
                'operating_unit_id' => $ouId,
                'fund_source_id' => $fundSourceId,
            ])->with('status', $statusMessage);
        }
        $singleFundSourceId = FundSource::resolveId($request->filled('fund_source_id') ? (int) $request->input('fund_source_id') : null);
        // 2. Single Plan Creation (Legacy / Fallback)
        $validated = $request->validate([
            'operating_unit_id' => [
                $isPrivileged ? 'required' : 'nullable',
                'exists:operating_units,id',
            ],
            'pap_id' => ['required', 'exists:paps,id'],
            'performance_indicator_id' => [
                'required',
                'exists:performance_indicators,id',
                Rule::unique('bed2_plans')->where(function ($query) use ($ouId, $request, $singleFundSourceId) {
                    return $query->where('operating_unit_id', $ouId)
                        ->where('year', $request->input('year'))
                        ->where('fund_source_id', $singleFundSourceId);
                }),
            ],
            'year' => ['required', 'integer', 'min:2020', 'max:2050'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
            'annual_target' => ['required', 'numeric', 'min:0'],
            'target_mode' => ['nullable', 'in:cumulative,maintained'],
            'm1_target' => ['nullable', 'numeric', 'min:0'],
            'm2_target' => ['nullable', 'numeric', 'min:0'],
            'm3_target' => ['nullable', 'numeric', 'min:0'],
            'm4_target' => ['nullable', 'numeric', 'min:0'],
            'm5_target' => ['nullable', 'numeric', 'min:0'],
            'm6_target' => ['nullable', 'numeric', 'min:0'],
            'm7_target' => ['nullable', 'numeric', 'min:0'],
            'm8_target' => ['nullable', 'numeric', 'min:0'],
            'm9_target' => ['nullable', 'numeric', 'min:0'],
            'm10_target' => ['nullable', 'numeric', 'min:0'],
            'm11_target' => ['nullable', 'numeric', 'min:0'],
            'm12_target' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ], [
            'performance_indicator_id.unique' => 'A BED-2 plan for this Performance Indicator, Operating Unit, and Funding Source already exists for the selected year.',
        ]);

        $hasLockedPlans = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', (int) $validated['year'])
            ->where('fund_source_id', $singleFundSourceId)
            ->whereNotIn('status', ['draft', 'returned'])
            ->exists();

        if (! $isPrivileged && $hasLockedPlans) {
            return back()->with('error', 'This Funding Source BED-2 is already submitted or approved and cannot be modified by encoders.');
        }

        $mTargets = [];
        for ($i = 1; $i <= 12; $i++) {
            $mTargets["m{$i}_target"] = (float) ($validated["m{$i}_target"] ?? 0);
        }
        $targetMode = $validated['target_mode'] ?? Bed2Plan::MODE_CUMULATIVE;
        $qTargets = Bed2Plan::computeQuarterTargets($mTargets, $targetMode);
        $plan = Bed2Plan::create(array_merge($validated, $mTargets, $qTargets, [
            'operating_unit_id' => $ouId,
            'fund_source_id' => $singleFundSourceId,
            'target_mode' => $targetMode,
            'status' => 'draft',
            'submitted_by' => $currentUser->id,
        ]));
        try {
            AuditLog::record(
                action: 'bed2.created',
                auditable: $plan,
                newValues: [
                    'operating_unit_id' => $plan->operating_unit_id,
                    'performance_indicator_id' => $plan->performance_indicator_id,
                    'year' => $plan->year,
                    'annual_target' => $plan->annual_target,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('bed2-plans.show', $plan)
            ->with('status', 'BED-2 Target Plan created successfully in Draft status.');
    }

    /**
     * Display the specified BED-2 plan dossier.
     */
    public function show(Bed2Plan $bed2Plan): View
    {
        $this->authorizeView($bed2Plan);
        $bed2Plan->load([
            'operatingUnit',
            'pap',
            'performanceIndicator',
            'submittedBy',
            'headApprovedBy',
            'pmoApprovedBy',
            'comments.user',
        ]);

        $hasReviewComments = $this->hasPendingReviewComments(collect([$bed2Plan]));

        return view('bed2-plans.show', compact('bed2Plan', 'hasReviewComments'));
    }

    /**
     * Show the form for editing the specified BED-2 plan.
     */
    public function edit(Bed2Plan $bed2Plan): View
    {
        $this->authorizeEdit($bed2Plan);
        $bed2Plan->load(['operatingUnit', 'pap', 'performanceIndicator', 'comments.user']);

        return view('bed2-plans.edit', compact('bed2Plan'));
    }

    /**
     * Update the specified BED-2 plan in storage.
     */
    public function update(Request $request, Bed2Plan $bed2Plan): RedirectResponse
    {
        $this->authorizeEdit($bed2Plan);
        $validated = $request->validate([
            'annual_target' => ['required', 'numeric', 'min:0'],
            'target_mode' => ['nullable', 'in:cumulative,maintained'],
            'm1_target' => ['nullable', 'numeric', 'min:0'],
            'm2_target' => ['nullable', 'numeric', 'min:0'],
            'm3_target' => ['nullable', 'numeric', 'min:0'],
            'm4_target' => ['nullable', 'numeric', 'min:0'],
            'm5_target' => ['nullable', 'numeric', 'min:0'],
            'm6_target' => ['nullable', 'numeric', 'min:0'],
            'm7_target' => ['nullable', 'numeric', 'min:0'],
            'm8_target' => ['nullable', 'numeric', 'min:0'],
            'm9_target' => ['nullable', 'numeric', 'min:0'],
            'm10_target' => ['nullable', 'numeric', 'min:0'],
            'm11_target' => ['nullable', 'numeric', 'min:0'],
            'm12_target' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);
        $oldValues = [
            'annual_target' => $bed2Plan->annual_target,
            'q1_target' => $bed2Plan->q1_target,
            'q2_target' => $bed2Plan->q2_target,
            'q3_target' => $bed2Plan->q3_target,
            'q4_target' => $bed2Plan->q4_target,
        ];
        $mTargets = [];
        for ($i = 1; $i <= 12; $i++) {
            $mTargets["m{$i}_target"] = (float) ($validated["m{$i}_target"] ?? 0);
        }
        $targetMode = $validated['target_mode'] ?? $bed2Plan->target_mode ?? Bed2Plan::MODE_CUMULATIVE;
        $qTargets = Bed2Plan::computeQuarterTargets($mTargets, $targetMode);
        $bed2Plan->update(array_merge($validated, $mTargets, $qTargets, [
            'target_mode' => $targetMode,
        ]));
        $q1 = $qTargets['q1_target'];
        $q2 = $qTargets['q2_target'];
        $q3 = $qTargets['q3_target'];
        $q4 = $qTargets['q4_target'];
        try {
            AuditLog::record(
                action: 'bed2.updated',
                auditable: $bed2Plan,
                oldValues: $oldValues,
                newValues: [
                    'annual_target' => $bed2Plan->annual_target,
                    'q1_target' => $q1,
                    'q2_target' => $q2,
                    'q3_target' => $q3,
                    'q4_target' => $q4,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('bed2-plans.show', $bed2Plan)
            ->with('status', 'BED-2 Target Plan updated successfully.');
    }

    /**
     * Remove the specified BED-2 plan from storage.
     */
    public function destroy(Bed2Plan $bed2Plan): RedirectResponse|JsonResponse
    {
        $this->authorizeEdit($bed2Plan);

        if (! in_array($bed2Plan->status, ['draft', 'returned'])) {
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json(['error' => 'Only draft or returned plans can be deleted.'], 422);
            }

            return back()->with('error', 'Only draft or returned plans can be deleted.');
        }
        try {
            AuditLog::record(
                action: 'bed2.deleted',
                auditable: $bed2Plan,
                oldValues: [
                    'operating_unit_id' => $bed2Plan->operating_unit_id,
                    'performance_indicator_id' => $bed2Plan->performance_indicator_id,
                    'year' => $bed2Plan->year,
                ],
                request: request()
            );
        } catch (Throwable $e) {
            report($e);
        }
        $bed2Plan->delete();
        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'BED-2 Target Plan deleted.']);
        }

        return redirect()->route('bed2-plans.index')
            ->with('status', 'BED-2 Target Plan deleted.');
    }

    /**
     * Batch delete draft or returned plans.
     */
    public function batchDestroy(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $validated = $request->validate([
            'plan_ids' => ['required', 'array'],
            'plan_ids.*' => ['integer', 'exists:bed2_plans,id'],
        ]);
        $plans = Bed2Plan::whereIn('id', $validated['plan_ids'])->get();
        $deletedCount = 0;
        foreach ($plans as $plan) {
            $isOwner = $plan->operating_unit_id === $currentUser->operating_unit_id;
            $isPmo = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
            if (($isOwner || $isPmo) && in_array($plan->status, ['draft', 'returned'])) {
                try {
                    AuditLog::record(
                        action: 'bed2.deleted',
                        auditable: $plan,
                        oldValues: [
                            'operating_unit_id' => $plan->operating_unit_id,
                            'performance_indicator_id' => $plan->performance_indicator_id,
                            'year' => $plan->year,
                        ],
                        request: $request
                    );
                } catch (Throwable $e) {
                    report($e);
                }
                $plan->delete();
                $deletedCount++;
            }
        }

        return back()->with('status', "{$deletedCount} BED-2 target plan row(s) deleted successfully.");
    }

    public function submitToHead(Bed2Plan $bed2Plan): RedirectResponse
    {
        $this->authorizeEdit($bed2Plan);
        if (! in_array($bed2Plan->status, ['draft', 'returned'])) {
            return back()->with('error', 'Only draft or returned plans can be submitted to the Division Chief.');
        }
        if (! $bed2Plan->isBalanced()) {
            $variance = $bed2Plan->balanceVariance();
            $detail = $variance > 0
                ? 'under-allocated by '.number_format($variance, 2)
                : 'over-allocated by '.number_format(abs($variance), 2);

            return back()->with('error', "Cannot submit plan: Monthly targets do not balance with the annual commitment ({$detail}). Please edit targets so monthly totals equal annual target.");
        }
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $bed2Plan->update([
            'status' => 'submitted_to_head',
            'submitted_by' => $currentUser->id,
        ]);
        try {
            AuditLog::record(
                action: 'bed2.submitted_to_head',
                auditable: $bed2Plan,
                newValues: ['status' => 'submitted_to_head'],
                request: request()
            );
        } catch (Throwable $e) {
            report($e);
        }

        $bed2Plan->loadMissing(['operatingUnit.divisionChief', 'pap', 'performanceIndicator']);
        if ($bed2Plan->operatingUnit) {
            $this->notifyDivisionChiefsOfSubmission(
                operatingUnit: $bed2Plan->operatingUnit,
                submittedBy: $currentUser,
                year: (int) $bed2Plan->year,
                planCount: 1,
                totalAnnualTarget: (float) $bed2Plan->annual_target,
                bed2Plan: $bed2Plan
            );
        }

        return back()->with('status', 'Target plan submitted to Division Chief for endorsement.');
    }

    /**
     * Division Chief endorses plan to PMO.
     */
    public function headApprove(Bed2Plan $bed2Plan): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (! $currentUser->hasRole('ou-head') && ! $currentUser->hasAnyRole(['superadmin', 'admin'])) {
            abort(403, 'Only the Division Chief or Administrator can endorse this plan.');
        }

        if ($currentUser->hasRole('ou-head') && $bed2Plan->operating_unit_id !== $currentUser->operating_unit_id) {
            abort(403, 'You may only endorse plans belonging to your assigned Operating Unit.');
        }

        if ($bed2Plan->status !== 'submitted_to_head') {
            return back()->with('error', 'Plan must be under division review to be endorsed.');
        }

        if (! $bed2Plan->isBalanced()) {
            return back()->with('error', 'Cannot endorse plan to PMO: Target allocation is unbalanced. Please return it to encoder for revision.');
        }

        if ($this->hasPendingReviewComments(collect([$bed2Plan]))) {
            return back()->with('error', 'Cannot endorse plan to PMO: Review comments are present. Clear all comments or return the BED-2 to encoder for revision.');
        }

        $bed2Plan->update([
            'status' => 'head_approved',
            'head_approved_by' => $currentUser->id,
        ]);

        try {
            AuditLog::record(
                action: 'bed2.head_approved',
                auditable: $bed2Plan,
                newValues: ['status' => 'head_approved'],
                request: request()
            );
        } catch (Throwable $e) {
            report($e);
        }

        if ($ou = $bed2Plan->operatingUnit) {
            $this->notifyBed2WorkflowEvent(
                event: 'endorsed',
                unit: $ou,
                actor: $currentUser,
                year: (int) $bed2Plan->year,
                planCount: 1,
                totalAnnualTarget: (float) $bed2Plan->annual_target,
                singlePlan: $bed2Plan
            );
        }

        return back()->with('status', 'Target plan endorsed and forwarded to PMO for final validation.');
    }

    public function returnPlan(Request $request, Bed2Plan $bed2Plan): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        $validated = $request->validate([
            'remarks' => ['required', 'string', 'max:1000'],
        ]);

        $stage = $currentUser->hasRole('ou-head') ? 'Division Chief' : 'PMO';
        $rawRemarks = trim((string) $validated['remarks']);
        $bed2Plan->update([
            'status' => 'returned',
            'remarks' => "Returned by {$stage}: {$rawRemarks}",
        ]);
        if (($currentUser->hasAnyRole(['ou-head', 'superadmin', 'admin', 'evaluator']) || $currentUser->can('bed2.return')) && $rawRemarks !== '') {
            Bed2DraftComment::updateOrCreate(
                [
                    'operating_unit_id' => $bed2Plan->operating_unit_id,
                    'year' => $bed2Plan->year,
                    'fund_source_id' => FundSource::resolveId($bed2Plan->fund_source_id),
                ],
                [
                    'user_id' => $currentUser->id,
                    'comment' => $rawRemarks,
                ]
            );
        }
        try {
            AuditLog::record(
                action: 'bed2.returned',
                auditable: $bed2Plan,
                newValues: ['status' => 'returned', 'remarks' => $bed2Plan->remarks],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        if ($ou = $bed2Plan->operatingUnit) {
            $this->notifyBed2WorkflowEvent(
                event: 'returned',
                unit: $ou,
                actor: $currentUser,
                year: (int) $bed2Plan->year,
                planCount: 1,
                totalAnnualTarget: (float) $bed2Plan->annual_target,
                singlePlan: $bed2Plan,
                stage: $stage,
                remarks: $rawRemarks
            );
        }

        return back()->with('status', 'Target plan returned to Encoder for revision.');
    }

    public function pmoApprove(Bed2Plan $bed2Plan): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator'])) {
            abort(403, 'Only PMO Administrators or Evaluators can approve and lock baseline targets.');
        }
        if (! in_array($bed2Plan->status, ['head_approved', 'submitted_to_head'])) {
            return back()->with('error', 'Plan is not in a valid stage for PMO approval.');
        }
        if (! $bed2Plan->isBalanced()) {
            return back()->with('error', 'Cannot approve baseline: Target allocation is unbalanced.');
        }
        if ($this->hasPendingReviewComments(collect([$bed2Plan]))) {
            return back()->with('error', 'Cannot approve plan: Review comments are present. Clear all comments or return the BED-2 for revision.');
        }
        $bed2Plan->update([
            'status' => 'approved',
            'pmo_approved_by' => $currentUser->id,
        ]);
        try {
            AuditLog::record(
                action: 'bed2.approved',
                auditable: $bed2Plan,
                newValues: ['status' => 'approved'],
                request: request()
            );
        } catch (Throwable $e) {
            report($e);
        }

        if ($ou = $bed2Plan->operatingUnit) {
            $this->notifyBed2WorkflowEvent(
                event: 'approved',
                unit: $ou,
                actor: $currentUser,
                year: (int) $bed2Plan->year,
                planCount: 1,
                totalAnnualTarget: (float) $bed2Plan->annual_target,
                singlePlan: $bed2Plan
            );
        }

        return back()->with('status', 'Target plan approved! Annual baseline is now officially locked for accomplishment reporting.');
    }

    /**
     * Dry-run preview for Start-of-Year BED-2 target initialization.
     */
    public function previewRollover(Request $request): JsonResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2099'],
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
            'source_year' => ['nullable', 'integer', 'min:2020', 'max:2099'],
            'copy_targets' => ['nullable', 'boolean'],
        ]);

        $targetYear = (int) $validated['year'];
        $fundSourceId = FundSource::resolveId(! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null);
        $sourceYear = (int) ($validated['source_year'] ?? ($targetYear - 1));
        $copyTargets = $request->boolean('copy_targets', false);
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id']))
            ? (int) $validated['operating_unit_id']
            : $currentUser->operating_unit_id;

        if (! $ouId) {
            return response()->json(['message' => 'Please specify an operating unit to preview.'], 422);
        }

        $plan = $this->computeRolloverPlan((int) $ouId, $targetYear, $sourceYear, $fundSourceId, $copyTargets);

        return response()->json([
            'operating_unit' => "{$plan['operating_unit']->name} ({$plan['operating_unit']->code})",
            'fund_source' => $plan['fund_source'] ? "[{$plan['fund_source']->code}] {$plan['fund_source']->name}" : FundSource::DEFAULT_CODE,
            'target_year' => $targetYear,
            'source_label' => $plan['source_label'],
            'copy_targets' => $copyTargets,
            'will_create_count' => $plan['will_create_count'],
            'already_exists_count' => $plan['already_exists_count'],
            'sample_indicators' => $plan['sample_indicators'],
        ]);
    }

    public function rolloverYear(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2099'],
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
            'source_year' => ['nullable', 'integer', 'min:2020', 'max:2099'],
            'copy_targets' => ['nullable', 'boolean'],
        ]);
        $targetYear = (int) $validated['year'];
        $fundSourceId = FundSource::resolveId(! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null);
        $sourceYear = (int) ($validated['source_year'] ?? ($targetYear - 1));
        $copyTargets = $request->boolean('copy_targets', false);
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id']))
            ? (int) $validated['operating_unit_id']
            : $currentUser->operating_unit_id;
        if (! $ouId) {
            return back()->with('error', 'Please specify an operating unit to initialize.');
        }

        $plan = $this->computeRolloverPlan((int) $ouId, $targetYear, $sourceYear, $fundSourceId, $copyTargets);
        $operatingUnit = $plan['operating_unit'];
        $indicatorsToCreate = $plan['records'];

        if ($indicatorsToCreate->isEmpty()) {
            return back()->with('status', "All performance indicators are already initialized for {$operatingUnit->name} in FY {$targetYear}.");
        }

        $now = now();
        $records = $indicatorsToCreate->map(function (array $item) use ($ouId, $targetYear, $fundSourceId, $now): array {
            return array_merge($item, [
                'operating_unit_id' => $ouId,
                'year' => $targetYear,
                'fund_source_id' => $fundSourceId,
                'status' => 'draft',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        })->all();
        Bed2Plan::insert($records);

        try {
            AuditLog::record(
                action: 'bed2.rollover',
                auditable: $operatingUnit,
                newValues: [
                    'year' => $targetYear,
                    'source_year' => $plan['used_source_plans'] ? $sourceYear : 'catalog',
                    'count' => count($records),
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return back()->with('status', 'Successfully initialized '.count($records)." indicator target rows for {$operatingUnit->name} (FY {$targetYear}) from {$plan['source_label']}!");
    }

    /**
     * Compute rollover candidate rows and skip counts without mutating the database.
     *
     * @return array<string, mixed>
     */
    private function computeRolloverPlan(
        int $ouId,
        int $targetYear,
        int $sourceYear,
        int $fundSourceId,
        bool $copyTargets,
    ): array {
        $operatingUnit = OperatingUnit::findOrFail($ouId);
        $fundSource = FundSource::find($fundSourceId);

        $existingIndicatorIds = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', $targetYear)
            ->where('fund_source_id', $fundSourceId)
            ->pluck('performance_indicator_id')
            ->all();

        $sourcePlans = Bed2Plan::with('performanceIndicator')
            ->where('operating_unit_id', $ouId)
            ->where('year', $sourceYear)
            ->where('fund_source_id', $fundSourceId)
            ->get();

        $records = collect();
        $sampleIndicators = [];
        $alreadyExistsCount = 0;

        if ($sourcePlans->isNotEmpty()) {
            foreach ($sourcePlans as $src) {
                if (in_array($src->performance_indicator_id, $existingIndicatorIds, true)) {
                    $alreadyExistsCount++;

                    continue;
                }
                $records->push([
                    'pap_id' => $src->pap_id,
                    'performance_indicator_id' => $src->performance_indicator_id,
                    'target_mode' => $src->target_mode ?: Bed2Plan::MODE_CUMULATIVE,
                    'annual_target' => $copyTargets ? $src->annual_target : 0,
                    'q1_target' => $copyTargets ? $src->q1_target : 0,
                    'q2_target' => $copyTargets ? $src->q2_target : 0,
                    'q3_target' => $copyTargets ? $src->q3_target : 0,
                    'q4_target' => $copyTargets ? $src->q4_target : 0,
                    'm1_target' => $copyTargets ? $src->m1_target : 0,
                    'm2_target' => $copyTargets ? $src->m2_target : 0,
                    'm3_target' => $copyTargets ? $src->m3_target : 0,
                    'm4_target' => $copyTargets ? $src->m4_target : 0,
                    'm5_target' => $copyTargets ? $src->m5_target : 0,
                    'm6_target' => $copyTargets ? $src->m6_target : 0,
                    'm7_target' => $copyTargets ? $src->m7_target : 0,
                    'm8_target' => $copyTargets ? $src->m8_target : 0,
                    'm9_target' => $copyTargets ? $src->m9_target : 0,
                    'm10_target' => $copyTargets ? $src->m10_target : 0,
                    'm11_target' => $copyTargets ? $src->m11_target : 0,
                    'm12_target' => $copyTargets ? $src->m12_target : 0,
                ]);
                if (count($sampleIndicators) < 8) {
                    $sampleIndicators[] = $src->performanceIndicator?->name ?? "Indicator #{$src->performance_indicator_id}";
                }
            }
        } else {
            $activeIndicators = PerformanceIndicator::where('is_active', true)->get();
            foreach ($activeIndicators as $ind) {
                if (in_array($ind->id, $existingIndicatorIds, true)) {
                    $alreadyExistsCount++;

                    continue;
                }
                $records->push([
                    'pap_id' => $ind->pap_id,
                    'performance_indicator_id' => $ind->id,
                    'target_mode' => Bed2Plan::MODE_CUMULATIVE,
                    'annual_target' => 0,
                    'q1_target' => 0,
                    'q2_target' => 0,
                    'q3_target' => 0,
                    'q4_target' => 0,
                    'm1_target' => 0,
                    'm2_target' => 0,
                    'm3_target' => 0,
                    'm4_target' => 0,
                    'm5_target' => 0,
                    'm6_target' => 0,
                    'm7_target' => 0,
                    'm8_target' => 0,
                    'm9_target' => 0,
                    'm10_target' => 0,
                    'm11_target' => 0,
                    'm12_target' => 0,
                ]);
                if (count($sampleIndicators) < 8) {
                    $sampleIndicators[] = $ind->name;
                }
            }
        }

        return [
            'operating_unit' => $operatingUnit,
            'fund_source' => $fundSource,
            'used_source_plans' => $sourcePlans->isNotEmpty(),
            'source_label' => $sourcePlans->isNotEmpty() ? "FY {$sourceYear}" : 'the Active Bureau Catalog',
            'will_create_count' => $records->count(),
            'already_exists_count' => $alreadyExistsCount,
            'sample_indicators' => $sampleIndicators,
            'records' => $records,
        ];
    }

    public function batchSubmitHead(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $validated = $request->validate([
            'year' => ['required', 'integer'],
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
        ]);
        $year = (int) $validated['year'];
        $fundSourceId = ! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null;
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id'])) ? (int) $validated['operating_unit_id'] : $currentUser->operating_unit_id;
        $plansQuery = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->whereIn('status', ['draft', 'returned']);
        if ($fundSourceId) {
            $plansQuery->where('fund_source_id', $fundSourceId);
        }
        $plans = $plansQuery->get();
        if ($plans->isEmpty()) {
            return back()->with('error', 'No draft or returned plans found for submission.');
        }
        if ($this->hasAmbiguousFundSources($plans, $fundSourceId)) {
            return back()->with('error', $this->ambiguousFundSourceErrorMessage($plans, 'submit BED-2 plans'));
        }
        $unbalancedPlans = $plans->filter(fn (Bed2Plan $p) => ! $p->isBalanced());
        if ($unbalancedPlans->isNotEmpty()) {
            $unbalancedCount = $unbalancedPlans->count();

            return back()->with('error', "Cannot submit plans: {$unbalancedCount} plan(s) are unbalanced. All monthly milestone allocations must balance with their annual target before submission.");
        }
        foreach ($plans as $plan) {
            $plan->update([
                'status' => 'submitted_to_head',
                'submitted_by' => $currentUser->id,
            ]);
        }
        try {
            AuditLog::record(
                action: 'bed2.batch_submitted_to_head',
                auditable: $plans->first(),
                newValues: ['count' => $plans->count(), 'year' => $year, 'operating_unit_id' => $ouId],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $operatingUnit = $ouId ? OperatingUnit::with('divisionChief')->find($ouId) : null;
        if ($operatingUnit) {
            $submittedFundSource = $this->resolveBatchFundSource($plans, $fundSourceId);
            $this->notifyDivisionChiefsOfSubmission(
                operatingUnit: $operatingUnit,
                submittedBy: $currentUser,
                year: $year,
                planCount: $plans->count(),
                totalAnnualTarget: (float) $plans->sum('annual_target'),
                fundSource: $submittedFundSource,
            );
        }

        return back()->with('status', "{$plans->count()} target indicators successfully submitted to Division Chief for review.");
    }

    /**
     * Batch endorse all submitted plans for an Operating Unit & Year to PMO.
     */
    public function batchHeadApprove(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (! $currentUser->can('bed2.head_endorse') && ! $currentUser->hasAnyRole(['superadmin', 'admin', 'ou-head'])) {
            abort(403, 'Unauthorized to endorse target plans to PMO.');
        }
        $validated = $request->validate([
            'year' => ['nullable', 'integer'],
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'exists:bed2_plans,id'],
        ]);
        $year = ! empty($validated['year']) ? (int) $validated['year'] : null;
        $fundSourceId = ! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null;
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin']);
        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id']))
            ? (int) $validated['operating_unit_id']
            : $currentUser->operating_unit_id;
        $query = Bed2Plan::where('status', 'submitted_to_head');
        if ($ouId) {
            $query->where('operating_unit_id', $ouId);
        }
        if ($year) {
            $query->where('year', $year);
        }
        if ($fundSourceId) {
            $query->where('fund_source_id', $fundSourceId);
        }
        if (! empty($validated['plan_ids'])) {
            $query->whereIn('id', $validated['plan_ids']);
        }
        $plans = $query->with('comments')->get();
        if ($plans->isEmpty()) {
            return back()->with('error', 'No plans pending division review found to endorse.');
        }
        if ($this->hasAmbiguousFundSources($plans, $fundSourceId)) {
            return back()->with('error', $this->ambiguousFundSourceErrorMessage($plans, 'endorse BED-2 plans'));
        }
        $unbalancedPlans = $plans->filter(fn (Bed2Plan $p) => ! $p->isBalanced());
        if ($unbalancedPlans->isNotEmpty()) {
            return back()->with('error', "Cannot endorse plans to PMO: {$unbalancedPlans->count()} plan(s) are unbalanced.");
        }
        if ($this->hasPendingReviewComments($plans, $ouId, $year, $fundSourceId)) {
            return back()->with('error', 'Cannot endorse BED-2 to PMO: Review comments are present. Clear all comments or return the BED-2 to division encoders for revision.');
        }

        foreach ($plans as $plan) {
            $plan->update([
                'status' => 'head_approved',
                'head_approved_by' => $currentUser->id,
            ]);
        }
        try {
            AuditLog::record(
                action: 'bed2.batch_head_approved',
                auditable: $plans->first(),
                newValues: ['count' => $plans->count(), 'year' => $year, 'operating_unit_id' => $ouId],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $unit = $plans->first()?->operatingUnit ?? ($ouId ? OperatingUnit::find($ouId) : null);
        $effectiveYear = $year ?: (int) ($plans->first()?->year ?? date('Y'));
        if ($unit) {
            $this->notifyBed2WorkflowEvent(
                event: 'endorsed',
                unit: $unit,
                actor: $currentUser,
                year: $effectiveYear,
                planCount: $plans->count(),
                totalAnnualTarget: (float) $plans->sum('annual_target'),
                fundSource: $this->resolveBatchFundSource($plans, $fundSourceId),
            );
        }

        return back()->with('status', "{$plans->count()} target indicators endorsed and forwarded to PMO for final validation.");
    }

    /**
     * Batch approve and lock all plans for an Operating Unit & Year (by PMO).
     */
    public function batchPmoApprove(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->can('bed2.pmo_approve') && ! $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator'])) {
            abort(403, 'Only PMO Administrators or Evaluators can approve and lock baseline targets.');
        }
        $validated = $request->validate([
            'year' => ['required', 'integer'],
            'operating_unit_id' => ['required', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
        ]);
        $year = (int) $validated['year'];
        $ouId = (int) $validated['operating_unit_id'];
        $fundSourceId = ! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null;
        $plansQuery = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->whereIn('status', ['head_approved', 'submitted_to_head', 'draft']);
        if ($fundSourceId) {
            $plansQuery->where('fund_source_id', $fundSourceId);
        }
        $plans = $plansQuery->get();
        if ($plans->isEmpty()) {
            return back()->with('error', 'No active plans found to approve for this operating unit.');
        }
        if ($this->hasAmbiguousFundSources($plans, $fundSourceId)) {
            return back()->with('error', $this->ambiguousFundSourceErrorMessage($plans, 'approve BED-2 baselines'));
        }
        $unbalancedPlans = $plans->filter(fn (Bed2Plan $p) => ! $p->isBalanced());
        if ($unbalancedPlans->isNotEmpty()) {
            return back()->with('error', "Cannot approve baselines: {$unbalancedPlans->count()} plan(s) are unbalanced.");
        }
        if ($this->hasPendingReviewComments($plans, $ouId, $year, $fundSourceId)) {
            return back()->with('error', 'Cannot approve BED-2: Review comments are present. Clear all comments or return the BED-2 for revision.');
        }
        foreach ($plans as $plan) {
            $plan->update([
                'status' => 'approved',
                'pmo_approved_by' => $currentUser->id,
            ]);
        }
        try {
            AuditLog::record(
                action: 'bed2.batch_pmo_approved',
                auditable: $plans->first(),
                newValues: ['count' => $plans->count(), 'year' => $year, 'operating_unit_id' => $ouId],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        if ($unit = OperatingUnit::find($ouId)) {
            $this->notifyBed2WorkflowEvent(
                event: 'approved',
                unit: $unit,
                actor: $currentUser,
                year: $year,
                planCount: $plans->count(),
                totalAnnualTarget: (float) $plans->sum('annual_target'),
                fundSource: $this->resolveBatchFundSource($plans, $fundSourceId),
            );
        }

        return back()->with('status', "Annual target baseline for FY {$year} locked! {$plans->count()} indicators officially approved.");
    }

    /**
     * Batch return plans for revision (by OU Head or PMO).
     */
    public function batchReturn(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->can('bed2.return') && ! $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'ou-head'])) {
            abort(403, 'Unauthorized to return target plans.');
        }
        $validated = $request->validate([
            'year' => ['nullable', 'integer'],
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'exists:bed2_plans,id'],
        ]);
        $year = ! empty($validated['year']) ? (int) $validated['year'] : null;
        $fundSourceId = ! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null;
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id']))
            ? (int) $validated['operating_unit_id']
            : $currentUser->operating_unit_id;
        $stage = $currentUser->hasRole('ou-head') ? 'Division Chief' : 'PMO';
        $rawRemarks = trim((string) ($validated['remarks'] ?? ''));
        $remarks = $rawRemarks !== '' ? "Returned by {$stage}: {$rawRemarks}" : null;

        $query = Bed2Plan::with('comments')->whereIn('status', ['submitted_to_head', 'head_approved', 'returned']);
        if ($ouId) {
            $query->where('operating_unit_id', $ouId);
        }
        if ($year) {
            $query->where('year', $year);
        }
        if ($fundSourceId) {
            $query->where('fund_source_id', $fundSourceId);
        }
        if (! empty($validated['plan_ids'])) {
            $query->whereIn('id', $validated['plan_ids']);
        }
        $plans = $query->get();
        if ($plans->isEmpty()) {
            return back()->with('error', 'No pending plans found to return for this operating unit.');
        }
        if ($this->hasAmbiguousFundSources($plans, $fundSourceId)) {
            return back()->with('error', $this->ambiguousFundSourceErrorMessage($plans, 'return BED-2 plans'));
        }

        $hasCellComments = $plans->contains(fn (Bed2Plan $plan): bool => $plan->comments->isNotEmpty());
        $effectiveOuId = $ouId ?: $plans->first()?->operating_unit_id;
        $effectiveYear = $year ?: $plans->first()?->year;
        $effectiveFundSourceId = $fundSourceId ?: FundSource::resolveId($plans->first()?->fund_source_id);
        $hasOverallComment = ($effectiveOuId && $effectiveYear)
            ? Bed2DraftComment::where('operating_unit_id', $effectiveOuId)
                ->where('year', $effectiveYear)
                ->where('fund_source_id', $effectiveFundSourceId)
                ->exists()
            : false;

        if ($remarks === null && ! $hasCellComments && ! $hasOverallComment) {
            return back()->with('error', 'Please add at least one cell comment, an overall draft comment, or an overall revision remark before returning.');
        }

        if ($rawRemarks !== '' && $effectiveOuId && $effectiveYear) {
            Bed2DraftComment::updateOrCreate(
                [
                    'operating_unit_id' => $effectiveOuId,
                    'year' => $effectiveYear,
                    'fund_source_id' => $effectiveFundSourceId,
                ],
                [
                    'user_id' => $currentUser->id,
                    'comment' => $rawRemarks,
                ]
            );
        }

        foreach ($plans as $plan) {
            $updateData = ['status' => 'returned'];
            if ($remarks !== null) {
                $updateData['remarks'] = $remarks;
            }
            $plan->update($updateData);
        }
        try {
            AuditLog::record(
                action: 'bed2.batch_returned',
                auditable: $plans->first(),
                newValues: ['count' => $plans->count(), 'year' => $year, 'operating_unit_id' => $ouId, 'remarks' => $remarks],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $unit = $effectiveOuId ? OperatingUnit::find($effectiveOuId) : null;
        if ($unit) {
            $this->notifyBed2WorkflowEvent(
                event: 'returned',
                unit: $unit,
                actor: $currentUser,
                year: (int) ($effectiveYear ?: date('Y')),
                planCount: $plans->count(),
                totalAnnualTarget: (float) $plans->sum('annual_target'),
                stage: $stage,
                remarks: $rawRemarks !== '' ? $rawRemarks : 'Please check attached review comments in the system.',
                fundSource: $this->resolveBatchFundSource($plans, $fundSourceId),
            );
        }

        return back()->with('status', "{$plans->count()} target plan(s) returned for revision.");
    }

    /**
     * Display printable official DBM BED Form No. 2 (Physical Plan).
     */
    public function printDocument(Request $request): View
    {
        return view('bed2-plans.print', $this->resolveBed2ExportContext($request));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $ctx = $this->resolveBed2ExportContext($request);
        $plans = $ctx['plans'];
        $operatingUnit = $ctx['operatingUnit'];
        $isAllOperatingUnits = $ctx['isAllOperatingUnits'];
        $isMultiFundSource = $ctx['isMultiFundSource'];
        $distinctOperatingUnitCount = $ctx['distinctOperatingUnitCount'];
        $year = $ctx['year'];
        $fundSource = $ctx['fundSource'];

        if ($isAllOperatingUnits && ! $fundSource) {
            $filename = "BED-2_Physical_Plan_BUREAU_ALL-FUNDS_{$year}.csv";
        } elseif ($isAllOperatingUnits && $fundSource) {
            $filename = "BED-2_Physical_Plan_ALL-OUS_{$fundSource->code}_{$year}.csv";
        } else {
            $fundSuffix = $fundSource ? "_{$fundSource->code}" : '';
            $filename = "BED-2_Physical_Plan_{$operatingUnit->code}{$fundSuffix}_{$year}.csv";
        }

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];
        $callback = function () use ($plans, $operatingUnit, $isAllOperatingUnits, $isMultiFundSource, $distinctOperatingUnitCount, $year, $fundSource): void {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM for Excel compatibility
            fwrite($file, "\xEF\xBB\xBF");
            // Header information
            fputcsv($file, ['DBM BED FORM NO. 2 - PHYSICAL PLAN']);
            fputcsv($file, ['Department:', 'Department of Agriculture (DA)']);
            fputcsv($file, ['Agency:', 'Bureau of Plant Industry (BPI)']);
            fputcsv($file, [
                'Operating Unit:',
                $isAllOperatingUnits
                    ? "All Covered Operating Units ({$distinctOperatingUnitCount} Units)"
                    : "{$operatingUnit->name} ({$operatingUnit->code})",
            ]);
            if ($fundSource) {
                fputcsv($file, ['Funding Source:', "[{$fundSource->code}] {$fundSource->name}"]);
            } elseif ($isMultiFundSource) {
                fputcsv($file, ['Funding Source:', 'All Funding Sources (Consolidated)']);
            }
            fputcsv($file, ['Fiscal Year:', $year]);
            fputcsv($file, []);

            // Column Headers
            $columns = [];
            if ($isAllOperatingUnits) {
                $columns[] = 'Operating Unit';
                $columns[] = 'Funding Source';
            } elseif ($isMultiFundSource) {
                $columns[] = 'Funding Source';
            }
            array_push(
                $columns,
                'Category Banner',
                'Program / PAP Code',
                'Program / PAP Name',
                'Sub-Program / Component',
                'Sub-Group',
                'Activity',
                'Specific Activity / Process Step',
                'Indicator Code',
                'Key Performance Indicator',
                'Type',
                'Jan',
                'Feb',
                'Mar',
                'Q1 Total',
                'Apr',
                'May',
                'Jun',
                'Q2 Total',
                'Jul',
                'Aug',
                'Sep',
                'Q3 Total',
                'Oct',
                'Nov',
                'Dec',
                'Q4 Total',
                'Annual Physical Target',
                'Status',
                'Remarks',
            );
            fputcsv($file, $columns);

            foreach ($plans as $plan) {
                $row = [];
                if ($isAllOperatingUnits) {
                    $ou = $plan->operatingUnit;
                    $fs = $plan->fundSource;
                    $row[] = $ou ? "{$ou->name} ({$ou->code})" : 'N/A';
                    $row[] = $fs ? "[{$fs->code}] {$fs->name}" : FundSource::DEFAULT_CODE;
                } elseif ($isMultiFundSource) {
                    $fs = $plan->fundSource;
                    $row[] = $fs ? "[{$fs->code}] {$fs->name}" : FundSource::DEFAULT_CODE;
                }

                array_push(
                    $row,
                    $plan->pap?->category ?? 'Operations',
                    $plan->pap?->code,
                    $plan->pap?->name,
                    $plan->performanceIndicator?->sub_program,
                    $plan->performanceIndicator?->sub_group,
                    $plan->performanceIndicator?->activity,
                    $plan->performanceIndicator?->sub_activity,
                    $plan->performanceIndicator?->code,
                    $plan->performanceIndicator?->name,
                    strtoupper($plan->performanceIndicator?->type ?? 'OUTPUT'),
                    $plan->m1_target,
                    $plan->m2_target,
                    $plan->m3_target,
                    $plan->q1_target,
                    $plan->m4_target,
                    $plan->m5_target,
                    $plan->m6_target,
                    $plan->q2_target,
                    $plan->m7_target,
                    $plan->m8_target,
                    $plan->m9_target,
                    $plan->q3_target,
                    $plan->m10_target,
                    $plan->m11_target,
                    $plan->m12_target,
                    $plan->q4_target,
                    $plan->annual_target,
                    $plan->statusLabel(),
                    $plan->remarks,
                );
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportXlsx(Request $request, Ims2026WorkbookExporter $exporter): StreamedResponse
    {
        $ctx = $this->resolveBed2ExportContext($request);
        $operatingUnit = $ctx['operatingUnit'];
        $isAllOperatingUnits = $ctx['isAllOperatingUnits'];
        $year = $ctx['year'];
        $fundSource = $ctx['fundSource'];

        if ($isAllOperatingUnits && ! $fundSource) {
            $filename = "BED-2_Physical_Plan_BUREAU_ALL-FUNDS_{$year}.xlsx";
        } elseif ($isAllOperatingUnits && $fundSource) {
            $filename = "BED-2_Physical_Plan_ALL-OUS_{$fundSource->code}_{$year}.xlsx";
        } else {
            $fundSuffix = $fundSource ? "_{$fundSource->code}" : '';
            $filename = "BED-2_Physical_Plan_{$operatingUnit->code}{$fundSuffix}_{$year}.xlsx";
        }

        $binary = $exporter->buildBed2Workbook($ctx)->toBinary();

        return response()->streamDownload(function () use ($binary): void {
            echo $binary;
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Resolve single-unit or consolidated BED-2 print/CSV export context.
     *
     * @return array<string, mixed>
     */
    private function resolveBed2ExportContext(Request $request): array
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $year = (int) $request->input('year', date('Y'));
        $statusFilter = $request->filled('status') ? trim((string) $request->input('status')) : null;
        $rawFsInput = $request->input('fund_source_id');
        $fundSourceId = ($request->filled('fund_source_id') && strtolower(trim((string) $rawFsInput)) !== 'all')
            ? (int) $rawFsInput
            : null;
        $fundSource = $fundSourceId ? FundSource::find($fundSourceId) : null;

        $isPrivileged = $currentUser->can('bed2.manage_all_units')
            || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up']);

        $rawOuInput = $request->input('operating_unit_id');
        $isAllOperatingUnits = $isPrivileged && (
            (is_string($rawOuInput) && strtolower(trim($rawOuInput)) === 'all')
            || (! $request->filled('operating_unit_id') && (! $currentUser->operating_unit_id || strtoupper($currentUser->operatingUnit?->code ?? '') === 'PMO'))
        );

        $fundSourcesOrder = FundSource::orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
            ->orderBy('code')
            ->pluck('id')
            ->values()
            ->flip();

        if ($isAllOperatingUnits) {
            $coveredUnits = OperatingUnit::coveredForReporting()
                ->where('is_active', true)
                ->orderBy('code')
                ->get();
            $coveredOuIds = $coveredUnits->pluck('id')->all();
            $ouOrderMap = $coveredUnits->values()->mapWithKeys(fn (OperatingUnit $ou, int $idx): array => [(int) $ou->id => $idx]);
            $operatingUnit = null;
            $ouQueryParam = 'all';

            $plans = ! empty($coveredOuIds)
                ? Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'fundSource', 'submittedBy', 'headApprovedBy', 'pmoApprovedBy'])
                    ->whereIn('operating_unit_id', $coveredOuIds)
                    ->where('year', $year)
                    ->when($fundSourceId, fn ($q) => $q->where('fund_source_id', $fundSourceId))
                    ->when($statusFilter, fn ($q) => $q->where('status', $statusFilter))
                    ->get()
                    ->sortBy(function (Bed2Plan $plan) use ($fundSourceId, $fundSourcesOrder, $ouOrderMap): array {
                        if (! $fundSourceId) {
                            return [
                                $fundSourcesOrder->get((int) $plan->fund_source_id, 9999),
                                $ouOrderMap->get((int) $plan->operating_unit_id, 9999),
                                (int) $plan->pap_id,
                                (int) $plan->id,
                            ];
                        }

                        return [
                            $ouOrderMap->get((int) $plan->operating_unit_id, 9999),
                            (int) $plan->pap_id,
                            (int) $plan->id,
                        ];
                    })
                    ->values()
                : collect();
        } else {
            if ($isPrivileged && $request->filled('operating_unit_id')) {
                $operatingUnit = OperatingUnit::findOrFail($request->input('operating_unit_id'));
            } elseif ($currentUser->operating_unit_id && strtoupper($currentUser->operatingUnit?->code ?? '') !== 'PMO') {
                $operatingUnit = OperatingUnit::findOrFail($currentUser->operating_unit_id);
            } else {
                $operatingUnit = OperatingUnit::coveredForReporting()->where('is_active', true)->firstOrFail();
            }

            $operatingUnit->load(['divisionChief', 'reportingOfficer']);
            $ouQueryParam = $operatingUnit->id;

            $plans = Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'fundSource', 'submittedBy', 'headApprovedBy', 'pmoApprovedBy'])
                ->where('operating_unit_id', $operatingUnit->id)
                ->where('year', $year)
                ->when($fundSourceId, fn ($q) => $q->where('fund_source_id', $fundSourceId))
                ->when($statusFilter, fn ($q) => $q->where('status', $statusFilter))
                ->get()
                ->sortBy(function (Bed2Plan $plan) use ($fundSourcesOrder): array {
                    return [
                        $fundSourcesOrder->get((int) $plan->fund_source_id, 9999),
                        (int) $plan->pap_id,
                        (int) $plan->id,
                    ];
                })
                ->values();
        }

        $distinctFundSourceCount = $plans->pluck('fund_source_id')->filter()->unique()->count();
        $isMultiFundSource = ! $fundSourceId && $distinctFundSourceCount > 1;
        $distinctOperatingUnitCount = $plans->pluck('operating_unit_id')->filter()->unique()->count();

        $signOffPairs = $plans
            ->groupBy(fn (Bed2Plan $plan): string => "{$plan->operating_unit_id}:{$plan->fund_source_id}")
            ->map(function (Collection $pairPlans): array {
                /** @var Bed2Plan $first */
                $first = $pairPlans->first();
                $statuses = $pairPlans->pluck('status')->unique();
                if ($statuses->count() === 1) {
                    $statusLabel = $first->statusLabel();
                } elseif ($statuses->contains('returned')) {
                    $statusLabel = 'Contains Returned';
                } elseif ($statuses->contains('draft')) {
                    $statusLabel = 'Partially Draft';
                } elseif ($statuses->contains('approved')) {
                    $statusLabel = 'Partially Approved';
                } else {
                    $statusLabel = 'In Review';
                }

                $latestSign = $pairPlans->firstWhere('status', 'approved') ?? $first;

                return [
                    'operating_unit' => $first->operatingUnit,
                    'fund_source' => $first->fundSource,
                    'indicator_count' => $pairPlans->count(),
                    'annual_target' => (float) $pairPlans->sum('annual_target'),
                    'status_label' => $statusLabel,
                    'submitted_by' => $latestSign->submittedBy?->name ?? $first->operatingUnit?->reportingOfficer?->name ?? 'Planning Officer',
                    'head_approved_by' => $latestSign->headApprovedBy?->name ?? $first->operatingUnit?->divisionChief?->name ?? 'Division Chief',
                    'pmo_approved_by' => $latestSign->pmoApprovedBy?->name ?? 'Pending PMO',
                ];
            })
            ->values();

        $plansByPap = $plans->groupBy('pap_id');
        $overallAnnual = $plans->sum('annual_target');
        $overallQ1 = $plans->sum('q1_target');
        $overallQ2 = $plans->sum('q2_target');
        $overallQ3 = $plans->sum('q3_target');
        $overallQ4 = $plans->sum('q4_target');
        $latestApprovedPlan = $plans->firstWhere('status', 'approved') ?? $plans->first();

        return [
            'operatingUnit' => $operatingUnit,
            'isAllOperatingUnits' => $isAllOperatingUnits,
            'isMultiFundSource' => $isMultiFundSource,
            'distinctFundSourceCount' => $distinctFundSourceCount,
            'distinctOperatingUnitCount' => $distinctOperatingUnitCount,
            'ouQueryParam' => $ouQueryParam,
            'statusFilter' => $statusFilter,
            'year' => $year,
            'fundSource' => $fundSource,
            'plans' => $plans,
            'plansByPap' => $plansByPap,
            'signOffPairs' => $signOffPairs,
            'overallAnnual' => $overallAnnual,
            'overallQ1' => $overallQ1,
            'overallQ2' => $overallQ2,
            'overallQ3' => $overallQ3,
            'overallQ4' => $overallQ4,
            'latestApprovedPlan' => $latestApprovedPlan,
        ];
    }

    /**
     * Download a clean CSV import template compatible with the BED-2 worksheet importer.
     */
    public function downloadImportTemplate(): StreamedResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->can('bed2.create') && ! $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'encoder'])) {
            abort(403, 'Unauthorized to download BED-2 templates.');
        }

        return response()->stream(function (): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, [
                'Program / PAP Name',
                'Activity',
                'Sub-Activity / Component',
                'Sub-Group',
                'Specific Task / Output Title',
                'Key Performance Indicator',
                'Mode',
                'Annual Target',
                'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
                'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
            ]);
            fputcsv($file, [
                'II. SUPPORT TO OPERATIONS',
                'Modernization and Strengthening of Production and Research Facilities',
                'Production Facilities Maintained',
                '',
                'Smart Greenhouse',
                'number of production facilities maintained',
                'maintained',
                '1',
                '1', '1', '1', '1', '1', '1',
                '1', '1', '1', '1', '1', '1',
            ]);
            fputcsv($file, [
                'III. OPERATIONS',
                'Technical Support Services Program',
                'Continuing',
                'Sample Research Project',
                'Data gathering',
                'number of data sets gathered',
                'cumulative',
                '2',
                '0', '0', '1', '0', '0', '0',
                '0', '0', '1', '0', '0', '0',
            ]);
            fclose($file);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="BPI_BED2_Import_Template.csv"',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Download a styled native Excel (.xlsx) import template compatible with the BED-2 importer.
     */
    public function downloadImportTemplateXlsx(): StreamedResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->can('bed2.create') && ! $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'encoder'])) {
            abort(403, 'Unauthorized to download BED-2 templates.');
        }

        $workbook = new XlsxWorkbook;
        $sheet = $workbook->addSheet('BED-2 Template');

        $headers = [
            'Program / PAP Name',
            'Activity',
            'Sub-Activity / Component',
            'Sub-Group',
            'Specific Task / Output Title',
            'Key Performance Indicator',
            'Mode',
            'Annual Target',
            'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
            'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
        ];
        $widths = [
            1 => 26, 2 => 30, 3 => 26, 4 => 20, 5 => 24, 6 => 34, 7 => 13, 8 => 14,
            9 => 9, 10 => 9, 11 => 9, 12 => 9, 13 => 9, 14 => 9,
            15 => 9, 16 => 9, 17 => 9, 18 => 9, 19 => 9, 20 => 9,
        ];
        $sheet->setColumnWidths($widths);
        $sheet->setRowHeight(1, 24);
        $sheet->freezeRows(1);

        foreach ($headers as $idx => $heading) {
            $sheet->setText($idx + 1, 1, $heading, XlsxWorkbook::STYLE_HEADER_EMERALD);
        }

        $sampleRows = [
            [
                'II. SUPPORT TO OPERATIONS',
                'Modernization and Strengthening of Production and Research Facilities',
                'Production Facilities Maintained',
                '',
                'Smart Greenhouse',
                'number of production facilities maintained',
                'maintained',
                1,
                1, 1, 1, 1, 1, 1,
                1, 1, 1, 1, 1, 1,
            ],
            [
                'III. OPERATIONS',
                'Technical Support Services Program',
                'Continuing',
                'Sample Research Project',
                'Data gathering',
                'number of data sets gathered',
                'cumulative',
                2,
                0, 0, 1, 0, 0, 0,
                0, 0, 1, 0, 0, 0,
            ],
        ];

        foreach ($sampleRows as $rowIdx => $sampleRow) {
            $excelRow = $rowIdx + 2;
            $sheet->setRowHeight($excelRow, 21);
            foreach ($sampleRow as $colIdx => $cellValue) {
                $col = $colIdx + 1;
                if ($col <= 6) {
                    $sheet->setText($col, $excelRow, (string) $cellValue, $col === 6 ? XlsxWorkbook::STYLE_DATA_TEXT_BOLD : XlsxWorkbook::STYLE_DATA_TEXT);
                } elseif ($col === 7) {
                    $sheet->setText($col, $excelRow, (string) $cellValue, XlsxWorkbook::STYLE_DATA_CENTER);
                } else {
                    $sheet->setNumber($col, $excelRow, (float) $cellValue, $col === 8 ? XlsxWorkbook::STYLE_DATA_NUM_BOLD : XlsxWorkbook::STYLE_DATA_NUM);
                }
            }
        }

        $binary = $workbook->toBinary();

        return response()->streamDownload(static function () use ($binary): void {
            echo $binary;
        }, 'BPI_BED2_Import_Template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /**
     * Parse an uploaded BED-2 Excel (.xlsx) or CSV spreadsheet (Google Sheets BED 2 export, BPI-IPMS export, or template).
     */
    public function parseImportCsv(Request $request): JsonResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->can('bed2.create') && ! $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'encoder'])) {
            abort(403, 'Unauthorized to import BED-2 spreadsheets.');
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,csv,tsv,txt', 'max:10240'],
            'sheet_name' => ['nullable', 'string', 'max:120'],
        ]);

        $file = $validated['file'];
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $isXlsx = $extension === 'xlsx';
        $selectedSheetName = null;
        $availableSheets = [];

        if ($isXlsx) {
            $requestedSheet = trim((string) ($validated['sheet_name'] ?? ''));
            $reader = new XlsxReader;

            try {
                $sheetResult = $reader->readSheet($file->getRealPath(), $requestedSheet !== '' ? $requestedSheet : null);
            } catch (RuntimeException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            $selectedSheetName = $sheetResult['sheet_name'];
            $availableSheets = $sheetResult['available_sheets'];
            $parsed = $this->parseStructuredOrSheetRows($sheetResult['rows']);

            // If auto-selected tab yielded no BED-2 rows, scan other tabs in the workbook
            if (empty($parsed['plans']) && $requestedSheet === '' && count($availableSheets) > 1) {
                foreach ($availableSheets as $candidateSheet) {
                    if ($candidateSheet === $selectedSheetName) {
                        continue;
                    }
                    try {
                        $altResult = $reader->readSheet($file->getRealPath(), $candidateSheet);
                    } catch (RuntimeException) {
                        continue;
                    }
                    $altParsed = $this->parseStructuredOrSheetRows($altResult['rows']);
                    if (! empty($altParsed['plans'])) {
                        $selectedSheetName = $altResult['sheet_name'];
                        $parsed = $altParsed;

                        break;
                    }
                }
            }
        } else {
            $rawContent = (string) file_get_contents($file->getRealPath());
            // Strip UTF-8 BOM if present
            $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent) ?? $rawContent;

            $lines = preg_split("/\r\n|\n|\r/", $rawContent) ?: [];
            $delimiter = $this->detectCsvDelimiter($lines);
            $rows = [];
            foreach ($lines as $line) {
                if (trim($line) === '') {
                    $rows[] = [];

                    continue;
                }
                $rows[] = str_getcsv($line, $delimiter, '"', '');
            }

            $parsed = $this->parseStructuredOrSheetRows($rows);
        }

        if (empty($parsed['plans'])) {
            $hint = $isXlsx && count($availableSheets) > 1
                ? ' Checked sheet "'.($selectedSheetName ?? 'Sheet1').'". If your targets are on a different tab, select the worksheet below and try again.'
                : ' Ensure the file is a BPI BED-2 Excel (.xlsx) / CSV sheet or uses one of the downloadable templates.';

            return response()->json([
                'success' => false,
                'message' => 'No valid BED-2 indicator rows were detected.'.$hint,
                'file_type' => $isXlsx ? 'xlsx' : 'csv',
                'sheet_name' => $selectedSheetName,
                'available_sheets' => $availableSheets,
            ], 422);
        }

        // Attach existing PAP IDs where names match cleanly
        $papsByLowerName = PAP::where('is_active', true)->get()->keyBy(
            fn (PAP $pap): string => mb_strtolower(trim($pap->name))
        );
        foreach ($parsed['plans'] as &$plan) {
            $key = mb_strtolower(trim((string) ($plan['program_name'] ?? '')));
            $matchedPap = $papsByLowerName->get($key);
            if ($matchedPap) {
                $plan['pap_id'] = $matchedPap->id;
                $plan['pap'] = ['id' => $matchedPap->id, 'name' => $matchedPap->name, 'category' => $matchedPap->category];
            }
        }
        unset($plan);

        $detectedFormat = $parsed['format'];
        if ($isXlsx) {
            $detectedFormat = str_contains($detectedFormat, 'CSV')
                ? str_replace('CSV', 'Excel (.xlsx)', $detectedFormat)
                : $detectedFormat.' (.xlsx)';
        }

        return response()->json([
            'success' => true,
            'file_type' => $isXlsx ? 'xlsx' : 'csv',
            'sheet_name' => $selectedSheetName,
            'available_sheets' => $availableSheets,
            'detected_format' => $detectedFormat,
            'summary' => [
                'total_rows' => count($parsed['plans']),
                'maintained_rows' => collect($parsed['plans'])->where('target_mode', 'maintained')->count(),
                'cumulative_rows' => collect($parsed['plans'])->where('target_mode', 'cumulative')->count(),
                'skipped_rollups' => $parsed['skipped_rollups'],
            ],
            'plans' => $parsed['plans'],
        ]);
    }

    /**
     * Detect delimiter (tab vs semicolon vs comma) from early non-empty CSV lines.
     *
     * @param  array<int, string>  $lines
     */
    private function detectCsvDelimiter(array $lines): string
    {
        $sample = collect($lines)->filter(fn (string $l): bool => trim($l) !== '')->take(5)->implode("\n");
        $tabCount = substr_count($sample, "\t");
        $commaCount = substr_count($sample, ',');
        $semiCount = substr_count($sample, ';');

        if ($tabCount > $commaCount && $tabCount >= $semiCount) {
            return "\t";
        }
        if ($semiCount > $commaCount && $semiCount > $tabCount) {
            return ';';
        }

        return ',';
    }

    /**
     * Parse either our structured template/export CSV or DBM/BPI Google Sheet BED-2 CSV format.
     *
     * @param  array<int, array<int, string|null>>  $rows
     * @return array{format: string, skipped_rollups: int, plans: array<int, array<string, mixed>>}
     */
    private function parseStructuredOrSheetRows(array $rows): array
    {
        // 1. Detect Structured Export / Template Format (single-row or 2-row merged Excel header)
        foreach ($rows as $idx => $row) {
            $normalized = array_map(fn (?string $v): string => mb_strtolower(trim((string) $v)), $row);
            $hasIndCol = in_array('key performance indicator', $normalized, true)
                || in_array('indicator', $normalized, true);
            $hasJanCol = in_array('jan', $normalized, true) || in_array('january', $normalized, true);

            if ($hasIndCol && $hasJanCol) {
                return $this->parseStructuredCsvTable($rows, $idx, $normalized);
            }

            if ($hasIndCol && ! $hasJanCol && isset($rows[$idx + 1])) {
                $nextNormalized = array_map(fn (?string $v): string => mb_strtolower(trim((string) $v)), $rows[$idx + 1]);
                if (in_array('jan', $nextNormalized, true) || in_array('january', $nextNormalized, true)) {
                    $maxLen = max(count($normalized), count($nextNormalized));
                    $mergedHeader = [];
                    for ($c = 0; $c < $maxLen; $c++) {
                        $upper = $normalized[$c] ?? '';
                        $lower = $nextNormalized[$c] ?? '';
                        $mergedHeader[$c] = $lower !== '' ? $lower : $upper;
                    }

                    return $this->parseStructuredCsvTable($rows, $idx + 1, $mergedHeader);
                }
            }
        }

        // 2. Fall back to DBM / Google Sheets BED-2 Format
        return $this->parseOfficialBed2SheetRows($rows);
    }

    /**
     * @param  array<int, array<int, string|null>>  $rows
     * @param  array<int, string>  $headerRow
     * @return array{format: string, skipped_rollups: int, plans: array<int, array<string, mixed>>}
     */
    private function parseStructuredCsvTable(array $rows, int $headerIndex, array $headerRow): array
    {
        $findCol = static function (array $candidates) use ($headerRow): ?int {
            foreach ($candidates as $name) {
                $idx = array_search($name, $headerRow, true);
                if ($idx !== false) {
                    return (int) $idx;
                }
            }

            return null;
        };

        $colProg = $findCol(['program / pap name', 'program / pap', 'program', 'category banner']);
        $colAct = $findCol(['activity / sub-program', 'activity']);
        $colSubProg = $findCol(['sub-activity / component', 'sub-program / component', 'sub-program', 'component']);
        $colSubGroup = $findCol(['sub-group', 'subgroup']);
        $colTask = $findCol(['specific task / output title', 'specific activity / process step', 'specific task', 'task']);
        $colInd = $findCol(['key performance indicator', 'indicator']);
        $colCode = $findCol(['indicator code', 'code']);
        $colMode = $findCol(['mode', 'target mode', 'target_mode', 'type']);
        $colAnn = $findCol(['annual target', 'annual physical target', 'annual']);

        $monthCols = [];
        $monthAliases = [
            1 => ['jan', 'january'], 2 => ['feb', 'february'], 3 => ['mar', 'march'],
            4 => ['apr', 'april'], 5 => ['may'], 6 => ['jun', 'june'],
            7 => ['jul', 'july'], 8 => ['aug', 'august'], 9 => ['sep', 'sept', 'september'],
            10 => ['oct', 'october'], 11 => ['nov', 'november'], 12 => ['dec', 'december'],
        ];
        foreach ($monthAliases as $m => $aliases) {
            $monthCols[$m] = $findCol($aliases);
        }

        $plans = [];
        for ($i = $headerIndex + 1; $i < count($rows); $i++) {
            $r = $rows[$i];
            if (empty(array_filter($r, fn (?string $v): bool => trim((string) $v) !== ''))) {
                continue;
            }
            $firstCell = mb_strtolower(trim((string) ($r[0] ?? '')));
            if (str_starts_with($firstCell, 'prepared by')) {
                break;
            }
            $indicatorName = $colInd !== null ? trim((string) ($r[$colInd] ?? '')) : '';
            if ($indicatorName === '') {
                continue;
            }

            $progName = $colProg !== null ? trim((string) ($r[$colProg] ?? '')) : 'General Operations';
            if ($progName === '') {
                $progName = 'General Operations';
            }

            $activity = $colAct !== null ? trim((string) ($r[$colAct] ?? '')) : '';
            $subProgram = $colSubProg !== null ? trim((string) ($r[$colSubProg] ?? '')) : '';
            if ($colAct !== null && $colSubProg === null && str_contains($activity, ' — ')) {
                [$activity, $subProgram] = array_pad(explode(' — ', $activity, 2), 2, '');
            }

            $months = [];
            for ($m = 1; $m <= 12; $m++) {
                $col = $monthCols[$m];
                $months[$m] = $col !== null ? $this->parseCsvNumber($r[$col] ?? null) : 0.0;
            }

            $rawAnnual = $colAnn !== null ? trim((string) ($r[$colAnn] ?? '')) : '';
            $hasAnnualCell = $rawAnnual !== '' && $rawAnnual !== '-';
            $parsedAnnual = $hasAnnualCell ? $this->parseCsvNumber($rawAnnual) : 0.0;

            $rawMode = $colMode !== null ? mb_strtolower(trim((string) ($r[$colMode] ?? ''))) : '';
            if (in_array($rawMode, ['maintained', 'recurring'], true)) {
                $targetMode = Bed2Plan::MODE_MAINTAINED;
            } elseif ($rawMode === 'cumulative') {
                $targetMode = Bed2Plan::MODE_CUMULATIVE;
            } else {
                $probeAnnual = $hasAnnualCell ? $parsedAnnual : (float) max($months ?: [0.0]);
                $targetMode = $this->looksLikeMaintainedMonths($probeAnnual, $months)
                    ? Bed2Plan::MODE_MAINTAINED
                    : Bed2Plan::MODE_CUMULATIVE;
            }

            $annual = $hasAnnualCell
                ? $parsedAnnual
                : ($targetMode === Bed2Plan::MODE_MAINTAINED ? (float) max($months ?: [0.0]) : (float) array_sum($months));

            $plans[] = $this->buildImportedPlanPayload(
                papName: $progName,
                activity: $activity,
                subProgram: $subProgram,
                subGroup: $colSubGroup !== null ? trim((string) ($r[$colSubGroup] ?? '')) : '',
                subActivity: $colTask !== null ? trim((string) ($r[$colTask] ?? '')) : '',
                indicatorName: $indicatorName,
                indicatorCode: $colCode !== null ? trim((string) ($r[$colCode] ?? '')) : '',
                annual: $annual,
                targetMode: $targetMode,
                months: $months
            );
        }

        return [
            'format' => 'BPI-IPMS Structured CSV',
            'skipped_rollups' => 0,
            'plans' => $plans,
        ];
    }

    /**
     * @param  array<int, array<int, string|null>>  $rows
     * @return array{format: string, skipped_rollups: int, plans: array<int, array<string, mixed>>}
     */
    private function parseOfficialBed2SheetRows(array $rows): array
    {
        $headerIdx = null;
        $annCol = 2;
        $monthCols = [];

        // Locate header rows ("PROGRAM / PROJECTS / ACTIVITIES" and "Jan".."Dec")
        foreach ($rows as $idx => $r) {
            $col0 = mb_strtoupper(trim((string) ($r[0] ?? '')));
            if (str_contains($col0, 'PROGRAM') && (str_contains(mb_strtoupper(trim((string) ($r[1] ?? ''))), 'INDICATOR') || $headerIdx === null)) {
                foreach ($r as $cIdx => $cell) {
                    if (str_contains(mb_strtoupper(trim((string) $cell)), 'ANNUAL')) {
                        $annCol = (int) $cIdx;
                    }
                }
                // Inspect current or next row for month names
                $candidateRows = array_filter([$rows[$idx] ?? null, $rows[$idx + 1] ?? null]);
                foreach ($candidateRows as $cRowIndex => $cRow) {
                    $found = $this->extractMonthColumnsFromHeader($cRow);
                    if (count($found) >= 6) {
                        $monthCols = $found;
                        $headerIdx = max($idx, (int) $cRowIndex);
                        break 2;
                    }
                }
            }
        }

        if ($headerIdx === null || count($monthCols) < 6) {
            return ['format' => 'unknown', 'skipped_rollups' => 0, 'plans' => []];
        }

        $currentPap = 'III. OPERATIONS';
        $currentActivity = '';
        $currentSubProgram = '';
        $currentSubGroup = '';
        $expectOperationsHierarchy = false;
        $skippedRollups = 0;
        $plans = [];

        for ($i = $headerIdx + 1; $i < count($rows); $i++) {
            $r = $rows[$i];
            $colA = trim(preg_replace('/\s+/', ' ', (string) ($r[0] ?? '')));
            $colB = trim(preg_replace('/\s+/', ' ', (string) ($r[1] ?? '')));
            $rawAnn = trim((string) ($r[$annCol] ?? ''));

            if ($colA === '' && $colB === '' && $rawAnn === '') {
                continue;
            }
            if (str_starts_with(mb_strtolower($colA), 'prepared by')) {
                break;
            }
            if (str_starts_with(mb_strtolower($colA), 'program /projects') || str_starts_with(mb_strtolower($colA), 'program/projects')) {
                continue;
            }

            // Detect Roman-numeral top-level program headers (e.g. I. GASS, II. SUPPORT TO OPERATIONS, III. OPERATIONS)
            if ($colB === '' && $rawAnn === '' && preg_match('/^(I|II|III|IV|V)\.\s+.+/i', $colA) === 1) {
                $currentPap = $colA;
                $currentActivity = '';
                $currentSubProgram = '';
                $currentSubGroup = '';
                $expectOperationsHierarchy = str_contains(mb_strtoupper($colA), 'OPERATIONS') && ! str_contains(mb_strtoupper($colA), 'SUPPORT');

                continue;
            }

            // Pure section header rows (no Col B and empty/dash Annual)
            if ($colB === '' && ($rawAnn === '' || $rawAnn === '-')) {
                if ($currentActivity === '') {
                    $currentActivity = $colA;
                } elseif ($currentSubProgram === '') {
                    $currentSubProgram = $colA;
                } elseif (! $expectOperationsHierarchy) {
                    $currentActivity = "{$currentActivity} — {$currentSubProgram}";
                    $currentSubProgram = $colA;
                } else {
                    $currentSubProgram = "{$currentSubProgram} — {$colA}";
                }
                $currentSubGroup = '';

                continue;
            }

            // Section rollup summary rows like Continuing = 1, Completed = 3, New = 2 (Col B blank, Annual numeric)
            if ($colB === '' && $colA !== '' && is_numeric(str_replace([',', ' '], '', $rawAnn))) {
                $currentSubProgram = $colA;
                $currentSubGroup = '';
                $skippedRollups++;

                continue;
            }

            if ($colB === '') {
                continue;
            }

            // Check if subsequent rows are phase breakdown rows with blank Col A (group under Sub-Group)
            $nextColA = isset($rows[$i + 1]) ? trim((string) ($rows[$i + 1][0] ?? '')) : null;
            $nextColB = isset($rows[$i + 1]) ? trim((string) ($rows[$i + 1][1] ?? '')) : null;
            if ($colA !== '' && $nextColA === '' && $nextColB !== '') {
                $currentSubGroup = $colA;
                $subActivity = 'Research Output';
                $subGroup = $currentSubGroup;
            } elseif ($colA === '') {
                $subGroup = $currentSubGroup;
                $subActivity = '';
            } else {
                $currentSubGroup = '';
                $subGroup = '';
                $subActivity = $colA;
            }

            $months = [];
            for ($m = 1; $m <= 12; $m++) {
                $c = $monthCols[$m] ?? null;
                $months[$m] = $c !== null ? $this->parseCsvNumber($r[$c] ?? null) : 0.0;
            }

            $annual = $this->parseCsvNumber($rawAnn);
            $targetMode = $this->looksLikeMaintainedMonths($annual, $months)
                ? Bed2Plan::MODE_MAINTAINED
                : Bed2Plan::MODE_CUMULATIVE;

            $plans[] = $this->buildImportedPlanPayload(
                papName: $currentPap,
                activity: $currentActivity,
                subProgram: $currentSubProgram,
                subGroup: $subGroup,
                subActivity: $subActivity,
                indicatorName: $colB,
                indicatorCode: '',
                annual: $annual,
                targetMode: $targetMode,
                months: $months
            );
        }

        return [
            'format' => 'BPI / DBM BED-2 Sheet CSV',
            'skipped_rollups' => $skippedRollups,
            'plans' => $plans,
        ];
    }

    /**
     * @param  array<int, string|null>  $headerRow
     * @return array<int, int>
     */
    private function extractMonthColumnsFromHeader(array $headerRow): array
    {
        $aliases = [
            1 => ['jan', 'january'], 2 => ['feb', 'february'], 3 => ['mar', 'march'],
            4 => ['apr', 'april'], 5 => ['may'], 6 => ['jun', 'june'],
            7 => ['jul', 'july'], 8 => ['aug', 'august'], 9 => ['sep', 'sept', 'september'],
            10 => ['oct', 'october'], 11 => ['nov', 'november'], 12 => ['dec', 'december'],
        ];
        $found = [];
        foreach ($headerRow as $colIdx => $cell) {
            $clean = mb_strtolower(trim((string) $cell));
            foreach ($aliases as $m => $names) {
                if (in_array($clean, $names, true) && ! isset($found[$m])) {
                    $found[$m] = (int) $colIdx;
                }
            }
        }

        return $found;
    }

    private function parseCsvNumber(?string $raw): float
    {
        $clean = trim((string) $raw);
        if ($clean === '' || $clean === '-') {
            return 0.0;
        }

        return (float) str_replace([',', ' '], '', $clean);
    }

    /**
     * @param  array<int, float>  $months
     */
    private function looksLikeMaintainedMonths(float $annual, array $months): bool
    {
        if ($annual <= 0.0) {
            return false;
        }

        foreach ($months as $val) {
            if (abs($val - $annual) >= 0.01) {
                return false;
            }
        }

        return count($months) === 12;
    }

    /**
     * @param  array<int, float>  $months
     * @return array<string, mixed>
     */
    private function buildImportedPlanPayload(
        string $papName,
        string $activity,
        string $subProgram,
        string $subGroup,
        string $subActivity,
        string $indicatorName,
        string $indicatorCode,
        float $annual,
        string $targetMode,
        array $months
    ): array {
        $payload = [
            'pap_id' => null,
            'pap' => ['name' => $papName, 'category' => $papName],
            'program_name' => $papName,
            'activity' => $activity,
            'sub_program' => $subProgram,
            'sub_group' => $subGroup,
            'sub_activity' => $subActivity,
            'indicator_name' => $indicatorName,
            'indicator_code' => $indicatorCode,
            'annual_target' => $annual,
            'target_mode' => $targetMode,
            'performance_indicator' => [
                'sub_program' => $subProgram,
                'sub_group' => $subGroup,
                'activity' => $activity,
                'sub_activity' => $subActivity,
                'name' => $indicatorName,
                'code' => $indicatorCode,
            ],
        ];
        for ($m = 1; $m <= 12; $m++) {
            $payload["m{$m}_target"] = (float) ($months[$m] ?? 0.0);
        }

        return $payload;
    }

    /**
     * Determine whether any submitted plan or its OU/Year draft has active review comments.
     *
     * @param  Collection<int, Bed2Plan>  $plans
     */
    private function hasPendingReviewComments(Collection $plans, ?int $ouId = null, ?int $year = null, ?int $fundSourceId = null): bool
    {
        $planIds = $plans->pluck('id')->filter()->values();
        if ($planIds->isNotEmpty()) {
            $hasExplicitPlanComments = Bed2PlanComment::whereIn('bed2_plan_id', $planIds)
                ->pluck('comment')
                ->contains(fn (?string $comment): bool => trim((string) $comment) !== '');
            if ($hasExplicitPlanComments) {
                return true;
            }
        }

        $pairs = $plans->map(fn (Bed2Plan $plan): array => [
            'operating_unit_id' => (int) $plan->operating_unit_id,
            'year' => (int) $plan->year,
            'fund_source_id' => $fundSourceId ?? ($plan->fund_source_id ? (int) $plan->fund_source_id : null),
        ]);

        if ($ouId && $year && $pairs->isEmpty()) {
            $pairs->push([
                'operating_unit_id' => $ouId,
                'year' => $year,
                'fund_source_id' => $fundSourceId,
            ]);
        }

        foreach ($pairs->unique(fn (array $pair): string => "{$pair['operating_unit_id']}:{$pair['year']}:".($pair['fund_source_id'] ?? 'all')) as $pair) {
            $pairOuId = $pair['operating_unit_id'];
            $pairYear = $pair['year'];
            $pairFundId = $pair['fund_source_id'];
            if (! $pairOuId || ! $pairYear) {
                continue;
            }

            $unitPlanIds = Bed2Plan::where('operating_unit_id', $pairOuId)
                ->where('year', $pairYear)
                ->when($pairFundId, fn ($q) => $q->where('fund_source_id', $pairFundId))
                ->pluck('id');

            if ($unitPlanIds->isNotEmpty()) {
                $hasUnitCellComments = Bed2PlanComment::whereIn('bed2_plan_id', $unitPlanIds)
                    ->pluck('comment')
                    ->contains(fn (?string $comment): bool => trim((string) $comment) !== '');
                if ($hasUnitCellComments) {
                    return true;
                }
            }

            $hasOverallComments = Bed2DraftComment::where('operating_unit_id', $pairOuId)
                ->where('year', $pairYear)
                ->when($pairFundId, fn ($q) => $q->where('fund_source_id', $pairFundId))
                ->pluck('comment')
                ->contains(fn (?string $comment): bool => trim((string) $comment) !== '');
            if ($hasOverallComments) {
                return true;
            }

            $hasDivisionReturnRemarks = Bed2Plan::where('operating_unit_id', $pairOuId)
                ->where('year', $pairYear)
                ->when($pairFundId, fn ($q) => $q->where('fund_source_id', $pairFundId))
                ->whereIn('status', ['submitted_to_head', 'head_approved'])
                ->where(function ($q): void {
                    $q->where('remarks', 'like', 'Returned by Division Chief:%')
                        ->orWhere('remarks', 'like', 'Returned by PMO:%');
                })
                ->exists();
            if ($hasDivisionReturnRemarks) {
                return true;
            }
        }

        return false;
    }

    /**
     * Save or update a review comment on an individual BED-2 cell (PMO / Evaluator / OU Head).
     */
    public function saveComment(Request $request, Bed2Plan $bed2Plan): JsonResponse
    {
        $this->authorizeReviewCommenting($bed2Plan);

        $validated = $request->validate([
            'cell_key' => ['required', 'string', Rule::in(array_keys(Bed2PlanComment::CELL_LABELS))],
            'comment' => ['required', 'string', 'max:1000'],
        ]);

        /** @var User $currentUser */
        $currentUser = Auth::user();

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
                'user_id' => $currentUser->id,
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
                'author' => $comment->user?->name ?? 'Reviewer',
                'updated_at' => $comment->updated_at?->format('M d, Y g:i A'),
            ],
        ]);
    }

    /**
     * Delete/clear a cell comment on a BED-2 plan row.
     */
    public function deleteComment(Bed2Plan $bed2Plan, string $cellKey): JsonResponse
    {
        $this->authorizeReviewCommenting($bed2Plan);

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
     * Save or update an overall draft review comment for a unit's FY BED-2.
     */
    public function saveOverallComment(Request $request, int $year): JsonResponse
    {
        $validated = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'fund_source_id' => ['nullable', 'exists:fund_sources,id'],
        ]);

        $ouId = $this->authorizeReviewCommenting(
            bed2Plan: null,
            requestedOuId: ! empty($validated['operating_unit_id']) ? (int) $validated['operating_unit_id'] : null
        );
        if (! $ouId) {
            return response()->json(['success' => false, 'message' => 'Operating unit is required.'], 422);
        }

        $fundSourceId = FundSource::resolveId(! empty($validated['fund_source_id']) ? (int) $validated['fund_source_id'] : null);

        /** @var User $currentUser */
        $currentUser = Auth::user();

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
                'user_id' => $currentUser->id,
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
                'author' => $overallComment->user?->name ?? 'Reviewer',
                'updated_at' => $overallComment->updated_at?->format('M d, Y g:i A'),
            ],
        ]);
    }

    /**
     * Clear/delete the overall draft comment and active return remarks for an OU + Year + Fund Source.
     */
    public function deleteOverallComment(Request $request, int $year): JsonResponse
    {
        $requestedOuId = $request->filled('operating_unit_id') ? (int) $request->input('operating_unit_id') : null;
        $ouId = $this->authorizeReviewCommenting(bed2Plan: null, requestedOuId: $requestedOuId);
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
            ->where(function ($q): void {
                $q->where('remarks', 'like', 'Returned by Division Chief:%')
                    ->orWhere('remarks', 'like', 'Returned by PMO:%');
            })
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

    private function authorizeReviewCommenting(?Bed2Plan $bed2Plan = null, ?int $requestedOuId = null): ?int
    {
        /** @var User $user */
        $user = Auth::user();
        $isPmoReviewer = $user->can('bed2.manage_all_units')
            || $user->can('bed2.pmo_approve')
            || $user->can('bed2.return')
            || $user->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $isHeadReviewer = $user->hasRole('ou-head') || $user->can('bed2.head_endorse');

        if (! $isPmoReviewer && ! $isHeadReviewer) {
            abort(403, 'Unauthorized to leave review comments.');
        }

        if ($bed2Plan) {
            if (! $isPmoReviewer && (int) $bed2Plan->operating_unit_id !== (int) $user->operating_unit_id) {
                abort(403, 'Unauthorized to comment on another Operating Unit target plan.');
            }

            return (int) $bed2Plan->operating_unit_id;
        }

        if ($isPmoReviewer) {
            return $requestedOuId;
        }

        if ($requestedOuId !== null && (int) $requestedOuId !== (int) $user->operating_unit_id) {
            abort(403, 'Unauthorized to comment on another Operating Unit submission.');
        }

        return $user->operating_unit_id ? (int) $user->operating_unit_id : null;
    }

    private function authorizeView(Bed2Plan $bed2Plan): void
    {
        /** @var User $user */
        $user = Auth::user();
        if ($user->can('bed2.manage_all_units') || $user->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up'])) {
            return;
        }
        if ($bed2Plan->operating_unit_id !== $user->operating_unit_id) {
            abort(403, 'Unauthorized access to another Operating Unit target plan.');
        }
    }

    private function authorizeEdit(Bed2Plan $bed2Plan): void
    {
        /** @var User $user */
        $user = Auth::user();
        // PMO and users with manage_all_units or admin can edit anytime (even submitted or approved)
        if ($user->can('bed2.manage_all_units') || $user->hasAnyRole(['superadmin', 'admin', 'evaluator'])) {
            return;
        }
        if (! $bed2Plan->isEditable()) {
            abort(403, 'This plan is locked in review or has been approved, and cannot be modified.');
        }
        if ($bed2Plan->operating_unit_id !== $user->operating_unit_id) {
            abort(403, 'Unauthorized modification to another Operating Unit target plan.');
        }
    }

    /**
     * Resolve a single FundSource when a batch action applies to one fund source.
     *
     * @param  Collection<int, Bed2Plan>  $plans
     */
    private function resolveBatchFundSource(Collection $plans, ?int $explicitFundSourceId = null): ?FundSource
    {
        if ($explicitFundSourceId) {
            return FundSource::find($explicitFundSourceId);
        }

        $distinctIds = $plans->pluck('fund_source_id')->filter()->unique()->values();
        if ($distinctIds->count() === 1) {
            return FundSource::find((int) $distinctIds->first());
        }

        return null;
    }

    /**
     * Determine whether matched batch plans span multiple funding sources without an explicit filter.
     *
     * @param  Collection<int, Bed2Plan>  $plans
     */
    private function hasAmbiguousFundSources(Collection $plans, ?int $explicitFundSourceId): bool
    {
        if ($explicitFundSourceId !== null) {
            return false;
        }

        return $plans->pluck('fund_source_id')->filter()->unique()->count() > 1;
    }

    /**
     * Build a clear validation error naming the matching Funding Sources.
     *
     * @param  Collection<int, Bed2Plan>  $plans
     */
    private function ambiguousFundSourceErrorMessage(Collection $plans, string $actionLabel): string
    {
        $codes = FundSource::whereIn('id', $plans->pluck('fund_source_id')->filter()->unique()->all())
            ->orderBy('code')
            ->pluck('code')
            ->all();
        $list = ! empty($codes) ? ' ('.implode(', ', $codes).')' : '';

        return "Cannot {$actionLabel} across multiple Funding Sources at once{$list}. Please filter by a specific Funding Source first.";
    }

    /**
     * Email active Division Chief / OU Head users when BED-2 plan(s) are submitted for endorsement.
     */
    private function notifyDivisionChiefsOfSubmission(
        OperatingUnit $operatingUnit,
        User $submittedBy,
        int $year,
        int $planCount,
        float $totalAnnualTarget,
        ?Bed2Plan $bed2Plan = null,
        ?FundSource $fundSource = null,
    ): void {
        try {
            $recipients = WorkflowNotifier::divisionChiefEmails($operatingUnit);

            if (! empty($recipients)) {
                Mail::to($recipients)->send(new Bed2SubmittedToHeadMail(
                    operatingUnit: $operatingUnit,
                    submittedBy: $submittedBy,
                    year: $year,
                    planCount: $planCount,
                    totalAnnualTarget: $totalAnnualTarget,
                    bed2Plan: $bed2Plan,
                    fundSource: $fundSource,
                ));

                $unitCode = $operatingUnit->code ?: $operatingUnit->name;
                $fsSuffix = $fundSource ? " ({$fundSource->code})" : '';
                WorkflowNotifier::notifyInApp(
                    recipients: $recipients,
                    eventKey: 'bed2.submitted_to_head',
                    title: "BED-2 Targets Submitted for Endorsement ({$unitCode}{$fsSuffix})",
                    body: "{$submittedBy->name} submitted {$planCount} FY {$year} indicator(s) totaling ".number_format($totalAnnualTarget, 2).' for Division Chief review.',
                    actionUrl: route('head.reviews.show', array_filter([
                        'year' => $year,
                        'fund_source_id' => $fundSource?->id,
                    ])),
                    actionLabel: 'Review BED-2 Submission',
                );
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Dispatch workflow alerts for BED-2 endorsement, PMO baseline approval, or revision return.
     */
    private function notifyBed2WorkflowEvent(
        string $event,
        OperatingUnit $unit,
        User $actor,
        int $year,
        int $planCount,
        float $totalAnnualTarget,
        ?Bed2Plan $singlePlan = null,
        ?string $stage = null,
        ?string $remarks = null,
        ?FundSource $fundSource = null,
    ): void {
        $unitCode = $unit->code ?? 'OU';
        $unitLabel = "{$unit->name} ({$unitCode})";
        $singlePlan?->loadMissing('fundSource');
        $effectiveFundSource = $fundSource ?? $singlePlan?->fundSource;
        $actionUrl = $singlePlan
            ? route('bed2-plans.show', $singlePlan)
            : route('bed2-plans.index', array_filter([
                'year' => $year,
                'operating_unit_id' => $unit->id,
                'fund_source_id' => $effectiveFundSource?->id,
            ]));

        $details = [
            'Operating Unit' => $unitLabel,
            'Fiscal Year' => "FY {$year}",
        ];
        if ($effectiveFundSource) {
            $details['Funding Source'] = "[{$effectiveFundSource->code}] {$effectiveFundSource->name}";
        }
        $details['Indicators'] = (string) $planCount;
        $details['Total Annual Target'] = number_format($totalAnnualTarget, 2);

        if ($event === 'endorsed') {
            $details['Endorsed By'] = "{$actor->name} ({$actor->email})";
            WorkflowNotifier::send(
                WorkflowNotifier::pmoReviewerEmails(),
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Action Required] BED-2 Endorsed for PMO Validation ({$unitCode} - FY {$year})",
                    heading: 'BED-2 Target Plan Ready for PMO Validation',
                    intro: "The Division Chief of {$unitLabel} has endorsed {$planCount} BED-2 target indicator(s) for FY {$year} and forwarded them for final PMO approval.",
                    details: $details,
                    closingText: 'Please review and lock the baseline once validated.',
                    actionLabel: 'Review BED-2 for PMO Approval',
                    actionUrl: $actionUrl,
                    eventKey: 'bed2.endorsed'
                )
            );

            return;
        }

        if ($event === 'approved') {
            $details['Approved By'] = "{$actor->name} ({$actor->email})";
            $recipients = WorkflowNotifier::mergeRecipients(
                WorkflowNotifier::encoderEmails($unit, $singlePlan?->submittedBy),
                WorkflowNotifier::divisionChiefEmails($unit)
            );
            WorkflowNotifier::send(
                $recipients,
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Approved] FY {$year} BED-2 Baseline Locked ({$unitCode})",
                    heading: 'FY BED-2 Physical Target Baseline Approved',
                    intro: "PMO has officially approved and locked the FY {$year} BED-2 Physical Target Baseline for {$unitLabel}. Monthly accomplishment reporting can now proceed against these targets.",
                    details: $details,
                    closingText: 'You may now view the approved baseline and encode monthly accomplishments when reporting windows open.',
                    actionLabel: 'View Approved BED-2 Baseline',
                    actionUrl: $actionUrl,
                    eventKey: 'bed2.approved'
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
            $recipients = WorkflowNotifier::encoderEmails($unit, $singlePlan?->submittedBy);
            if ($stageLabel === 'PMO') {
                $recipients = WorkflowNotifier::mergeRecipients($recipients, WorkflowNotifier::divisionChiefEmails($unit));
            }
            WorkflowNotifier::send(
                $recipients,
                new WorkflowAlertMail(
                    subjectLine: "[BPI-IPMS Revision Required] BED-2 Returned by {$stageLabel} ({$unitCode} - FY {$year})",
                    heading: 'BED-2 Target Plan Returned for Revision',
                    intro: "The FY {$year} BED-2 submission for {$unitLabel} was returned by {$stageLabel} for revision.",
                    details: $details,
                    closingText: 'Please review the comments in the worksheet, apply the necessary adjustments, and re-submit for review.',
                    actionLabel: 'Open BED-2 for Revision',
                    actionUrl: $actionUrl,
                    eventKey: 'bed2.returned'
                )
            );
        }
    }
}
