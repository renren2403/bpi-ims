<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Bed2DraftComment;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function admin(Request $request): View
    {
        $activeCycle = $this->getActiveCycle();
        $currentYear = $activeCycle?->year ?? (int) date('Y');
        $now = Carbon::now();
        $operatingUnits = OperatingUnit::coveredForReporting()
            ->where('is_active', true)
            ->withCount([
                'bed2Plans as total_plans_count' => fn ($q) => $q->where('year', $currentYear),
                'bed2Plans as approved_plans_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'approved'),
                'bed2Plans as pending_pmo_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'head_approved'),
                'bed2Plans as pending_head_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'submitted_to_head'),
                'bed2Plans as draft_plans_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'draft'),
            ])
            ->withSum([
                'bed2Plans as total_annual_target' => fn ($q) => $q->where('year', $currentYear),
            ], 'annual_target')
            ->orderBy('code')
            ->get();
        $totalOUs = $operatingUnits->count();
        $ousWithApprovedBed2 = $operatingUnits->where('approved_plans_count', '>', 0)->count();
        $ousWithSubmissions = $operatingUnits->where('total_plans_count', '>', 0)->count();
        $yearBedQuery = Bed2Plan::where('year', $currentYear);
        $totalPlans = Bed2Plan::countWholeSubmissions($yearBedQuery);
        $approvedPlans = Bed2Plan::countWholeSubmissions($yearBedQuery, 'approved');
        $pendingPmoPlans = Bed2Plan::countWholeSubmissions($yearBedQuery, 'head_approved');
        $pendingHeadPlans = Bed2Plan::countWholeSubmissions($yearBedQuery, 'submitted_to_head');
        $draftPlans = Bed2Plan::countWholeSubmissions($yearBedQuery, 'draft');
        $returnedPlans = Bed2Plan::countWholeSubmissions($yearBedQuery, 'returned');
        $complianceRate = $totalOUs > 0 ? round(($ousWithApprovedBed2 / $totalOUs) * 100, 1) : 0;
        $submissionRate = $totalOUs > 0 ? round(($ousWithSubmissions / $totalOUs) * 100, 1) : 0;
        $pendingUnlockRequests = UnlockRequest::with(['operatingUnit', 'requestedBy'])
            ->where('status', 'pending')
            ->latest()
            ->take(5)
            ->get();
        $recentAuditLogs = AuditLog::with('user')
            ->latest()
            ->take(6)
            ->get();
        $recentBed2Plans = Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator'])
            ->where('year', $currentYear)
            ->latest()
            ->take(6)
            ->get();
        $pendingMonthlyReportsCount = MonthlyReport::where('year', $currentYear)
            ->whereIn('status', ['head_approved', 'submitted'])
            ->count();
        $evaluatedMonthlyReportsCount = MonthlyReport::where('year', $currentYear)
            ->where('status', 'evaluated')
            ->count();
        $bureauAnalytics = $this->buildBureauMonthlyAnalytics($currentYear, $operatingUnits);

        return view('dashboard.admin', compact(
            'activeCycle',
            'currentYear',
            'now',
            'operatingUnits',
            'totalOUs',
            'ousWithApprovedBed2',
            'ousWithSubmissions',
            'complianceRate',
            'submissionRate',
            'totalPlans',
            'approvedPlans',
            'pendingPmoPlans',
            'pendingHeadPlans',
            'draftPlans',
            'returnedPlans',
            'pendingUnlockRequests',
            'recentAuditLogs',
            'recentBed2Plans',
            'pendingMonthlyReportsCount',
            'evaluatedMonthlyReportsCount',
            'bureauAnalytics'
        ));
    }

    /**
     * PMO Evaluator Performance Review Desk.
     */
    public function evaluator(Request $request): View
    {
        $activeCycle = $this->getActiveCycle();
        $currentYear = $activeCycle?->year ?? (int) date('Y');
        $now = Carbon::now();
        // BED-2 Plans awaiting PMO sign-off (endorsed by division heads)
        $pendingPmoPlans = Bed2Plan::with(['operatingUnit', 'fundSource', 'pap', 'performanceIndicator', 'headApprovedBy', 'submittedBy', 'comments'])
            ->where('year', $currentYear)
            ->where('status', 'head_approved')
            ->latest()
            ->get();
        $pendingPmoSubmissions = $pendingPmoPlans
            ->groupBy(fn (Bed2Plan $plan): string => "{$plan->operating_unit_id}:{$plan->year}:".($plan->fund_source_id ?? FundSource::defaultId()))
            ->map(function ($group): array {
                $first = $group->first();
                $latest = $group->sortByDesc('updated_at')->first();
                $unbalancedCount = $group->filter(fn (Bed2Plan $plan): bool => ! $plan->isBalanced())->count();
                $cellCommentsCount = $group->sum(fn (Bed2Plan $plan): int => $plan->comments->count());
                $hasOverallComment = Bed2DraftComment::where('operating_unit_id', $first->operating_unit_id)
                    ->where('year', $first->year)
                    ->where('fund_source_id', $first->fund_source_id ?? FundSource::defaultId())
                    ->pluck('comment')
                    ->contains(fn (?string $comment): bool => trim((string) $comment) !== '');
                $hasReturnRemarks = $group->contains(function (Bed2Plan $plan): bool {
                    $remarks = trim((string) $plan->remarks);

                    return str_starts_with($remarks, 'Returned by Division Chief:') || str_starts_with($remarks, 'Returned by PMO:');
                });

                return [
                    'operating_unit' => $first->operatingUnit,
                    'fund_source' => $first->fundSource,
                    'fund_source_id' => $first->fund_source_id ?? FundSource::defaultId(),
                    'year' => (int) $first->year,
                    'indicator_count' => $group->count(),
                    'pap_count' => $group->pluck('pap_id')->filter()->unique()->count(),
                    'pap_codes' => $group->pluck('pap.code')->filter()->unique()->values()->all(),
                    'total_annual_target' => (float) $group->sum('annual_target'),
                    'endorsed_by' => $latest?->headApprovedBy?->name ?? 'Division Chief',
                    'endorsed_at' => $latest?->updated_at,
                    'unbalanced_count' => $unbalancedCount,
                    'is_balanced' => $unbalancedCount === 0,
                    'comment_count' => $cellCommentsCount,
                    'has_comments' => $cellCommentsCount > 0 || $hasOverallComment || $hasReturnRemarks,
                ];
            })
            ->sortByDesc(fn (array $submission): int => $submission['endorsed_at']?->timestamp ?? 0)
            ->values();
        $yearEvalQuery = Bed2Plan::where('year', $currentYear);
        $pendingPmoBedCount = Bed2Plan::countWholeSubmissions($yearEvalQuery, 'head_approved');
        $approvedPlansCount = Bed2Plan::countWholeSubmissions($yearEvalQuery, 'approved');
        $returnedPlansCount = Bed2Plan::countWholeSubmissions($yearEvalQuery, 'returned');
        $pendingHeadCount = Bed2Plan::countWholeSubmissions($yearEvalQuery, 'submitted_to_head');
        $totalPlansCount = Bed2Plan::countWholeSubmissions($yearEvalQuery);
        $operatingUnits = OperatingUnit::coveredForReporting()
            ->where('is_active', true)
            ->withCount([
                'bed2Plans as total_plans_count' => fn ($q) => $q->where('year', $currentYear),
                'bed2Plans as approved_plans_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'approved'),
                'bed2Plans as pending_pmo_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'head_approved'),
                'bed2Plans as pending_head_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'submitted_to_head'),
                'bed2Plans as returned_plans_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'returned'),
                'bed2Plans as draft_plans_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'draft'),
            ])
            ->withSum([
                'bed2Plans as total_annual_target' => fn ($q) => $q->where('year', $currentYear),
            ], 'annual_target')
            ->orderBy('code')
            ->get();
        $totalOUs = $operatingUnits->count();
        $clearedOUsCount = $operatingUnits->where('approved_plans_count', '>', 0)->count();
        $pendingUnlockCount = UnlockRequest::where('status', 'pending')->count();
        $pendingMonthlyReports = MonthlyReport::with(['operatingUnit', 'submittedBy', 'headApprovedBy'])
            ->where('year', $currentYear)
            ->whereIn('status', ['head_approved', 'submitted'])
            ->latest()
            ->get();
        $evaluatedMonthlyCount = MonthlyReport::where('year', $currentYear)
            ->where('status', 'evaluated')
            ->count();
        $bureauAnalytics = $this->buildBureauMonthlyAnalytics($currentYear, $operatingUnits);

        return view('dashboard.evaluator', compact(
            'activeCycle',
            'currentYear',
            'now',
            'pendingPmoPlans',
            'pendingPmoSubmissions',
            'pendingPmoBedCount',
            'approvedPlansCount',
            'returnedPlansCount',
            'pendingHeadCount',
            'totalPlansCount',
            'operatingUnits',
            'totalOUs',
            'clearedOUsCount',
            'pendingUnlockCount',
            'pendingMonthlyReports',
            'evaluatedMonthlyCount',
            'bureauAnalytics'
        ));
    }

    /**
     * Division Chief / OU Head Command Desk.
     */
    public function head(Request $request): View
    {
        $user = Auth::user();
        $operatingUnit = $user->operatingUnit;
        $activeCycle = $this->getActiveCycle();
        $currentYear = $activeCycle?->year ?? (int) date('Y');
        $now = Carbon::now();
        $myPlans = collect();
        $staffMembers = collect();
        if ($operatingUnit) {
            $myPlans = Bed2Plan::with(['pap', 'performanceIndicator', 'fundSource', 'submittedBy'])
                ->where('operating_unit_id', $operatingUnit->id)
                ->where('year', $currentYear)
                ->orderBy('created_at', 'desc')
                ->get();
            $staffMembers = User::where('operating_unit_id', $operatingUnit->id)
                ->where('id', '!=', $user->id)
                ->where('is_active', true)
                ->get();
        }
        $totalIndicators = $myPlans->count();
        $pendingHeadPlans = $myPlans->where('status', 'submitted_to_head');
        $headUnitQuery = $operatingUnit
            ? Bed2Plan::where('operating_unit_id', $operatingUnit->id)->where('year', $currentYear)
            : null;
        $pendingHeadCount = $headUnitQuery ? Bed2Plan::countWholeSubmissions($headUnitQuery, 'submitted_to_head') : 0;
        $endorsedCount = $headUnitQuery ? Bed2Plan::countWholeSubmissions($headUnitQuery, 'head_approved') : 0;
        $approvedCount = $headUnitQuery ? Bed2Plan::countWholeSubmissions($headUnitQuery, 'approved') : 0;
        $draftCount = $headUnitQuery ? Bed2Plan::countWholeSubmissions($headUnitQuery, 'draft') : 0;
        $returnedCount = $headUnitQuery ? Bed2Plan::countWholeSubmissions($headUnitQuery, 'returned') : 0;
        $totalAnnualTarget = (float) $myPlans->sum('annual_target');
        $activeReportingPeriod = $activeCycle;
        $pendingMonthlyHeadReport = $operatingUnit
            ? MonthlyReport::where('operating_unit_id', $operatingUnit->id)
                ->where('year', $currentYear)
                ->where('status', 'submitted')
                ->orderByDesc('month')
                ->first()
            : null;

        return view('dashboard.head', compact(
            'user',
            'operatingUnit',
            'activeCycle',
            'activeReportingPeriod',
            'currentYear',
            'now',
            'myPlans',
            'pendingHeadPlans',
            'pendingHeadCount',
            'endorsedCount',
            'approvedCount',
            'draftCount',
            'returnedCount',
            'totalIndicators',
            'totalAnnualTarget',
            'staffMembers',
            'pendingMonthlyHeadReport'
        ));
    }

    /**
     * OU Encoder Accomplishment & Target Desk.
     */
    public function encoder(Request $request): View
    {
        $user = Auth::user();
        $operatingUnit = $user->operatingUnit;
        $activeCycle = $this->getActiveCycle();
        $currentYear = $activeCycle?->year ?? (int) date('Y');
        $now = Carbon::now();
        $myPlans = collect();
        if ($operatingUnit) {
            $myPlans = Bed2Plan::with(['pap', 'performanceIndicator', 'fundSource', 'headApprovedBy', 'pmoApprovedBy'])
                ->where('operating_unit_id', $operatingUnit->id)
                ->where('year', $currentYear)
                ->latest()
                ->get();
        }
        $totalIndicators = $myPlans->count();
        $draftPlans = $myPlans->where('status', 'draft');
        $draftCount = $draftPlans->count();
        $submittedToHeadCount = $myPlans->where('status', 'submitted_to_head')->count();
        $endorsedToPmoCount = $myPlans->where('status', 'head_approved')->count();
        $approvedCount = $myPlans->where('status', 'approved')->count();
        $returnedPlans = $myPlans->where('status', 'returned');
        $returnedCount = $returnedPlans->count();
        $totalAnnualTarget = (float) $myPlans->sum('annual_target');

        $encoderUnitQuery = $operatingUnit
            ? Bed2Plan::where('operating_unit_id', $operatingUnit->id)->where('year', $currentYear)
            : null;
        $pendingBedCount = $encoderUnitQuery ? Bed2Plan::countWholeSubmissions($encoderUnitQuery, ['draft', 'returned']) : 0;
        $underReviewBedCount = $encoderUnitQuery ? Bed2Plan::countWholeSubmissions($encoderUnitQuery, ['submitted_to_head', 'head_approved']) : 0;
        $approvedBedCount = $encoderUnitQuery ? Bed2Plan::countWholeSubmissions($encoderUnitQuery, 'approved') : 0;

        $encoderFundSubmissions = $myPlans
            ->groupBy(fn (Bed2Plan $plan): int => (int) ($plan->fund_source_id ?? FundSource::defaultId()))
            ->map(function (Collection $group): array {
                $first = $group->first();
                $rep = $group->firstWhere('status', 'returned')
                    ?? $group->firstWhere('status', 'draft')
                    ?? $group->firstWhere('status', 'submitted_to_head')
                    ?? $group->firstWhere('status', 'head_approved')
                    ?? $first;

                return [
                    'fund_source_id' => (int) ($first?->fund_source_id ?? FundSource::defaultId()),
                    'fund_source' => $first?->fundSource,
                    'indicator_count' => $group->count(),
                    'total_annual_target' => (float) $group->sum('annual_target'),
                    'submittable_count' => $group->whereIn('status', ['draft', 'returned'])->count(),
                    'representative' => $rep,
                ];
            })
            ->values();

        $overallComment = $operatingUnit
            ? Bed2DraftComment::with(['user', 'fundSource'])
                ->where('operating_unit_id', $operatingUnit->id)
                ->where('year', $currentYear)
                ->orderByDesc('updated_at')
                ->first()
            : null;
        $currentMonthNumber = $activeCycle?->month ?? (int) date('n');
        $currentMonthlyReport = $operatingUnit
            ? MonthlyReport::where('operating_unit_id', $operatingUnit->id)
                ->where('year', $currentYear)
                ->where('month', $currentMonthNumber)
                ->first()
            : null;

        return view('dashboard.encoder', compact(
            'user',
            'operatingUnit',
            'activeCycle',
            'currentYear',
            'now',
            'myPlans',
            'draftPlans',
            'draftCount',
            'submittedToHeadCount',
            'endorsedToPmoCount',
            'approvedCount',
            'returnedPlans',
            'returnedCount',
            'totalIndicators',
            'totalAnnualTarget',
            'pendingBedCount',
            'underReviewBedCount',
            'approvedBedCount',
            'encoderFundSubmissions',
            'overallComment',
            'currentMonthNumber',
            'currentMonthlyReport'
        ));
    }

    public function executive(Request $request): View
    {
        $activeCycle = $this->getActiveCycle();
        $currentYear = $activeCycle?->year ?? (int) date('Y');
        $now = Carbon::now();
        $operatingUnits = OperatingUnit::coveredForReporting()
            ->where('is_active', true)
            ->withCount([
                'bed2Plans as total_plans_count' => fn ($q) => $q->where('year', $currentYear),
                'bed2Plans as approved_plans_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'approved'),
                'bed2Plans as pending_pmo_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'head_approved'),
                'bed2Plans as pending_head_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'submitted_to_head'),
                'bed2Plans as draft_plans_count' => fn ($q) => $q->where('year', $currentYear)->where('status', 'draft'),
            ])
            ->withSum([
                'bed2Plans as total_annual_target' => fn ($q) => $q->where('year', $currentYear),
                'bed2Plans as approved_annual_target' => fn ($q) => $q->where('year', $currentYear)->where('status', 'approved'),
            ], 'annual_target')
            ->orderBy('code')
            ->get();
        $totalOUs = $operatingUnits->count();
        $ousWithApprovedBed2 = $operatingUnits->where('approved_plans_count', '>', 0)->count();
        $complianceRate = $totalOUs > 0 ? round(($ousWithApprovedBed2 / $totalOUs) * 100, 1) : 0;
        $totalBureauTarget = (float) Bed2Plan::where('year', $currentYear)->sum('annual_target');
        $approvedBureauTarget = (float) Bed2Plan::where('year', $currentYear)->where('status', 'approved')->sum('annual_target');
        $totalIndicatorsTracked = PerformanceIndicator::where('is_active', true)->count();
        $pendingApprovalCount = Bed2Plan::countWholeSubmissions(
            Bed2Plan::where('year', $currentYear),
            ['submitted_to_head', 'head_approved']
        );
        $bureauAnalytics = $this->buildBureauMonthlyAnalytics($currentYear, $operatingUnits);

        return view('dashboard.executive', compact(
            'activeCycle',
            'currentYear',
            'now',
            'operatingUnits',
            'totalOUs',
            'ousWithApprovedBed2',
            'complianceRate',
            'totalBureauTarget',
            'approvedBureauTarget',
            'totalIndicatorsTracked',
            'pendingApprovalCount',
            'bureauAnalytics'
        ));
    }

    private function getActiveCycle(): ?ReportingPeriod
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
     * Build bureau-wide monthly accomplishment rollup, slippage/RCA metrics, and OU x Jan-Dec compliance matrix.
     *
     * @param  Collection<int, OperatingUnit>  $operatingUnits
     * @return array<string, mixed>
     */
    private function buildBureauMonthlyAnalytics(int $year, Collection $operatingUnits): array
    {
        $monthNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
        ];

        $periodsByMonth = ReportingPeriod::where('year', $year)
            ->get()
            ->keyBy('month');

        $reports = MonthlyReport::with([
            'operatingUnit',
            'fundSource',
            'items.performanceIndicator',
            'items.bed2Plan',
        ])
            ->where('year', $year)
            ->get();

        $approvedPlanMonthlyTargets = [];
        $approvedPlans = Bed2Plan::where('year', $year)
            ->where('status', 'approved')
            ->get(['id', 'operating_unit_id', 'm1_target', 'm2_target', 'm3_target', 'm4_target', 'm5_target', 'm6_target', 'm7_target', 'm8_target', 'm9_target', 'm10_target', 'm11_target', 'm12_target']);

        $approvedOuIds = $approvedPlans->pluck('operating_unit_id')->unique()->all();

        for ($m = 1; $m <= 12; $m++) {
            $approvedPlanMonthlyTargets[$m] = (float) $approvedPlans->sum("m{$m}_target");
        }

        $allItems = $reports->flatMap(fn (MonthlyReport $report): Collection => $report->items);
        $reportedTargetSum = (float) $allItems->sum('target');
        $reportedActualSum = (float) $allItems->sum('actual');
        $accomplishmentPct = $reportedTargetSum > 0.0
            ? round(($reportedActualSum / $reportedTargetSum) * 100, 1)
            : 0.0;

        $onTrackCount = $allItems->where('status', 'on_track')->count();
        $cautionCount = $allItems->where('status', 'caution')->count();
        $criticalSlippageCount = $allItems->where('status', 'critical_slippage')->count();
        $slippageItems = $allItems->whereIn('status', ['caution', 'critical_slippage']);
        $rcaRequiredCount = $slippageItems->count();
        $rcaCompletedCount = $slippageItems->filter(function (MonthlyReportItem $item): bool {
            return trim((string) $item->root_cause) !== ''
                && trim((string) $item->immediate_correction) !== ''
                && trim((string) $item->preventative_action) !== '';
        })->count();

        $slippageHighlights = $slippageItems
            ->sortByDesc(fn (MonthlyReportItem $item): float => (float) $item->slippage_rate)
            ->take(5)
            ->map(function (MonthlyReportItem $item) use ($reports, $monthNames): array {
                $parentReport = $reports->firstWhere('id', $item->monthly_report_id);

                return [
                    'ou_code' => $parentReport?->operatingUnit?->code ?? 'OU',
                    'ou_id' => $parentReport?->operating_unit_id,
                    'fund_code' => $parentReport?->fundSource?->code ?? FundSource::DEFAULT_CODE,
                    'fund_source_id' => $parentReport?->fund_source_id,
                    'month' => (int) ($parentReport?->month ?? 1),
                    'month_short' => $monthNames[(int) ($parentReport?->month ?? 1)] ?? 'M',
                    'indicator_name' => $item->performanceIndicator?->name ?? 'Performance Indicator',
                    'target' => (float) $item->target,
                    'actual' => (float) $item->actual,
                    'slippage_rate' => (float) $item->slippage_rate,
                    'status' => $item->status,
                    'root_cause' => trim((string) $item->root_cause),
                    'has_full_rca' => trim((string) $item->root_cause) !== ''
                        && trim((string) $item->immediate_correction) !== ''
                        && trim((string) $item->preventative_action) !== '',
                ];
            })
            ->values();

        $reportsByMonth = $reports->groupBy('month');
        $monthlyTrend = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthReports = $reportsByMonth->get($m, collect());
            $monthItems = $monthReports->flatMap(fn (MonthlyReport $r): Collection => $r->items);
            $monthTarget = (float) $monthItems->sum('target');
            if ($monthTarget <= 0.0 && ($approvedPlanMonthlyTargets[$m] ?? 0.0) > 0.0) {
                $monthTarget = $approvedPlanMonthlyTargets[$m];
            }
            $monthActual = (float) $monthItems->sum('actual');
            $monthPct = $monthTarget > 0.0 ? round(($monthActual / $monthTarget) * 100, 1) : null;
            $period = $periodsByMonth->get($m);

            $monthlyTrend[] = [
                'month' => $m,
                'short' => $monthNames[$m],
                'period_status' => $period ? ($period->isCurrentlyOpen() ? 'open' : $period->status) : 'none',
                'target_sum' => $monthTarget,
                'actual_sum' => $monthActual,
                'accomplishment_pct' => $monthPct,
                'evaluated_count' => $monthReports->where('status', 'evaluated')->count(),
                'in_review_count' => $monthReports->whereIn('status', ['submitted', 'head_approved'])->count(),
                'returned_count' => $monthReports->where('status', 'returned')->count(),
                'draft_count' => $monthReports->where('status', 'draft')->count(),
                'slippage_count' => $monthItems->whereIn('status', ['caution', 'critical_slippage'])->count(),
            ];
        }

        // 14-OU x 12-Month Compliance Grid
        $reportsByOuMonth = $reports->groupBy(fn (MonthlyReport $r): string => "{$r->operating_unit_id}:{$r->month}");
        $complianceRows = [];
        $monthEvaluatedOuTotals = array_fill(1, 12, 0);
        $expectedOuCount = count($approvedOuIds) > 0 ? count($approvedOuIds) : $operatingUnits->count();

        foreach ($operatingUnits as $ou) {
            $hasApprovedBed2 = in_array($ou->id, $approvedOuIds, true);
            $cells = [];
            $evaluatedMonths = 0;

            for ($m = 1; $m <= 12; $m++) {
                $cellReports = $reportsByOuMonth->get("{$ou->id}:{$m}", collect());
                $period = $periodsByMonth->get($m);
                $isOpenMonth = $period !== null && $period->isCurrentlyOpen();
                $reportCount = $cellReports->count();
                $firstReport = $cellReports->first();

                if ($cellReports->isEmpty()) {
                    $cellState = $hasApprovedBed2
                        ? ($isOpenMonth ? 'due' : 'missing')
                        : 'no_bed2';
                    $label = $cellState === 'due' ? 'Open' : '—';
                } elseif ($cellReports->contains('status', 'returned')) {
                    $cellState = 'returned';
                    $label = 'Ret';
                } elseif ($cellReports->every(fn (MonthlyReport $r): bool => $r->status === 'evaluated')) {
                    $cellState = 'evaluated';
                    $label = $reportCount > 1 ? "✓{$reportCount}" : '✓';
                    $evaluatedMonths++;
                    $monthEvaluatedOuTotals[$m]++;
                } elseif ($cellReports->contains('status', 'head_approved')) {
                    $cellState = 'head_approved';
                    $label = 'PMO';
                } elseif ($cellReports->contains('status', 'submitted')) {
                    $cellState = 'submitted';
                    $label = 'Head';
                } else {
                    $cellState = 'draft';
                    $label = 'Drft';
                }

                $cells[$m] = [
                    'state' => $cellState,
                    'label' => $label,
                    'count' => $reportCount,
                    'url' => route('monthly-reports.index', array_filter([
                        'year' => $year,
                        'month' => $m,
                        'operating_unit_id' => $ou->id,
                        'fund_source_id' => $firstReport?->fund_source_id,
                    ])),
                ];
            }

            $complianceRows[] = [
                'unit' => $ou,
                'has_approved_bed2' => $hasApprovedBed2,
                'evaluated_months' => $evaluatedMonths,
                'cells' => $cells,
            ];
        }

        return [
            'year' => $year,
            'month_names' => $monthNames,
            'periods_by_month' => $periodsByMonth,
            'reports_total' => $reports->count(),
            'reports_evaluated' => $reports->where('status', 'evaluated')->count(),
            'reports_in_review' => $reports->whereIn('status', ['submitted', 'head_approved'])->count(),
            'reports_returned' => $reports->where('status', 'returned')->count(),
            'reported_target_sum' => $reportedTargetSum,
            'reported_actual_sum' => $reportedActualSum,
            'accomplishment_pct' => $accomplishmentPct,
            'on_track_count' => $onTrackCount,
            'caution_count' => $cautionCount,
            'critical_slippage_count' => $criticalSlippageCount,
            'rca_required_count' => $rcaRequiredCount,
            'rca_completed_count' => $rcaCompletedCount,
            'slippage_highlights' => $slippageHighlights,
            'monthly_trend' => $monthlyTrend,
            'compliance_rows' => $complianceRows,
            'month_evaluated_totals' => $monthEvaluatedOuTotals,
            'expected_ou_count' => $expectedOuCount,
        ];
    }
}
