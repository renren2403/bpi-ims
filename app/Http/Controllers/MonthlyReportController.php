<?php
#MonthlyReportController.php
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
use App\Services\Evidence\EvidencePackBuilder;
use App\Services\Spreadsheet\Ims2026WorkbookExporter;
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
        $isHead = $this->hasReportPermission($currentUser, 'reports.head_endorse', ['admin', 'ou-head']);
        $isPmoReviewer = $this->hasReportPermission($currentUser, 'reports.evaluate', ['admin', 'evaluator']);
        $canReturnReport = $this->hasReportPermission($currentUser, 'reports.return', ['admin', 'evaluator', 'ou-head']);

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

        $coveredOuIds = $operatingUnits->pluck('id')->all();
        $ouOrderMap = $operatingUnits->values()->mapWithKeys(fn (OperatingUnit $ou, int $idx): array => [(int) $ou->id => $idx]);
        $pmoPendingQueue = collect();
        $otherMonthPendingPmoCounts = collect();

        if ($isPmoReviewer && ! empty($coveredOuIds)) {
            $pmoPendingQueue = MonthlyReport::with(['operatingUnit', 'fundSource', 'submittedBy'])
                ->whereIn('operating_unit_id', $coveredOuIds)
                ->where('year', $year)
                ->where('month', $month)
                ->whereIn('status', ['head_approved', 'submitted'])
                ->orderByRaw("CASE WHEN status = 'head_approved' THEN 0 ELSE 1 END")
                ->orderBy('submitted_at')
                ->orderBy('id')
                ->get();

            $otherMonthPendingPmoCounts = MonthlyReport::whereIn('operating_unit_id', $coveredOuIds)
                ->where('year', $year)
                ->where('month', '!=', $month)
                ->where('status', 'head_approved')
                ->selectRaw('month, COUNT(*) as total')
                ->groupBy('month')
                ->orderBy('month')
                ->pluck('total', 'month');
        }

        $rawOuInput = $request->input('operating_unit_id');
        $isAllOperatingUnits = $isPmoOrExec
            && is_string($rawOuInput)
            && strtolower(trim($rawOuInput)) === 'all';

        if ($isAllOperatingUnits) {
            $selectedOuId = null;
            $selectedOu = null;
            $ouQueryParam = 'all';
        } elseif ($isPmoOrExec) {
            $requestedOuId = $request->filled('operating_unit_id') ? (int) $request->input('operating_unit_id') : null;
            if ($requestedOuId && $operatingUnits->contains('id', $requestedOuId)) {
                $selectedOuId = $requestedOuId;
            } else {
                $pendingQueueOuId = $pmoPendingQueue->first()?->operating_unit_id;
                $ouWithApproved = $pendingQueueOuId ?: Bed2Plan::where('year', $year)
                    ->where('status', 'approved')
                    ->whereIn('operating_unit_id', $coveredOuIds)
                    ->value('operating_unit_id');
                $selectedOuId = $ouWithApproved ?: $operatingUnits->first()?->id;
            }
            $selectedOu = $selectedOuId ? OperatingUnit::find($selectedOuId) : null;
            $ouQueryParam = $selectedOuId;
        } else {
            $selectedOuId = $currentUser->operating_unit_id;
            $selectedOu = $selectedOuId ? OperatingUnit::find($selectedOuId) : null;
            $ouQueryParam = null;
        }

        FundSource::defaultId();
        $approvedFundSourceIds = ($isAllOperatingUnits && ! empty($coveredOuIds))
            ? Bed2Plan::whereIn('operating_unit_id', $coveredOuIds)
                ->where('year', $year)
                ->where('status', 'approved')
                ->select('fund_source_id')
                ->distinct()
                ->pluck('fund_source_id')
                ->filter()
                ->values()
            : ($selectedOuId
                ? Bed2Plan::where('operating_unit_id', $selectedOuId)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->select('fund_source_id')
                    ->distinct()
                    ->pluck('fund_source_id')
                    ->filter()
                    ->values()
                : collect());

        $fundSources = $approvedFundSourceIds->isNotEmpty()
            ? FundSource::whereIn('id', $approvedFundSourceIds)
                ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
                ->orderBy('code')
                ->get()
            : FundSource::where('is_active', true)
                ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
                ->orderBy('code')
                ->get();

        $ouMonthReportsByFundSource = $selectedOuId
            ? MonthlyReport::where('operating_unit_id', $selectedOuId)
                ->where('year', $year)
                ->where('month', $month)
                ->get()
                ->keyBy('fund_source_id')
            : collect();

        $approvedPlanCountsByFundSource = ($isAllOperatingUnits && ! empty($coveredOuIds))
            ? Bed2Plan::whereIn('operating_unit_id', $coveredOuIds)
                ->where('year', $year)
                ->where('status', 'approved')
                ->selectRaw('fund_source_id, COUNT(*) as total')
                ->groupBy('fund_source_id')
                ->pluck('total', 'fund_source_id')
            : ($selectedOuId
                ? Bed2Plan::where('operating_unit_id', $selectedOuId)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->selectRaw('fund_source_id, COUNT(*) as total')
                    ->groupBy('fund_source_id')
                    ->pluck('total', 'fund_source_id')
                : collect());

        $rawFundSourceInput = $request->input('fund_source_id');
        $isConsolidatedFundSources = is_string($rawFundSourceInput)
            && strtolower(trim($rawFundSourceInput)) === 'all';
        $requestedFundSourceId = (! $isConsolidatedFundSources && $request->filled('fund_source_id'))
            ? (int) $request->input('fund_source_id')
            : null;
        $fundSourceOrderMap = $fundSources
            ->values()
            ->mapWithKeys(fn (FundSource $fs, int $idx): array => [(int) $fs->id => $idx]);

        if ($isConsolidatedFundSources) {
            $selectedFundSource = null;
            $selectedFundSourceId = null;
            $fundSourceQueryParam = 'all';
        } elseif ($requestedFundSourceId && $fundSources->contains('id', $requestedFundSourceId)) {
            $selectedFundSource = $fundSources->firstWhere('id', $requestedFundSourceId);
            $selectedFundSourceId = (int) ($selectedFundSource?->id ?? FundSource::defaultId());
            $fundSourceQueryParam = $selectedFundSourceId;
        } elseif (! $isAllOperatingUnits && $fundSources->count() > 1) {
            $preferredFundSource = null;
            if ($isPmoReviewer) {
                $preferredFundSource = $fundSources->first(fn (FundSource $fs): bool => $ouMonthReportsByFundSource->get($fs->id)?->status === 'head_approved')
                    ?? $fundSources->first(fn (FundSource $fs): bool => $ouMonthReportsByFundSource->get($fs->id)?->status === 'submitted');
            } elseif ($isHead) {
                $preferredFundSource = $fundSources->first(fn (FundSource $fs): bool => $ouMonthReportsByFundSource->get($fs->id)?->status === 'submitted');
            } else {
                $preferredFundSource = $fundSources->first(fn (FundSource $fs): bool => $ouMonthReportsByFundSource->get($fs->id)?->status === 'returned');
            }
            $selectedFundSource = $preferredFundSource ?? $fundSources->first() ?? FundSource::find(FundSource::defaultId());
            $selectedFundSourceId = (int) ($selectedFundSource?->id ?? FundSource::defaultId());
            $fundSourceQueryParam = $selectedFundSourceId;
        } else {
            $selectedFundSource = $fundSources->first() ?? FundSource::find(FundSource::defaultId());
            $selectedFundSourceId = (int) ($selectedFundSource?->id ?? FundSource::defaultId());
            $fundSourceQueryParam = $selectedFundSourceId;
        }

        if ($isAllOperatingUnits) {
            $allOuIdsByFundSource = ! empty($coveredOuIds)
                ? Bed2Plan::whereIn('operating_unit_id', $coveredOuIds)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->select('fund_source_id', 'operating_unit_id')
                    ->distinct()
                    ->get()
                    ->groupBy('fund_source_id')
                    ->map(fn (Collection $rows): Collection => $rows->pluck('operating_unit_id')->unique()->values())
                : collect();

            $allMonthReportsByFs = ! empty($coveredOuIds)
                ? MonthlyReport::whereIn('operating_unit_id', $coveredOuIds)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->get()
                    ->groupBy('fund_source_id')
                : collect();

            $fundSourceStatusItems = $fundSources->map(function (FundSource $fs) use ($allOuIdsByFundSource, $allMonthReportsByFs, $approvedPlanCountsByFundSource): array {
                $participatingOuIds = $allOuIdsByFundSource->get($fs->id, collect());
                $participatingCount = $participatingOuIds->count();
                $fsReports = $allMonthReportsByFs->get($fs->id, collect())->keyBy('operating_unit_id');

                $validatedCount = $participatingOuIds->filter(fn (int $ouId): bool => $fsReports->get($ouId)?->status === 'evaluated')->count();
                $statuses = $participatingOuIds->map(fn (int $ouId): string => $fsReports->get($ouId)?->status ?? 'not_started');

                if ($participatingCount > 0 && $validatedCount >= $participatingCount) {
                    $status = 'evaluated';
                } elseif ($statuses->contains('returned')) {
                    $status = 'returned';
                } elseif ($statuses->contains('head_approved')) {
                    $status = 'head_approved';
                } elseif ($statuses->contains('submitted')) {
                    $status = 'submitted';
                } elseif ($statuses->contains('draft')) {
                    $status = 'draft';
                } else {
                    $status = 'not_started';
                }

                [$dotClass, $badgeClass] = match ($status) {
                    'evaluated' => ['bg-emerald-500', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                    'head_approved' => ['bg-indigo-500', 'bg-indigo-50 text-indigo-700 border-indigo-200'],
                    'submitted' => ['bg-amber-500', 'bg-amber-50 text-amber-800 border-amber-200'],
                    'returned' => ['bg-rose-500', 'bg-rose-50 text-rose-700 border-rose-200'],
                    'draft' => ['bg-sky-500', 'bg-sky-50 text-sky-700 border-sky-200'],
                    default => ['bg-slate-400', 'bg-slate-100 text-slate-600 border-slate-200'],
                };

                return [
                    'fund_source' => $fs,
                    'report' => null,
                    'status' => $status,
                    'label' => $participatingCount > 0 ? "{$validatedCount}/{$participatingCount} OUs Validated" : 'No Baselines',
                    'dot_class' => $dotClass,
                    'badge_class' => $badgeClass,
                    'plan_count' => (int) ($approvedPlanCountsByFundSource[$fs->id] ?? 0),
                ];
            })->values();
        } else {
            $fundSourceStatusItems = $fundSources->map(function (FundSource $fs) use ($ouMonthReportsByFundSource, $approvedPlanCountsByFundSource): array {
                /** @var MonthlyReport|null $report */
                $report = $ouMonthReportsByFundSource->get($fs->id);
                $status = $report?->status ?? 'not_started';
                [$label, $dotClass, $badgeClass] = match ($status) {
                    'evaluated' => ['Validated', 'bg-emerald-500', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                    'head_approved' => ['For PMO', 'bg-indigo-500', 'bg-indigo-50 text-indigo-700 border-indigo-200'],
                    'submitted' => ['For Chief', 'bg-amber-500', 'bg-amber-50 text-amber-800 border-amber-200'],
                    'returned' => ['Returned', 'bg-rose-500', 'bg-rose-50 text-rose-700 border-rose-200'],
                    'draft' => ['Draft', 'bg-sky-500', 'bg-sky-50 text-sky-700 border-sky-200'],
                    default => ['Not Started', 'bg-slate-400', 'bg-slate-100 text-slate-600 border-slate-200'],
                };

                return [
                    'fund_source' => $fs,
                    'report' => $report,
                    'status' => $status,
                    'label' => $label,
                    'dot_class' => $dotClass,
                    'badge_class' => $badgeClass,
                    'plan_count' => (int) ($approvedPlanCountsByFundSource[$fs->id] ?? 0),
                ];
            })->values();
        }

        $fundSourceStatusSummary = [
            'total' => $fundSourceStatusItems->count(),
            'evaluated' => $fundSourceStatusItems->where('status', 'evaluated')->count(),
            'pending_pmo' => $fundSourceStatusItems->where('status', 'head_approved')->count(),
            'pending_head' => $fundSourceStatusItems->where('status', 'submitted')->count(),
            'returned' => $fundSourceStatusItems->where('status', 'returned')->count(),
        ];

        $isAnyConsolidatedMode = $isAllOperatingUnits || $isConsolidatedFundSources;

        $nextPendingPmoReport = $pmoPendingQueue->first(function (MonthlyReport $item) use ($selectedOuId, $selectedFundSourceId, $isAnyConsolidatedMode): bool {
            if ($item->status !== 'head_approved') {
                return false;
            }
            if ($isAnyConsolidatedMode) {
                return true;
            }

            return (int) $item->operating_unit_id !== (int) $selectedOuId || (int) $item->fund_source_id !== (int) $selectedFundSourceId;
        });

        $reportingPeriodsByMonth = ReportingPeriod::where('year', $year)
            ->get()
            ->keyBy('month');
        $reportingPeriod = $reportingPeriodsByMonth->get($month);
        $isPeriodOpen = $reportingPeriod !== null && $reportingPeriod->isCurrentlyOpen();

        if ($isAllOperatingUnits) {
            $approvedPlans = ! empty($coveredOuIds)
                ? Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'fundSource'])
                    ->whereIn('operating_unit_id', $coveredOuIds)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->when(! $isConsolidatedFundSources, fn ($q) => $q->where('fund_source_id', $selectedFundSourceId))
                    ->get()
                    ->sortBy(function (Bed2Plan $plan) use ($isConsolidatedFundSources, $fundSourceOrderMap, $ouOrderMap): array {
                        if ($isConsolidatedFundSources) {
                            return [
                                $fundSourceOrderMap->get((int) $plan->fund_source_id, 9999),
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

            $consolidatedReportsByKey = ! empty($coveredOuIds)
                ? MonthlyReport::with(['operatingUnit', 'fundSource', 'items.meansOfVerification', 'submittedBy', 'headApprovedBy', 'evaluatedBy'])
                    ->whereIn('operating_unit_id', $coveredOuIds)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->when(! $isConsolidatedFundSources, fn ($q) => $q->where('fund_source_id', $selectedFundSourceId))
                    ->get()
                    ->keyBy(fn (MonthlyReport $report): string => "{$report->operating_unit_id}:{$report->fund_source_id}")
                : collect();

            $consolidatedReportsByFundSource = collect();
            $monthlyReport = null;
            $reportItemsByPlan = $consolidatedReportsByKey
                ->flatMap(fn (MonthlyReport $report): Collection => $report->items)
                ->keyBy('bed2_plan_id');
        } elseif ($selectedOuId && $isConsolidatedFundSources) {
            $approvedPlans = Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'fundSource'])
                ->where('operating_unit_id', $selectedOuId)
                ->where('year', $year)
                ->where('status', 'approved')
                ->get()
                ->sortBy(function (Bed2Plan $plan) use ($fundSourceOrderMap): array {
                    return [
                        $fundSourceOrderMap->get((int) $plan->fund_source_id, 9999),
                        (int) $plan->pap_id,
                        (int) $plan->id,
                    ];
                })
                ->values();

            $consolidatedReportsByFundSource = MonthlyReport::with(['operatingUnit', 'fundSource', 'items.meansOfVerification', 'submittedBy', 'headApprovedBy', 'evaluatedBy'])
                ->where('operating_unit_id', $selectedOuId)
                ->where('year', $year)
                ->where('month', $month)
                ->get()
                ->keyBy('fund_source_id');

            $consolidatedReportsByKey = $consolidatedReportsByFundSource
                ->keyBy(fn (MonthlyReport $report): string => "{$report->operating_unit_id}:{$report->fund_source_id}");

            $monthlyReport = null;
            $reportItemsByPlan = $consolidatedReportsByFundSource
                ->flatMap(fn (MonthlyReport $report): Collection => $report->items)
                ->keyBy('bed2_plan_id');
        } else {
            $approvedPlans = $selectedOuId
                ? Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'fundSource'])
                    ->where('operating_unit_id', $selectedOuId)
                    ->where('year', $year)
                    ->where('fund_source_id', $selectedFundSourceId)
                    ->where('status', 'approved')
                    ->orderBy('pap_id')
                    ->orderBy('id')
                    ->get()
                : collect();

            $consolidatedReportsByFundSource = collect();
            $consolidatedReportsByKey = collect();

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
        }

        $consolidatedScopePairs = $isAnyConsolidatedMode
            ? $approvedPlans
                ->unique(fn (Bed2Plan $p): string => "{$p->operating_unit_id}:{$p->fund_source_id}")
                ->map(function (Bed2Plan $p) use ($consolidatedReportsByKey): array {
                    $key = "{$p->operating_unit_id}:{$p->fund_source_id}";

                    return [
                        'key' => $key,
                        'operating_unit' => $p->operatingUnit,
                        'fund_source' => $p->fundSource,
                        'report' => $consolidatedReportsByKey->get($key),
                    ];
                })
                ->values()
            : collect();

        $consolidatedScopeSummary = [
            'total_pairs' => $consolidatedScopePairs->count(),
            'evaluated_pairs' => $consolidatedScopePairs->filter(fn (array $pair): bool => $pair['report']?->status === 'evaluated')->count(),
            'operating_unit_count' => $consolidatedScopePairs->pluck('operating_unit.id')->filter()->unique()->count(),
            'fund_source_count' => $consolidatedScopePairs->pluck('fund_source.id')->filter()->unique()->count(),
            'codes' => $consolidatedScopePairs->pluck('fund_source.code')->filter()->unique()->values()->all(),
        ];

        $yearReportsByMonth = collect();
        $monthTabStatusByMonth = [];

        if ($isAllOperatingUnits && ! empty($coveredOuIds)) {
            $allYearReports = MonthlyReport::whereIn('operating_unit_id', $coveredOuIds)
                ->where('year', $year)
                ->when(! $isConsolidatedFundSources, fn ($q) => $q->where('fund_source_id', $selectedFundSourceId))
                ->get()
                ->groupBy('month');

            $expectedPairs = max(1, (int) $consolidatedScopeSummary['total_pairs']);
            for ($m = 1; $m <= 12; $m++) {
                $monthReports = $allYearReports->get($m, collect());
                if ($monthReports->isEmpty()) {
                    continue;
                }
                $statuses = $monthReports->pluck('status');
                $evaluatedCount = $statuses->filter(fn (string $s): bool => $s === 'evaluated')->count();
                if ($evaluatedCount >= $expectedPairs) {
                    $monthTabStatusByMonth[$m] = 'evaluated';
                } elseif ($statuses->contains('returned')) {
                    $monthTabStatusByMonth[$m] = 'returned';
                } elseif ($statuses->contains('head_approved')) {
                    $monthTabStatusByMonth[$m] = 'head_approved';
                } elseif ($statuses->contains('submitted')) {
                    $monthTabStatusByMonth[$m] = 'submitted';
                } else {
                    $monthTabStatusByMonth[$m] = 'draft';
                }
            }
        } elseif ($selectedOuId && $isConsolidatedFundSources) {
            $allYearReports = MonthlyReport::where('operating_unit_id', $selectedOuId)
                ->where('year', $year)
                ->get()
                ->groupBy('month');

            $expectedFundCount = max(1, $approvedFundSourceIds->count());
            for ($m = 1; $m <= 12; $m++) {
                $monthReports = $allYearReports->get($m, collect());
                if ($monthReports->isEmpty()) {
                    continue;
                }
                $statuses = $monthReports->pluck('status');
                $evaluatedCount = $statuses->filter(fn (string $s): bool => $s === 'evaluated')->count();
                if ($evaluatedCount >= $expectedFundCount) {
                    $monthTabStatusByMonth[$m] = 'evaluated';
                } elseif ($statuses->contains('returned')) {
                    $monthTabStatusByMonth[$m] = 'returned';
                } elseif ($statuses->contains('head_approved')) {
                    $monthTabStatusByMonth[$m] = 'head_approved';
                } elseif ($statuses->contains('submitted')) {
                    $monthTabStatusByMonth[$m] = 'submitted';
                } else {
                    $monthTabStatusByMonth[$m] = 'draft';
                }
            }
        } elseif ($selectedOuId) {
            $yearReportsByMonth = MonthlyReport::where('operating_unit_id', $selectedOuId)
                ->where('year', $year)
                ->where('fund_source_id', $selectedFundSourceId)
                ->get()
                ->keyBy('month');
            $monthTabStatusByMonth = $yearReportsByMonth
                ->map(fn (MonthlyReport $report): string => $report->status)
                ->all();
        }

        $otherMonthsActuals = $this->getOtherMonthsActuals($approvedPlans->pluck('id'), $year, $month);

        $activeUnlock = $isAnyConsolidatedMode ? null : $this->getActiveUnlock($monthlyReport);
        $hasActiveUnlock = $activeUnlock !== null;
        $reportStatus = $isAnyConsolidatedMode ? 'consolidated' : ($monthlyReport?->status ?? 'draft');
        $canCreateReport = ! $isAnyConsolidatedMode && ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.create', ['admin', 'encoder']);
        $canEditReport = ! $isAnyConsolidatedMode && ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.edit', ['admin', 'encoder']);
        $canSubmitReport = ! $isAnyConsolidatedMode && ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.submit', ['admin', 'encoder']);
        $canUploadMov = ! $isAnyConsolidatedMode && ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.upload_mov', ['admin', 'encoder']);
        $canDeleteMov = ! $isAnyConsolidatedMode && ! $currentUser->hasRole('higher-up') && $this->hasReportPermission($currentUser, 'reports.delete_mov', ['admin', 'encoder']);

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

        $timelineData = (! $isAnyConsolidatedMode && $monthlyReport)
            ? $this->buildReportTimeline($monthlyReport)
            : ['entries' => collect(), 'latest_return' => null];
        $reportTimeline = $timelineData['entries'];
        $latestReturnEntry = $timelineData['latest_return'];

        $movGateMode = $this->resolveMovGateMode();
        $evidenceMovCount = (int) $reportItemsByPlan->sum(fn (MonthlyReportItem $item): int => $item->meansOfVerification->count());
        $missingMovIndicators = [];
        if ($movGateMode !== 'off') {
            foreach ($approvedPlans as $plan) {
                /** @var MonthlyReportItem|null $savedItem */
                $savedItem = $reportItemsByPlan->get($plan->id);
                if ($savedItem !== null && (float) $savedItem->actual > 0.0 && $savedItem->meansOfVerification->isEmpty()) {
                    $missingMovIndicators[] = $plan->performanceIndicator?->name ?? "Indicator #{$plan->id}";
                }
            }
        }
        $missingMovSummary = [
            'count' => count($missingMovIndicators),
            'indicators' => $missingMovIndicators,
        ];

        $months = self::MONTHS;

        return view('monthly-reports.index', compact(
            'months',
            'year',
            'month',
            'availableYears',
            'operatingUnits',
            'selectedOu',
            'selectedOuId',
            'isAllOperatingUnits',
            'isAnyConsolidatedMode',
            'ouQueryParam',
            'approvedFundSourceIds',
            'fundSources',
            'fundSourceStatusItems',
            'fundSourceStatusSummary',
            'selectedFundSource',
            'selectedFundSourceId',
            'isConsolidatedFundSources',
            'fundSourceQueryParam',
            'consolidatedReportsByFundSource',
            'consolidatedReportsByKey',
            'consolidatedScopePairs',
            'consolidatedScopeSummary',
            'yearReportsByMonth',
            'monthTabStatusByMonth',
            'pmoPendingQueue',
            'otherMonthPendingPmoCounts',
            'nextPendingPmoReport',
            'reportingPeriodsByMonth',
            'reportingPeriod',
            'isPeriodOpen',
            'hasActiveUnlock',
            'activeUnlock',
            'approvedPlans',
            'monthlyReport',
            'reportItemsByPlan',
            'otherMonthsActuals',
            'reportStatus',
            'reportTimeline',
            'latestReturnEntry',
            'movGateMode',
            'evidenceMovCount',
            'missingMovSummary',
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

        $movGateMode = $this->resolveMovGateMode();
        $movCountsByIndicator = $existingReport
            ? $existingReport->items()
                ->withCount('meansOfVerification')
                ->get()
                ->pluck('means_of_verification_count', 'performance_indicator_id')
            : collect();

        $rcaErrors = [];
        $missingActualIndicators = [];
        $missingMovIndicators = [];
        $preparedItems = [];

        foreach ($approvedPlans as $planId => $plan) {
            $rowInput = $submittedItems->get($planId, []);
            $rawActual = $rowInput['actual'] ?? null;

            if ($action === 'submit' && ($rawActual === null || $rawActual === '')) {
                $missingActualIndicators[] = $plan->performanceIndicator?->name ?? "Indicator #{$planId}";
            }

            $monthlyActual = $rawActual !== null && $rawActual !== '' ? (float) $rawActual : 0.0;
            if ($movGateMode !== 'off' && $monthlyActual > 0.0 && (int) ($movCountsByIndicator[$plan->performance_indicator_id] ?? 0) === 0) {
                $missingMovIndicators[] = $plan->performanceIndicator?->name ?? "Indicator #{$planId}";
            }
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

        if ($action === 'submit' && $movGateMode === 'strict' && ! empty($missingMovIndicators)) {
            $list = implode(', ', array_slice($missingMovIndicators, 0, 3));
            $suffix = count($missingMovIndicators) > 3 ? ' and '.(count($missingMovIndicators) - 3).' more' : '';

            return back()->withInput()->with(
                'error',
                "Cannot submit: COA evidence (MOV) is required for indicators reporting actuals > 0. Please attach at least one MOV file for: {$list}{$suffix}."
            );
        }

        $wasReturned = $existingReport?->status === 'returned';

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
            $auditValues = [
                'year' => $year,
                'month' => $month,
                'status' => $report->status,
                'items' => count($preparedItems),
                'resubmitted' => $action === 'submit' && $wasReturned,
            ];
            if ($action === 'submit' && $movGateMode !== 'off') {
                $auditValues['missing_mov_count'] = count($missingMovIndicators);
                if (! empty($missingMovIndicators)) {
                    $auditValues['missing_mov_indicators'] = array_slice($missingMovIndicators, 0, 10);
                }
            }

            AuditLog::record(
                action: $action === 'submit' ? 'monthly_report.submitted' : 'monthly_report.saved_draft',
                auditable: $report,
                newValues: $auditValues,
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

        $redirect = redirect()
            ->route('monthly-reports.index', ['year' => $year, 'month' => $month, 'operating_unit_id' => $ouId, 'fund_source_id' => $fundSourceId])
            ->with('status', $msg);

        if ($action === 'submit' && $movGateMode === 'warn' && ! empty($missingMovIndicators)) {
            $redirect->with(
                'mov_warning',
                sprintf(
                    'Submitted with COA Evidence Notice: %d indicator(s) reported accomplishments > 0 without an attached MOV file. Attach supporting proofs before PMO evaluation if required.',
                    count($missingMovIndicators)
                )
            );
        }

        return $redirect;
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
     * Batch-endorse all submitted monthly reports across Funding Sources (and OUs for PMO/Admin).
     */
    public function batchHeadApprove(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $this->hasReportPermission($currentUser, 'reports.head_endorse', ['admin', 'ou-head'])) {
            abort(403, 'Only users with Division endorsement authority (reports.head_endorse) may endorse monthly reports.');
        }

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2099'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'operating_unit_id' => ['nullable', 'string'],
            'fund_source_id' => ['nullable', 'string'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $rawOu = strtolower(trim((string) ($validated['operating_unit_id'] ?? '')));
        $rawFs = strtolower(trim((string) ($validated['fund_source_id'] ?? '')));

        $canManageAnyUnit = $currentUser->hasAnyRole(['superadmin', 'admin']) || $currentUser->can('bed2.manage_all_units');
        if (! $canManageAnyUnit) {
            if ($rawOu !== '' && $rawOu !== 'all' && (int) $rawOu !== (int) $currentUser->operating_unit_id) {
                abort(403, 'Unauthorized access to another Operating Unit monthly reports.');
            }
            $ouId = (int) $currentUser->operating_unit_id;
        } else {
            $ouId = ($rawOu !== '' && $rawOu !== 'all' && is_numeric($rawOu)) ? (int) $rawOu : null;
        }

        $fsId = ($rawFs !== '' && $rawFs !== 'all' && is_numeric($rawFs)) ? (int) $rawFs : null;

        $reports = MonthlyReport::with(['operatingUnit', 'fundSource', 'submittedBy'])
            ->where('year', $year)
            ->where('month', $month)
            ->where('status', 'submitted')
            ->when($ouId, fn ($q) => $q->where('operating_unit_id', $ouId))
            ->when($fsId, fn ($q) => $q->where('fund_source_id', $fsId))
            ->get();

        if ($reports->isEmpty()) {
            return back()->with('error', 'No submitted monthly reports found to endorse for the selected scope.');
        }

        foreach ($reports as $report) {
            $report->update([
                'status' => 'head_approved',
                'head_approved_by' => $currentUser->id,
                'head_approved_at' => now(),
            ]);

            try {
                AuditLog::record(
                    action: 'monthly_report.head_approved',
                    auditable: $report,
                    newValues: ['status' => 'head_approved', 'batch' => true],
                    request: $request
                );
            } catch (Throwable $e) {
                report($e);
            }

            $this->notifyMonthlyWorkflowEvent('head_approved', $report, $currentUser);
        }

        return back()->with('status', "Batch-endorsed {$reports->count()} monthly report(s) to PMO for evaluation.");
    }

    /**
     * Batch-validate and lock all pending monthly reports across Funding Sources / Operating Units.
     */
    public function batchEvaluate(Request $request): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $this->hasReportPermission($currentUser, 'reports.evaluate', ['admin', 'evaluator'])) {
            abort(403, 'Only authorized PMO Evaluators (reports.evaluate) may certify monthly reports.');
        }

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2099'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'operating_unit_id' => ['nullable', 'string'],
            'fund_source_id' => ['nullable', 'string'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $rawOu = strtolower(trim((string) ($validated['operating_unit_id'] ?? '')));
        $rawFs = strtolower(trim((string) ($validated['fund_source_id'] ?? '')));

        $ouId = ($rawOu !== '' && $rawOu !== 'all' && is_numeric($rawOu)) ? (int) $rawOu : null;
        $fsId = ($rawFs !== '' && $rawFs !== 'all' && is_numeric($rawFs)) ? (int) $rawFs : null;

        $reports = MonthlyReport::with(['operatingUnit', 'fundSource', 'submittedBy'])
            ->where('year', $year)
            ->where('month', $month)
            ->whereIn('status', ['head_approved', 'submitted'])
            ->when($ouId, fn ($q) => $q->where('operating_unit_id', $ouId))
            ->when($fsId, fn ($q) => $q->where('fund_source_id', $fsId))
            ->get();

        if ($reports->isEmpty()) {
            return back()->with('error', 'No monthly reports awaiting PMO validation for the selected scope.');
        }

        foreach ($reports as $report) {
            $report->update([
                'status' => 'evaluated',
                'evaluated_by' => $currentUser->id,
                'evaluated_at' => now(),
            ]);

            try {
                AuditLog::record(
                    action: 'monthly_report.evaluated',
                    auditable: $report,
                    newValues: ['status' => 'evaluated', 'batch' => true],
                    request: $request
                );
            } catch (Throwable $e) {
                report($e);
            }

            $this->notifyMonthlyWorkflowEvent('evaluated', $report, $currentUser);
        }

        return back()->with('status', "Batch-validated and locked {$reports->count()} monthly report(s) by PMO.");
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
        $rawRemarks = trim($validated['remarks']);
        $report->update([
            'status' => 'returned',
            'remarks' => "Returned by {$stage}: {$rawRemarks}",
        ]);

        try {
            AuditLog::record(
                action: 'monthly_report.returned',
                auditable: $report,
                newValues: [
                    'status' => 'returned',
                    'stage' => $stage,
                    'reason' => $rawRemarks,
                    'remarks' => $report->remarks,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->notifyMonthlyWorkflowEvent('returned', $report, $currentUser, $stage, $rawRemarks);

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

        try {
            AuditLog::record(
                action: 'mov.uploaded',
                auditable: $mov,
                newValues: [
                    'monthly_report_id' => $report->id,
                    'operating_unit_id' => $report->operating_unit_id,
                    'year' => $year,
                    'month' => $month,
                    'bed2_plan_id' => $plan->id,
                    'file_name' => $mov->file_name,
                    'file_type' => $mov->file_type,
                    'file_size' => $mov->file_size,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $previewKind = $mov->previewKind();

        return response()->json([
            'success' => true,
            'mov' => [
                'id' => $mov->id,
                'file_name' => $mov->file_name,
                'size_kb' => max(1, (int) ceil(($mov->file_size ?? 0) / 1024)),
                'preview_url' => $previewKind !== null ? route('monthly-reports.mov.preview', $mov) : null,
                'is_previewable' => $previewKind !== null,
                'preview_kind' => $previewKind,
                'download_url' => route('monthly-reports.mov.download', $mov),
                'delete_url' => route('monthly-reports.mov.destroy', $mov),
            ],
        ]);
    }

    /**
     * Stream an attached PDF or image MOV file inline for modal preview.
     */
    public function previewMov(MeansOfVerification $mov): StreamedResponse
    {
        $absolutePath = $this->authorizeAndResolveMovFile($mov, 'preview');

        if (! $mov->isPreviewable()) {
            abort(415, 'Inline preview is only supported for PDF and image files. Please download this file instead.');
        }

        $safeFilename = str_replace(['"', "\r", "\n", '\\', '/'], '', basename((string) $mov->file_name)) ?: 'document';

        return response()->stream(function () use ($absolutePath): void {
            $stream = fopen($absolutePath, 'rb');
            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mov->resolvedMimeType(),
            'Content-Disposition' => 'inline; filename="'.$safeFilename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Download an attached Means of Verification (MOV) file.
     */
    public function downloadMov(MeansOfVerification $mov): StreamedResponse
    {
        $absolutePath = $this->authorizeAndResolveMovFile($mov, 'download');

        return response()->streamDownload(function () use ($absolutePath): void {
            $stream = fopen($absolutePath, 'rb');
            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }
        }, $mov->file_name, [
            'Content-Type' => $mov->resolvedMimeType(),
        ]);
    }

    /**
     * Delete an attached MOV file while the monthly report is editable.
     */
    public function deleteMov(Request $request, MeansOfVerification $mov): JsonResponse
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

        $oldValues = [
            'monthly_report_id' => $report->id,
            'operating_unit_id' => $report->operating_unit_id,
            'year' => $report->year,
            'month' => $report->month,
            'file_name' => $mov->file_name,
            'file_type' => $mov->file_type,
            'file_size' => $mov->file_size,
        ];

        $absolutePath = $mov->file_path ? storage_path('app/'.$mov->file_path) : null;
        if ($absolutePath && is_file($absolutePath)) {
            @unlink($absolutePath);
        }
        $mov->delete();

        try {
            AuditLog::record(
                action: 'mov.deleted',
                auditable: $mov,
                oldValues: $oldValues,
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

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
        $isAllOus = (bool) ($ctx['isAllOperatingUnits'] ?? false);
        $isConsolidatedFunds = (bool) ($ctx['isConsolidatedFundSources'] ?? false);
        $ouCode = $ctx['selectedOu']?->code ?? 'UNIT';
        if ($isAllOus && $isConsolidatedFunds) {
            $filename = "Monthly-Accomplishment-BUREAU-ALL-FUNDS-FY{$year}-M{$month}.csv";
        } elseif ($isAllOus) {
            $bannerCode = $ctx['selectedFundSource']?->code ?? 'BANNER';
            $filename = "Monthly-Accomplishment-ALL-OUS-{$bannerCode}-FY{$year}-M{$month}.csv";
        } else {
            $fundCode = $isConsolidatedFunds
                ? '-ALL-FUNDS'
                : ($ctx['selectedFundSource']?->code ? "-{$ctx['selectedFundSource']->code}" : '');
            $filename = "Monthly-Accomplishment-{$ouCode}{$fundCode}-FY{$year}-M{$month}.csv";
        }

        return response()->streamDownload(function () use ($ctx, $month, $monthName, $year, $isAllOus, $isConsolidatedFunds): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            $headers = [];
            if ($isAllOus) {
                $headers[] = 'Operating Unit';
                $headers[] = 'Funding Source';
                $headers[] = 'Report Status';
            } elseif ($isConsolidatedFunds) {
                $headers[] = 'Funding Source';
                $headers[] = 'Report Status';
            }
            array_push(
                $headers,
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
            );
            fputcsv($handle, $headers);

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

                $row = [];
                if ($isAllOus) {
                    $ou = $plan->operatingUnit;
                    $fs = $plan->fundSource;
                    $pairReport = $ctx['consolidatedReportsByKey']->get("{$plan->operating_unit_id}:{$plan->fund_source_id}");
                    $row[] = $ou ? "{$ou->name} ({$ou->code})" : 'N/A';
                    $row[] = $fs ? "[{$fs->code}] {$fs->name}" : FundSource::DEFAULT_CODE;
                    $row[] = strtoupper(str_replace('_', ' ', $pairReport?->status ?? 'not_started'));
                } elseif ($isConsolidatedFunds) {
                    $fs = $plan->fundSource;
                    $fsReport = $ctx['consolidatedReportsByFundSource']->get($plan->fund_source_id);
                    $row[] = $fs ? "[{$fs->code}] {$fs->name}" : FundSource::DEFAULT_CODE;
                    $row[] = strtoupper(str_replace('_', ' ', $fsReport?->status ?? 'not_started'));
                }

                array_push(
                    $row,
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
                );
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportXlsx(Request $request, Ims2026WorkbookExporter $exporter): StreamedResponse
    {
        $ctx = $this->resolveExportContext($request);
        $year = $ctx['year'];
        $month = $ctx['month'];
        $isAllOus = (bool) ($ctx['isAllOperatingUnits'] ?? false);
        $isConsolidatedFunds = (bool) ($ctx['isConsolidatedFundSources'] ?? false);
        $ouCode = $ctx['selectedOu']?->code ?? 'UNIT';

        if ($isAllOus && $isConsolidatedFunds) {
            $filename = "Monthly-Accomplishment-BUREAU-ALL-FUNDS-FY{$year}-M{$month}.xlsx";
        } elseif ($isAllOus) {
            $bannerCode = $ctx['selectedFundSource']?->code ?? 'BANNER';
            $filename = "Monthly-Accomplishment-ALL-OUS-{$bannerCode}-FY{$year}-M{$month}.xlsx";
        } else {
            $fundCode = $isConsolidatedFunds
                ? '-ALL-FUNDS'
                : ($ctx['selectedFundSource']?->code ? "-{$ctx['selectedFundSource']->code}" : '');
            $filename = "Monthly-Accomplishment-{$ouCode}{$fundCode}-FY{$year}-M{$month}.xlsx";
        }

        $binary = $exporter->buildMonthlyWorkbook($ctx)->toBinary();

        return response()->streamDownload(function () use ($binary): void {
            echo $binary;
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Download a 1-click ZIP Evidence Pack containing all scoped monthly MOV files and a COA manifest.
     */
    public function exportEvidencePack(Request $request, EvidencePackBuilder $builder): StreamedResponse|RedirectResponse
    {
        $ctx = $this->resolveExportContext($request);
        $year = (int) $ctx['year'];
        $month = (int) $ctx['month'];
        $monthTag = sprintf('%02d', $month);
        $isAllOus = (bool) ($ctx['isAllOperatingUnits'] ?? false);
        $isConsolidatedFunds = (bool) ($ctx['isConsolidatedFundSources'] ?? false);
        $ouSlug = $isAllOus ? 'BUREAU' : ($ctx['selectedOu']?->code ?? 'UNIT');
        $fundSlug = $isConsolidatedFunds ? 'ALL-FUNDS' : ($ctx['selectedFundSource']?->code ?? FundSource::DEFAULT_CODE);

        $itemIds = $ctx['reportItemsByPlan']->pluck('id')->filter()->values();
        $movs = $itemIds->isNotEmpty()
            ? MeansOfVerification::with([
                'uploadedBy',
                'monthlyReportItem.monthlyReport.operatingUnit',
                'monthlyReportItem.monthlyReport.fundSource',
                'monthlyReportItem.bed2Plan.pap',
                'monthlyReportItem.bed2Plan.performanceIndicator',
            ])
                ->whereIn('monthly_report_item_id', $itemIds)
                ->get()
            : collect();

        if ($movs->isEmpty()) {
            return back()->with('error', 'No MOV evidence files are attached for the selected monthly reporting scope.');
        }

        $archiveTitle = "BPI-IPMS COA Evidence Pack — {$ouSlug} / {$fundSlug} / {$ctx['monthName']} {$year}";
        $result = $builder->buildZip($movs, $archiveTitle);
        $downloadName = "BPI_Evidence_Pack_{$ouSlug}_{$fundSlug}_{$year}_{$monthTag}.zip";

        try {
            AuditLog::record(
                action: 'mov.evidence_pack_downloaded',
                newValues: [
                    'scope' => 'monthly',
                    'year' => $year,
                    'month' => $month,
                    'operating_unit_id' => $ctx['ouQueryParam'],
                    'fund_source_id' => $ctx['fundSourceQueryParam'],
                    'files_packed' => $result['packed_files'],
                    'missing_files' => $result['missing_files'],
                    'filename' => $downloadName,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        $zipPath = $result['path'];

        return response()->streamDownload(function () use ($zipPath): void {
            try {
                $stream = fopen($zipPath, 'rb');
                if ($stream !== false) {
                    fpassthru($stream);
                    fclose($stream);
                }
            } finally {
                @unlink($zipPath);
            }
        }, $downloadName, [
            'Content-Type' => 'application/zip',
        ]);
    }

    private function resolveMovGateMode(): string
    {
        $raw = strtolower(trim((string) config('bpi.mov_gate_mode', 'warn')));

        return in_array($raw, ['warn', 'strict', 'off'], true) ? $raw : 'warn';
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
        $rawOuInput = $request->input('operating_unit_id');
        $isAllOperatingUnits = $isPmoOrExec
            && is_string($rawOuInput)
            && strtolower(trim($rawOuInput)) === 'all';
        $rawFundSourceInput = $request->input('fund_source_id');
        $isConsolidatedFundSources = is_string($rawFundSourceInput)
            && strtolower(trim($rawFundSourceInput)) === 'all';

        if ($isAllOperatingUnits) {
            $operatingUnits = OperatingUnit::coveredForReporting()
                ->where('is_active', true)
                ->orderBy('code')
                ->get();
            $coveredOuIds = $operatingUnits->pluck('id')->all();
            $ouOrderMap = $operatingUnits->values()->mapWithKeys(fn (OperatingUnit $ou, int $idx): array => [(int) $ou->id => $idx]);

            $approvedFundSourceIds = ! empty($coveredOuIds)
                ? Bed2Plan::whereIn('operating_unit_id', $coveredOuIds)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->select('fund_source_id')
                    ->distinct()
                    ->pluck('fund_source_id')
                    ->filter()
                    ->values()
                : collect();

            $consolidatedFundSources = $approvedFundSourceIds->isNotEmpty()
                ? FundSource::whereIn('id', $approvedFundSourceIds)
                    ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
                    ->orderBy('code')
                    ->get()
                : FundSource::where('is_active', true)
                    ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
                    ->orderBy('code')
                    ->get();

            $fundSourceOrderMap = $consolidatedFundSources
                ->values()
                ->mapWithKeys(fn (FundSource $fs, int $idx): array => [(int) $fs->id => $idx]);

            $selectedOu = null;
            $ouQueryParam = 'all';

            if ($isConsolidatedFundSources) {
                $selectedFundSource = null;
                $fundSourceQueryParam = 'all';
            } else {
                $requestedFundSourceId = $request->filled('fund_source_id') ? (int) $request->input('fund_source_id') : null;
                $selectedFundSource = $requestedFundSourceId
                    ? FundSource::find($requestedFundSourceId)
                    : ($consolidatedFundSources->first() ?? FundSource::find(FundSource::defaultId()));
                $fundSourceQueryParam = $selectedFundSource?->id;
            }

            $approvedPlans = ! empty($coveredOuIds)
                ? Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'fundSource'])
                    ->whereIn('operating_unit_id', $coveredOuIds)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->when(! $isConsolidatedFundSources && $selectedFundSource, fn ($q) => $q->where('fund_source_id', $selectedFundSource->id))
                    ->get()
                    ->sortBy(function (Bed2Plan $plan) use ($isConsolidatedFundSources, $fundSourceOrderMap, $ouOrderMap): array {
                        if ($isConsolidatedFundSources) {
                            return [
                                $fundSourceOrderMap->get((int) $plan->fund_source_id, 9999),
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

            $consolidatedReportsByKey = ! empty($coveredOuIds)
                ? MonthlyReport::with(['operatingUnit', 'fundSource', 'items.meansOfVerification', 'submittedBy', 'headApprovedBy', 'evaluatedBy'])
                    ->whereIn('operating_unit_id', $coveredOuIds)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->when(! $isConsolidatedFundSources && $selectedFundSource, fn ($q) => $q->where('fund_source_id', $selectedFundSource->id))
                    ->get()
                    ->keyBy(fn (MonthlyReport $report): string => "{$report->operating_unit_id}:{$report->fund_source_id}")
                : collect();

            $consolidatedReportsByFundSource = collect();
            $monthlyReport = null;
            $reportItemsByPlan = $consolidatedReportsByKey
                ->flatMap(fn (MonthlyReport $report): Collection => $report->items)
                ->keyBy('bed2_plan_id');

            $consolidatedScopePairs = $approvedPlans
                ->unique(fn (Bed2Plan $p): string => "{$p->operating_unit_id}:{$p->fund_source_id}")
                ->map(function (Bed2Plan $p) use ($consolidatedReportsByKey): array {
                    $key = "{$p->operating_unit_id}:{$p->fund_source_id}";

                    return [
                        'key' => $key,
                        'operating_unit' => $p->operatingUnit,
                        'fund_source' => $p->fundSource,
                        'report' => $consolidatedReportsByKey->get($key),
                    ];
                })
                ->values();

            $consolidatedScopeSummary = [
                'total_pairs' => $consolidatedScopePairs->count(),
                'evaluated_pairs' => $consolidatedScopePairs->filter(fn (array $pair): bool => $pair['report']?->status === 'evaluated')->count(),
                'operating_unit_count' => $consolidatedScopePairs->pluck('operating_unit.id')->filter()->unique()->count(),
                'fund_source_count' => $consolidatedScopePairs->pluck('fund_source.id')->filter()->unique()->count(),
                'codes' => $consolidatedScopePairs->pluck('fund_source.code')->filter()->unique()->values()->all(),
            ];

            $consolidatedStatusSummary = [
                'total' => $consolidatedScopeSummary['total_pairs'],
                'evaluated' => $consolidatedScopeSummary['evaluated_pairs'],
                'codes' => $consolidatedScopeSummary['codes'],
            ];
        } else {
            $ouId = $isPmoOrExec && $request->filled('operating_unit_id')
                ? (int) $request->input('operating_unit_id')
                : (int) $currentUser->operating_unit_id;

            $selectedOu = OperatingUnit::findOrFail($ouId);
            $ouQueryParam = $isPmoOrExec ? $selectedOu->id : null;

            if ($isConsolidatedFundSources) {
                $approvedFundSourceIds = Bed2Plan::where('operating_unit_id', $ouId)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->select('fund_source_id')
                    ->distinct()
                    ->pluck('fund_source_id')
                    ->filter()
                    ->values();

                $consolidatedFundSources = $approvedFundSourceIds->isNotEmpty()
                    ? FundSource::whereIn('id', $approvedFundSourceIds)
                        ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
                        ->orderBy('code')
                        ->get()
                    : collect();

                $fundSourceOrderMap = $consolidatedFundSources
                    ->values()
                    ->mapWithKeys(fn (FundSource $fs, int $idx): array => [(int) $fs->id => $idx]);

                $selectedFundSource = null;
                $fundSourceQueryParam = 'all';

                $approvedPlans = Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'fundSource'])
                    ->where('operating_unit_id', $ouId)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->get()
                    ->sortBy(function (Bed2Plan $plan) use ($fundSourceOrderMap): array {
                        return [
                            $fundSourceOrderMap->get((int) $plan->fund_source_id, 9999),
                            (int) $plan->pap_id,
                            (int) $plan->id,
                        ];
                    })
                    ->values();

                $consolidatedReportsByFundSource = MonthlyReport::with(['operatingUnit', 'fundSource', 'items.meansOfVerification', 'submittedBy', 'headApprovedBy', 'evaluatedBy'])
                    ->where('operating_unit_id', $ouId)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->get()
                    ->keyBy('fund_source_id');

                $consolidatedReportsByKey = $consolidatedReportsByFundSource
                    ->keyBy(fn (MonthlyReport $report): string => "{$report->operating_unit_id}:{$report->fund_source_id}");

                $monthlyReport = null;
                $reportItemsByPlan = $consolidatedReportsByFundSource
                    ->flatMap(fn (MonthlyReport $report): Collection => $report->items)
                    ->keyBy('bed2_plan_id');

                $consolidatedStatusSummary = [
                    'total' => $consolidatedFundSources->count(),
                    'evaluated' => $consolidatedFundSources->filter(fn (FundSource $fs): bool => $consolidatedReportsByFundSource->get($fs->id)?->status === 'evaluated')->count(),
                    'codes' => $consolidatedFundSources->pluck('code')->all(),
                ];
            } else {
                $fundSourceId = $request->filled('fund_source_id')
                    ? (int) $request->input('fund_source_id')
                    : FundSource::resolveId(
                        Bed2Plan::where('operating_unit_id', $ouId)
                            ->where('year', $year)
                            ->where('status', 'approved')
                            ->value('fund_source_id')
                    );
                $selectedFundSource = FundSource::find($fundSourceId);
                $fundSourceQueryParam = $selectedFundSource?->id;
                $consolidatedFundSources = collect();
                $consolidatedReportsByFundSource = collect();
                $consolidatedReportsByKey = collect();

                $approvedPlans = Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'fundSource'])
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

                $consolidatedStatusSummary = [
                    'total' => $selectedFundSource ? 1 : 0,
                    'evaluated' => $monthlyReport?->status === 'evaluated' ? 1 : 0,
                    'codes' => $selectedFundSource ? [$selectedFundSource->code] : [],
                ];
            }

            $consolidatedScopePairs = collect();
            $consolidatedScopeSummary = [
                'total_pairs' => $consolidatedStatusSummary['total'],
                'evaluated_pairs' => $consolidatedStatusSummary['evaluated'],
                'operating_unit_count' => $approvedPlans->isNotEmpty() ? 1 : 0,
                'fund_source_count' => $consolidatedStatusSummary['total'],
                'codes' => $consolidatedStatusSummary['codes'],
            ];
        }

        $otherMonthsActuals = $this->getOtherMonthsActuals($approvedPlans->pluck('id'), $year, $month);
        $monthName = self::MONTHS[$month] ?? "Month {$month}";

        return compact(
            'year',
            'month',
            'monthName',
            'selectedOu',
            'isAllOperatingUnits',
            'ouQueryParam',
            'selectedFundSource',
            'isConsolidatedFundSources',
            'fundSourceQueryParam',
            'consolidatedFundSources',
            'consolidatedReportsByFundSource',
            'consolidatedReportsByKey',
            'consolidatedScopePairs',
            'consolidatedScopeSummary',
            'consolidatedStatusSummary',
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
        return $this->getActiveUnlock($report) !== null;
    }

    private function getActiveUnlock(?MonthlyReport $report): ?UnlockRequest
    {
        if (! $report) {
            return null;
        }

        return UnlockRequest::with('reviewedBy')
            ->where('monthly_report_id', $report->id)
            ->where('status', 'approved')
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('expires_at')
            ->first();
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
        $report->loadMissing(['operatingUnit', 'fundSource', 'submittedBy']);
        $unit = $report->operatingUnit;
        if (! $unit) {
            return;
        }

        $unitCode = $unit->code ?? 'OU';
        $unitLabel = "{$unit->name} ({$unitCode})";
        $monthName = self::MONTHS[(int) $report->month] ?? "Month {$report->month}";
        $periodLabel = "{$monthName} {$report->year}";
        $fundSourceLabel = $report->fundSource
            ? "[{$report->fundSource->code}] {$report->fundSource->name}"
            : FundSource::DEFAULT_CODE;
        $reportUrl = route('monthly-reports.index', array_filter([
            'year' => $report->year,
            'month' => $report->month,
            'operating_unit_id' => $unit->id,
            'fund_source_id' => $report->fund_source_id,
        ]));

        $details = [
            'Operating Unit' => $unitLabel,
            'Funding Source' => $fundSourceLabel,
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

    /**
     * Enforce MOV view permission + Operating Unit isolation and resolve its readable storage path.
     */
    private function authorizeAndResolveMovFile(MeansOfVerification $mov, string $verb = 'access'): string
    {
        $mov->loadMissing('monthlyReportItem.monthlyReport');
        $report = $mov->monthlyReportItem?->monthlyReport;
        if (! $report) {
            abort(404);
        }

        /** @var User $currentUser */
        $currentUser = Auth::user();
        if (! $this->hasReportPermission($currentUser, 'reports.view', ['admin', 'evaluator', 'higher-up', 'ou-head', 'encoder'])) {
            abort(403, "Unauthorized to {$verb} MOV files.");
        }

        $canViewAll = $this->canAccessAllUnitsForReports($currentUser);
        if (! $canViewAll && (int) $currentUser->operating_unit_id !== (int) $report->operating_unit_id) {
            abort(403, "Unauthorized to {$verb} MOV files for another Operating Unit.");
        }

        $absolutePath = storage_path('app/'.$mov->file_path);
        if (! is_file($absolutePath)) {
            abort(404, 'MOV file not found on storage.');
        }

        return $absolutePath;
    }

    /**
     * Build the chronological Submission / Endorsement / Return / Certification timeline for a monthly report.
     *
     * @return array{entries: Collection<int, array<string, mixed>>, latest_return: ?array<string, mixed>}
     */
    private function buildReportTimeline(MonthlyReport $monthlyReport): array
    {
        $timelineActions = [
            'monthly_report.saved_draft',
            'monthly_report.submitted',
            'monthly_report.head_approved',
            'monthly_report.evaluated',
            'monthly_report.returned',
        ];

        $logs = AuditLog::with('user')
            ->where('auditable_type', MonthlyReport::class)
            ->where('auditable_id', $monthlyReport->id)
            ->whereIn('action', $timelineActions)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        if ($logs->isNotEmpty()) {
            $entries = $logs->map(function (AuditLog $log): array {
                /** @var array<string, mixed> $newValues */
                $newValues = is_array($log->new_values) ? $log->new_values : [];
                $actor = $log->user?->name ?? 'System';
                $timestampFormatted = $log->created_at?->format('M d, Y g:i A') ?? '';
                $timestampHuman = $log->created_at?->diffForHumans() ?? '';

                if ($log->action === 'monthly_report.returned') {
                    $rawRemarks = trim((string) ($newValues['remarks'] ?? ''));
                    $stage = isset($newValues['stage']) ? trim((string) $newValues['stage']) : '';
                    if ($stage === '' && preg_match('/^Returned by (PMO|Division Chief):/i', $rawRemarks, $matches) === 1) {
                        $stage = $matches[1];
                    }
                    $stage = $stage !== '' ? $stage : 'Reviewer';

                    $reason = isset($newValues['reason']) ? trim((string) $newValues['reason']) : '';
                    if ($reason === '' && $rawRemarks !== '') {
                        $reason = trim((string) preg_replace('/^Returned by (PMO|Division Chief):\s*/i', '', $rawRemarks));
                    }

                    return [
                        'action' => $log->action,
                        'label' => "Returned by {$stage}",
                        'tone' => 'rose',
                        'actor' => $actor,
                        'stage' => $stage,
                        'remarks' => $reason !== '' ? $reason : null,
                        'timestamp_formatted' => $timestampFormatted,
                        'timestamp_human' => $timestampHuman,
                    ];
                }

                if ($log->action === 'monthly_report.evaluated') {
                    return [
                        'action' => $log->action,
                        'label' => ! empty($newValues['batch']) ? 'Validated & Locked by PMO (Batch)' : 'Validated & Locked by PMO',
                        'tone' => 'emerald',
                        'actor' => $actor,
                        'stage' => 'PMO',
                        'remarks' => null,
                        'timestamp_formatted' => $timestampFormatted,
                        'timestamp_human' => $timestampHuman,
                    ];
                }

                if ($log->action === 'monthly_report.head_approved') {
                    return [
                        'action' => $log->action,
                        'label' => ! empty($newValues['batch']) ? 'Endorsed by Division Chief (Batch)' : 'Endorsed by Division Chief',
                        'tone' => 'indigo',
                        'actor' => $actor,
                        'stage' => 'Division Chief',
                        'remarks' => null,
                        'timestamp_formatted' => $timestampFormatted,
                        'timestamp_human' => $timestampHuman,
                    ];
                }

                if ($log->action === 'monthly_report.submitted') {
                    return [
                        'action' => $log->action,
                        'label' => ! empty($newValues['resubmitted']) ? 'Re-submitted to Division Chief' : 'Submitted to Division Chief',
                        'tone' => 'amber',
                        'actor' => $actor,
                        'stage' => 'Encoder',
                        'remarks' => null,
                        'timestamp_formatted' => $timestampFormatted,
                        'timestamp_human' => $timestampHuman,
                    ];
                }

                return [
                    'action' => $log->action,
                    'label' => 'Draft Saved',
                    'tone' => 'slate',
                    'actor' => $actor,
                    'stage' => 'Encoder',
                    'remarks' => null,
                    'timestamp_formatted' => $timestampFormatted,
                    'timestamp_human' => $timestampHuman,
                ];
            })->values();

            return [
                'entries' => $entries,
                'latest_return' => $entries->firstWhere('action', 'monthly_report.returned'),
            ];
        }

        // Legacy fallback when a report record predates audit logging.
        $fallback = collect();
        if ($monthlyReport->status === 'returned' && trim((string) $monthlyReport->remarks) !== '') {
            $rawRemarks = trim((string) $monthlyReport->remarks);
            $stage = 'Reviewer';
            if (preg_match('/^Returned by (PMO|Division Chief):/i', $rawRemarks, $matches) === 1) {
                $stage = $matches[1];
            }
            $reason = trim((string) preg_replace('/^Returned by (PMO|Division Chief):\s*/i', '', $rawRemarks));
            $fallback->push([
                'action' => 'monthly_report.returned',
                'label' => "Returned by {$stage}",
                'tone' => 'rose',
                'actor' => $stage,
                'stage' => $stage,
                'remarks' => $reason !== '' ? $reason : $rawRemarks,
                'timestamp_formatted' => $monthlyReport->updated_at?->format('M d, Y g:i A') ?? '',
                'timestamp_human' => $monthlyReport->updated_at?->diffForHumans() ?? '',
                '_sort' => $monthlyReport->updated_at?->getTimestamp() ?? 0,
            ]);
        }
        if ($monthlyReport->evaluated_at) {
            $fallback->push([
                'action' => 'monthly_report.evaluated',
                'label' => 'Validated & Locked by PMO',
                'tone' => 'emerald',
                'actor' => $monthlyReport->evaluatedBy?->name ?? 'PMO Evaluator',
                'stage' => 'PMO',
                'remarks' => null,
                'timestamp_formatted' => $monthlyReport->evaluated_at->format('M d, Y g:i A'),
                'timestamp_human' => $monthlyReport->evaluated_at->diffForHumans(),
                '_sort' => $monthlyReport->evaluated_at->getTimestamp(),
            ]);
        }
        if ($monthlyReport->head_approved_at) {
            $fallback->push([
                'action' => 'monthly_report.head_approved',
                'label' => 'Endorsed by Division Chief',
                'tone' => 'indigo',
                'actor' => $monthlyReport->headApprovedBy?->name ?? 'Division Chief',
                'stage' => 'Division Chief',
                'remarks' => null,
                'timestamp_formatted' => $monthlyReport->head_approved_at->format('M d, Y g:i A'),
                'timestamp_human' => $monthlyReport->head_approved_at->diffForHumans(),
                '_sort' => $monthlyReport->head_approved_at->getTimestamp(),
            ]);
        }
        if ($monthlyReport->submitted_at) {
            $fallback->push([
                'action' => 'monthly_report.submitted',
                'label' => 'Submitted to Division Chief',
                'tone' => 'amber',
                'actor' => $monthlyReport->submittedBy?->name ?? 'Encoder',
                'stage' => 'Encoder',
                'remarks' => null,
                'timestamp_formatted' => $monthlyReport->submitted_at->format('M d, Y g:i A'),
                'timestamp_human' => $monthlyReport->submitted_at->diffForHumans(),
                '_sort' => $monthlyReport->submitted_at->getTimestamp(),
            ]);
        }

        $entries = $fallback
            ->sortByDesc('_sort')
            ->map(function (array $entry): array {
                unset($entry['_sort']);

                return $entry;
            })
            ->values();

        return [
            'entries' => $entries,
            'latest_return' => $entries->firstWhere('action', 'monthly_report.returned'),
        ];
    }
}
