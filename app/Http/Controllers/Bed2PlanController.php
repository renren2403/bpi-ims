<?php

namespace App\Http\Controllers;

use App\Mail\Bed2SubmittedToHeadMail;
use App\Models\AuditLog;
use App\Models\Bed2DraftComment;
use App\Models\Bed2Plan;
use App\Models\Bed2PlanComment;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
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
            'pap',
            'performanceIndicator',
            'submittedBy',
            'headApprovedBy',
            'pmoApprovedBy',
            'comments.user',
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
            ->orderBy('pap_id')
            ->paginate(15)
            ->withQueryString();
        $metricsQuery = Bed2Plan::where('year', $year);
        if (! $currentUser->can('bed2.manage_all_units') && ! $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up'])) {
            $metricsQuery->where('operating_unit_id', $currentUser->operating_unit_id);
        } elseif ($ouId = $request->input('operating_unit_id')) {
            $metricsQuery->where('operating_unit_id', $ouId);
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
            ->where('status', 'submitted_to_head')
            ->with('comments')
            ->get();
        $scopedOuId = ($currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up']))
            ? ($request->filled('operating_unit_id') ? (int) $request->input('operating_unit_id') : null)
            : $currentUser->operating_unit_id;
        $hasPendingHeadComments = $this->hasPendingReviewComments($pendingHeadForComments, $scopedOuId, $year);

        return view('bed2-plans.index', compact('plans', 'metrics', 'operatingUnits', 'paps', 'year', 'availableYears', 'hasPendingHeadComments'));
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
        $categories = PAP::distinct()
            ->whereNotNull('category')
            ->pluck('category')
            ->merge(PAP::CATEGORIES)
            ->unique()
            ->filter()
            ->values()
            ->all();
        $existingPlans = Bed2Plan::with(['performanceIndicator', 'pap', 'comments.user'])
            ->where('operating_unit_id', $defaultOuId)
            ->where('year', $year)
            ->orderBy('pap_id')
            ->orderBy('id')
            ->get();
        $existingIndicatorIds = $existingPlans->pluck('performance_indicator_id')->all();
        $overallComment = $defaultOuId
            ? Bed2DraftComment::with('user')
                ->where('operating_unit_id', $defaultOuId)
                ->where('year', $year)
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

        return view('bed2-plans.create', compact('operatingUnits', 'paps', 'defaultOuId', 'year', 'categories', 'existingPlans', 'existingIndicatorIds', 'catalog', 'overallComment'));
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
                'plans' => ['required', 'array', 'min:1'],
                'plans.*.pap_id' => ['nullable'],
                'plans.*.program_name' => ['nullable', 'string', 'max:500'],
                'plans.*.performance_indicator_id' => ['nullable'],
                'plans.*.indicator_code' => ['nullable', 'string', 'max:50'],
                'plans.*.sub_program' => ['nullable', 'string', 'max:500'],
                'plans.*.activity' => ['nullable', 'string', 'max:500'],
                'plans.*.sub_activity' => ['nullable', 'string', 'max:1000'],
                'plans.*.indicator_name' => ['nullable', 'string', 'max:1000'],
                'plans.*.indicator_type' => ['nullable', 'in:output,outcome'],
                'plans.*.annual_target' => ['required', 'numeric', 'min:0'],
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
            $createdCount = 0;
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
                $indId = $planData['performance_indicator_id'] ?? null;
                if (! $indId) {
                    $indCode = ! empty($planData['indicator_code'])
                        ? strtoupper(trim($planData['indicator_code']))
                        : ($pap ? $pap->code.'-IND-'.(PerformanceIndicator::where('pap_id', $papId)->count() + 1) : 'IND-'.uniqid());
                    $indicator = PerformanceIndicator::create([
                        'pap_id' => $papId,
                        'operating_unit_id' => $ouId,
                        'sub_program' => $planData['sub_program'] ?? null,
                        'activity' => $planData['activity'] ?? null,
                        'sub_activity' => $planData['sub_activity'] ?? null,
                        'code' => $indCode,
                        'name' => trim($planData['indicator_name'] ?? 'Key Indicator'),
                        'type' => $planData['indicator_type'] ?? 'output',
                        'is_active' => true,
                    ]);
                    $indId = $indicator->id;
                } else {
                    $indicator = PerformanceIndicator::find($indId);
                    if ($indicator) {
                        $indUpdates = [];
                        if (array_key_exists('sub_program', $planData)) {
                            $indUpdates['sub_program'] = $planData['sub_program'] ? trim($planData['sub_program']) : null;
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
                        if (! empty($indUpdates)) {
                            $indicator->update($indUpdates);
                        }
                    }
                }
                $mTargets = [];
                for ($i = 1; $i <= 12; $i++) {
                    $mTargets["m{$i}_target"] = (float) ($planData["m{$i}_target"] ?? 0);
                }
                $q1 = $mTargets['m1_target'] + $mTargets['m2_target'] + $mTargets['m3_target'];
                $q2 = $mTargets['m4_target'] + $mTargets['m5_target'] + $mTargets['m6_target'];
                $q3 = $mTargets['m7_target'] + $mTargets['m8_target'] + $mTargets['m9_target'];
                $q4 = $mTargets['m10_target'] + $mTargets['m11_target'] + $mTargets['m12_target'];
                $plan = Bed2Plan::updateOrCreate(
                    [
                        'operating_unit_id' => $ouId,
                        'performance_indicator_id' => $indId,
                        'year' => $targetYear,
                    ],
                    [
                        'pap_id' => $papId,
                        'annual_target' => (float) $planData['annual_target'],
                        'q1_target' => $q1,
                        'q2_target' => $q2,
                        'q3_target' => $q3,
                        'q4_target' => $q4,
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
                        'status' => 'draft',
                        'submitted_by' => $currentUser->id,
                    ]
                );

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
                    ],
                    request: $request
                );
            } catch (Throwable $e) {
                report($e);
            }

            return redirect()->route('bed2-plans.index', ['year' => $targetYear, 'operating_unit_id' => $ouId])
                ->with('status', "Successfully encoded {$createdCount} target plan(s) in Draft status!");
        }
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
                Rule::unique('bed2_plans')->where(function ($query) use ($ouId, $request) {
                    return $query->where('operating_unit_id', $ouId)
                        ->where('year', $request->input('year'));
                }),
            ],
            'year' => ['required', 'integer', 'min:2020', 'max:2050'],
            'annual_target' => ['required', 'numeric', 'min:0'],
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
            'performance_indicator_id.unique' => 'A BED-2 plan for this Performance Indicator and Operating Unit already exists for the selected year.',
        ]);
        $mTargets = [];
        for ($i = 1; $i <= 12; $i++) {
            $mTargets["m{$i}_target"] = (float) ($validated["m{$i}_target"] ?? 0);
        }
        // Calculate Quarterly Targets
        $q1 = $mTargets['m1_target'] + $mTargets['m2_target'] + $mTargets['m3_target'];
        $q2 = $mTargets['m4_target'] + $mTargets['m5_target'] + $mTargets['m6_target'];
        $q3 = $mTargets['m7_target'] + $mTargets['m8_target'] + $mTargets['m9_target'];
        $q4 = $mTargets['m10_target'] + $mTargets['m11_target'] + $mTargets['m12_target'];
        $plan = Bed2Plan::create(array_merge($validated, $mTargets, [
            'operating_unit_id' => $ouId,
            'q1_target' => $q1,
            'q2_target' => $q2,
            'q3_target' => $q3,
            'q4_target' => $q4,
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
        $q1 = $mTargets['m1_target'] + $mTargets['m2_target'] + $mTargets['m3_target'];
        $q2 = $mTargets['m4_target'] + $mTargets['m5_target'] + $mTargets['m6_target'];
        $q3 = $mTargets['m7_target'] + $mTargets['m8_target'] + $mTargets['m9_target'];
        $q4 = $mTargets['m10_target'] + $mTargets['m11_target'] + $mTargets['m12_target'];
        $bed2Plan->update(array_merge($validated, $mTargets, [
            'q1_target' => $q1,
            'q2_target' => $q2,
            'q3_target' => $q3,
            'q4_target' => $q4,
        ]));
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
        $bed2Plan->update([
            'status' => 'returned',
            'remarks' => "Returned by {$stage}: {$validated['remarks']}",
        ]);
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

        return back()->with('status', 'Target plan approved! Annual baseline is now officially locked for accomplishment reporting.');
    }

    public function rolloverYear(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        // 1. Validate inputs
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2099'],
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'source_year' => ['nullable', 'integer', 'min:2020', 'max:2099'],
            'copy_targets' => ['nullable', 'boolean'],
        ]);
        $targetYear = (int) $validated['year'];
        $sourceYear = (int) ($validated['source_year'] ?? ($targetYear - 1));
        $copyTargets = $request->boolean('copy_targets', false);
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id']))
            ? (int) $validated['operating_unit_id']
            : $currentUser->operating_unit_id;
        if (! $ouId) {
            return back()->with('error', 'Please specify an operating unit to initialize.');
        }
        $operatingUnit = OperatingUnit::findOrFail($ouId);
        // 3. Find existing indicators already encoded for the target year (to avoid duplicates)
        $existingIndicatorIds = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', $targetYear)
            ->pluck('performance_indicator_id')
            ->all();
        // 4. Source indicators: Try previous fiscal year first; fallback to all active indicators in catalog
        $sourcePlans = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', $sourceYear)
            ->get();
        $indicatorsToCreate = collect();
        if ($sourcePlans->isNotEmpty()) {
            foreach ($sourcePlans as $src) {
                if (! in_array($src->performance_indicator_id, $existingIndicatorIds)) {
                    $indicatorsToCreate->push([
                        'pap_id' => $src->pap_id,
                        'performance_indicator_id' => $src->performance_indicator_id,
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
                }
            }
        } else {
            // First-time initialization from active indicators catalog
            $activeIndicators = PerformanceIndicator::where('is_active', true)->get();
            foreach ($activeIndicators as $ind) {
                if (! in_array($ind->id, $existingIndicatorIds)) {
                    $indicatorsToCreate->push([
                        'pap_id' => $ind->pap_id,
                        'performance_indicator_id' => $ind->id,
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
                }
            }
        }
        if ($indicatorsToCreate->isEmpty()) {
            return back()->with('status', "All performance indicators are already initialized for {$operatingUnit->name} in FY {$targetYear}.");
        }
        // 5. Create fresh draft plans
        $now = now();
        $records = $indicatorsToCreate->map(function ($item) use ($ouId, $targetYear, $now) {
            return array_merge($item, [
                'operating_unit_id' => $ouId,
                'year' => $targetYear,
                'status' => 'draft',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        })->all();
        Bed2Plan::insert($records);
        // 6. Record Audit Log
        try {
            AuditLog::record(
                action: 'bed2.rollover',
                auditable: $operatingUnit,
                newValues: [
                    'year' => $targetYear,
                    'source_year' => $sourcePlans->isNotEmpty() ? $sourceYear : 'catalog',
                    'count' => count($records),
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }
        $sourceLabel = $sourcePlans->isNotEmpty() ? "FY {$sourceYear}" : 'the Active Bureau Catalog';

        return back()->with('status', 'Successfully initialized '.count($records)." indicator target rows for {$operatingUnit->name} (FY {$targetYear}) from {$sourceLabel}!");
    }

    public function batchSubmitHead(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $validated = $request->validate([
            'year' => ['required', 'integer'],
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
        ]);
        $year = (int) $validated['year'];
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id'])) ? (int) $validated['operating_unit_id'] : $currentUser->operating_unit_id;
        $plans = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->whereIn('status', ['draft', 'returned'])
            ->get();
        if ($plans->isEmpty()) {
            return back()->with('error', 'No draft or returned plans found for submission.');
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
            $this->notifyDivisionChiefsOfSubmission(
                operatingUnit: $operatingUnit,
                submittedBy: $currentUser,
                year: $year,
                planCount: $plans->count(),
                totalAnnualTarget: (float) $plans->sum('annual_target')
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
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'exists:bed2_plans,id'],
        ]);
        $year = ! empty($validated['year']) ? (int) $validated['year'] : null;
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
        if (! empty($validated['plan_ids'])) {
            $query->whereIn('id', $validated['plan_ids']);
        }
        $plans = $query->with('comments')->get();
        if ($plans->isEmpty()) {
            return back()->with('error', 'No plans pending division review found to endorse.');
        }
        $unbalancedPlans = $plans->filter(fn (Bed2Plan $p) => ! $p->isBalanced());
        if ($unbalancedPlans->isNotEmpty()) {
            return back()->with('error', "Cannot endorse plans to PMO: {$unbalancedPlans->count()} plan(s) are unbalanced.");
        }
        if ($this->hasPendingReviewComments($plans, $ouId, $year)) {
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
        ]);
        $year = (int) $validated['year'];
        $ouId = (int) $validated['operating_unit_id'];
        $plans = Bed2Plan::where('operating_unit_id', $ouId)
            ->where('year', $year)
            ->whereIn('status', ['head_approved', 'submitted_to_head', 'draft'])
            ->get();
        if ($plans->isEmpty()) {
            return back()->with('error', 'No active plans found to approve for this operating unit.');
        }
        $unbalancedPlans = $plans->filter(fn (Bed2Plan $p) => ! $p->isBalanced());
        if ($unbalancedPlans->isNotEmpty()) {
            return back()->with('error', "Cannot approve baselines: {$unbalancedPlans->count()} plan(s) are unbalanced.");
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
            'remarks' => ['nullable', 'string', 'max:1000'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'exists:bed2_plans,id'],
        ]);
        $year = ! empty($validated['year']) ? (int) $validated['year'] : null;
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $ouId = ($isPrivileged && ! empty($validated['operating_unit_id']))
            ? (int) $validated['operating_unit_id']
            : $currentUser->operating_unit_id;
        $stage = $currentUser->hasRole('ou-head') ? 'Division Chief' : 'PMO';
        $rawRemarks = trim((string) ($validated['remarks'] ?? ''));
        $remarks = $rawRemarks !== '' ? "Returned by {$stage}: {$rawRemarks}" : null;

        $query = Bed2Plan::with('comments')->whereIn('status', ['submitted_to_head', 'head_approved']);
        if ($ouId) {
            $query->where('operating_unit_id', $ouId);
        }
        if ($year) {
            $query->where('year', $year);
        }
        if (! empty($validated['plan_ids'])) {
            $query->whereIn('id', $validated['plan_ids']);
        }
        $plans = $query->get();
        if ($plans->isEmpty()) {
            return back()->with('error', 'No pending plans found to return for this operating unit.');
        }

        $hasCellComments = $plans->contains(fn (Bed2Plan $plan): bool => $plan->comments->isNotEmpty());
        $effectiveOuId = $ouId ?: $plans->first()?->operating_unit_id;
        $effectiveYear = $year ?: $plans->first()?->year;
        $hasOverallComment = ($effectiveOuId && $effectiveYear)
            ? Bed2DraftComment::where('operating_unit_id', $effectiveOuId)
                ->where('year', $effectiveYear)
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
                ],
                [
                    'user_id' => $currentUser->id,
                    'comment' => $rawRemarks,
                ]
            );
        }

        foreach ($plans as $plan) {
            $plan->update([
                'status' => 'returned',
                'remarks' => $remarks,
            ]);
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

        return back()->with('status', "{$plans->count()} target plan(s) returned for revision.");
    }

    /**
     * Display printable official DBM BED Form No. 2 (Physical Plan).
     */
    public function printDocument(Request $request): View
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $year = (int) $request->input('year', date('Y'));
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up']);
        if ($isPrivileged && $request->filled('operating_unit_id')) {
            $operatingUnit = OperatingUnit::findOrFail($request->input('operating_unit_id'));
        } elseif ($currentUser->operating_unit_id && strtoupper($currentUser->operatingUnit?->code ?? '') !== 'PMO') {
            $operatingUnit = OperatingUnit::findOrFail($currentUser->operating_unit_id);
        } else {
            $operatingUnit = OperatingUnit::coveredForReporting()->where('is_active', true)->firstOrFail();
        }
        $operatingUnit->load(['divisionChief', 'reportingOfficer']);
        $plans = Bed2Plan::with(['pap', 'performanceIndicator', 'submittedBy', 'headApprovedBy', 'pmoApprovedBy'])
            ->where('operating_unit_id', $operatingUnit->id)
            ->where('year', $year)
            ->get();
        // Group plans by PAP
        $plansByPap = $plans->groupBy('pap_id');
        $overallAnnual = $plans->sum('annual_target');
        $overallQ1 = $plans->sum('q1_target');
        $overallQ2 = $plans->sum('q2_target');
        $overallQ3 = $plans->sum('q3_target');
        $overallQ4 = $plans->sum('q4_target');
        // Extract latest signatory records if available
        $latestApprovedPlan = $plans->firstWhere('status', 'approved') ?? $plans->first();

        return view('bed2-plans.print', [
            'operatingUnit' => $operatingUnit,
            'year' => $year,
            'plans' => $plans,
            'plansByPap' => $plansByPap,
            'overallAnnual' => $overallAnnual,
            'overallQ1' => $overallQ1,
            'overallQ2' => $overallQ2,
            'overallQ3' => $overallQ3,
            'overallQ4' => $overallQ4,
            'latestApprovedPlan' => $latestApprovedPlan,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $year = (int) $request->input('year', date('Y'));
        $isPrivileged = $currentUser->can('bed2.manage_all_units') || $currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up']);
        if ($isPrivileged && $request->filled('operating_unit_id')) {
            $operatingUnit = OperatingUnit::findOrFail($request->input('operating_unit_id'));
        } elseif ($currentUser->operating_unit_id && strtoupper($currentUser->operatingUnit?->code ?? '') !== 'PMO') {
            $operatingUnit = OperatingUnit::findOrFail($currentUser->operating_unit_id);
        } else {
            $operatingUnit = OperatingUnit::coveredForReporting()->where('is_active', true)->firstOrFail();
        }
        $plans = Bed2Plan::with(['pap', 'performanceIndicator'])
            ->where('operating_unit_id', $operatingUnit->id)
            ->where('year', $year)
            ->orderBy('pap_id')
            ->get();
        $filename = "BED-2_Physical_Plan_{$operatingUnit->code}_{$year}.csv";
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];
        $callback = function () use ($plans, $operatingUnit, $year) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM for Excel compatibility
            fwrite($file, "\xEF\xBB\xBF");
            // Header information
            fputcsv($file, ['DBM BED FORM NO. 2 - PHYSICAL PLAN']);
            fputcsv($file, ['Department:', 'Department of Agriculture (DA)']);
            fputcsv($file, ['Agency:', 'Bureau of Plant Industry (BPI)']);
            fputcsv($file, ['Operating Unit:', "{$operatingUnit->name} ({$operatingUnit->code})"]);
            fputcsv($file, ['Fiscal Year:', $year]);
            fputcsv($file, []);
            // Column Headers
            fputcsv($file, [
                'Category Banner',
                'Program / PAP Code',
                'Program / PAP Name',
                'Sub-Program / Component',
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
            ]);
            foreach ($plans as $plan) {
                fputcsv($file, [
                    $plan->pap?->category ?? 'Operations',
                    $plan->pap?->code,
                    $plan->pap?->name,
                    $plan->performanceIndicator?->sub_program,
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
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Determine whether any submitted plan or its OU/Year draft has active review comments.
     *
     * @param  Collection<int, Bed2Plan>  $plans
     */
    private function hasPendingReviewComments(Collection $plans, ?int $ouId = null, ?int $year = null): bool
    {
        $planIds = $plans->pluck('id')->filter()->values();
        if ($planIds->isNotEmpty() && Bed2PlanComment::whereIn('bed2_plan_id', $planIds)->exists()) {
            return true;
        }

        $pairs = $plans->map(fn (Bed2Plan $plan): array => [
            'operating_unit_id' => (int) $plan->operating_unit_id,
            'year' => (int) $plan->year,
        ]);

        if ($ouId && $year) {
            $pairs->push([
                'operating_unit_id' => $ouId,
                'year' => $year,
            ]);
        }

        foreach ($pairs->unique(fn (array $pair): string => "{$pair['operating_unit_id']}:{$pair['year']}") as $pair) {
            if (Bed2DraftComment::where('operating_unit_id', $pair['operating_unit_id'])
                ->where('year', $pair['year'])
                ->exists()) {
                return true;
            }
        }

        return false;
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
     * Email active Division Chief / OU Head users when BED-2 plan(s) are submitted for endorsement.
     */
    private function notifyDivisionChiefsOfSubmission(
        OperatingUnit $operatingUnit,
        User $submittedBy,
        int $year,
        int $planCount,
        float $totalAnnualTarget,
        ?Bed2Plan $bed2Plan = null
    ): void {
        try {
            $operatingUnit->loadMissing('divisionChief');

            $emails = User::role('ou-head')
                ->where('operating_unit_id', $operatingUnit->id)
                ->where('is_active', true)
                ->where('approval_status', 'approved')
                ->pluck('email');

            $chief = $operatingUnit->divisionChief;
            if ($chief && $chief->is_active && ($chief->approval_status ?? 'approved') === 'approved' && ! empty($chief->email)) {
                $emails->push($chief->email);
            }

            $recipients = $emails->filter()->unique()->values()->all();

            if (! empty($recipients)) {
                Mail::to($recipients)->send(new Bed2SubmittedToHeadMail(
                    operatingUnit: $operatingUnit,
                    submittedBy: $submittedBy,
                    year: $year,
                    planCount: $planCount,
                    totalAnnualTarget: $totalAnnualTarget,
                    bed2Plan: $bed2Plan,
                ));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
