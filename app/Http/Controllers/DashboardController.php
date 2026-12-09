<?php
#DashboardController.php
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Bed2DraftComment;
use App\Models\Bed2Plan;
use App\Models\Bed2PlanAmendment;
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
        $currentYear = $this->resolveSelectedYear($request, $activeCycle);
        $availableYears = $this->resolveAvailableYears($currentYear);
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
        $fundSources = $this->getActiveFundSources();
        $analyticsFilters = $this->resolveAnalyticsFilters($request, $operatingUnits, $fundSources, $currentYear, $activeCycle);
        $bureauAnalytics = $this->buildBureauMonthlyAnalytics($currentYear, $operatingUnits, $analyticsFilters);

        return view('dashboard.admin', compact(
            'activeCycle',
            'currentYear',
            'availableYears',
            'now',
            'operatingUnits',
            'fundSources',
            'analyticsFilters',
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
        $currentYear = $this->resolveSelectedYear($request, $activeCycle);
        $availableYears = $this->resolveAvailableYears($currentYear);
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
        $pendingMonthlyReports = MonthlyReport::with(['operatingUnit', 'fundSource', 'submittedBy', 'headApprovedBy'])
            ->where('year', $currentYear)
            ->whereIn('status', ['head_approved', 'submitted'])
            ->latest()
            ->get();
        $evaluatedMonthlyCount = MonthlyReport::where('year', $currentYear)
            ->where('status', 'evaluated')
            ->count();
        $fundSources = $this->getActiveFundSources();
        $analyticsFilters = $this->resolveAnalyticsFilters($request, $operatingUnits, $fundSources, $currentYear, $activeCycle);
        $bureauAnalytics = $this->buildBureauMonthlyAnalytics($currentYear, $operatingUnits, $analyticsFilters);

        return view('dashboard.evaluator', compact(
            'activeCycle',
            'currentYear',
            'availableYears',
            'now',
            'pendingPmoPlans',
            'pendingPmoSubmissions',
            'pendingPmoBedCount',
            'approvedPlansCount',
            'returnedPlansCount',
            'pendingHeadCount',
            'totalPlansCount',
            'operatingUnits',
            'fundSources',
            'analyticsFilters',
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
        $currentYear = $this->resolveSelectedYear($request, $activeCycle);
        $availableYears = $this->resolveAvailableYears($currentYear);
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
        $draftOrReturnedCount = $headUnitQuery ? Bed2Plan::countWholeSubmissions($headUnitQuery, ['draft', 'returned']) : 0;
        $totalAnnualTarget = (float) $myPlans->sum('annual_target');
        $activeReportingPeriod = $activeCycle;
        $pendingMonthlyHeadReports = $operatingUnit
            ? MonthlyReport::with(['fundSource', 'submittedBy'])
                ->where('operating_unit_id', $operatingUnit->id)
                ->where('year', $currentYear)
                ->where('status', 'submitted')
                ->orderByDesc('month')
                ->orderBy('fund_source_id')
                ->get()
            : collect();
        $pendingMonthlyHeadReport = $pendingMonthlyHeadReports->first();
        $divisionAnalytics = $this->buildDivisionAnalytics($operatingUnit, $currentYear);

        return view('dashboard.head', compact(
            'user',
            'operatingUnit',
            'activeCycle',
            'activeReportingPeriod',
            'currentYear',
            'availableYears',
            'now',  
            'myPlans',
            'pendingHeadPlans',
            'pendingHeadCount',
            'endorsedCount',
            'approvedCount',
            'draftCount',
            'returnedCount',
            'draftOrReturnedCount',
            'totalIndicators',
            'totalAnnualTarget',
            'staffMembers',
            'pendingMonthlyHeadReports',
            'pendingMonthlyHeadReport',
            'divisionAnalytics'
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
        $currentYear = $this->resolveSelectedYear($request, $activeCycle);
        $availableYears = $this->resolveAvailableYears($currentYear);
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
        $submittedToHeadBedCount = $encoderUnitQuery ? Bed2Plan::countWholeSubmissions($encoderUnitQuery, 'submitted_to_head') : 0;
        $endorsedToPmoBedCount = $encoderUnitQuery ? Bed2Plan::countWholeSubmissions($encoderUnitQuery, 'head_approved') : 0;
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
        $currentMonthlyReports = $operatingUnit
            ? MonthlyReport::with('fundSource')
                ->where('operating_unit_id', $operatingUnit->id)
                ->where('year', $currentYear)
                ->where('month', $currentMonthNumber)
                ->orderBy('fund_source_id')
                ->get()
            : collect();
        $currentMonthlyReport = $currentMonthlyReports->first();

        $approvedFundSourceIds = $myPlans
            ->where('status', 'approved')
            ->pluck('fund_source_id')
            ->map(fn (mixed $id): int => (int) ($id ?: FundSource::defaultId()))
            ->unique()
            ->values();

        $approvedFundSourcesForMonthly = $approvedFundSourceIds->isNotEmpty()
            ? FundSource::whereIn('id', $approvedFundSourceIds)
                ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
                ->orderBy('code')
                ->get()
                ->map(function (FundSource $fs) use ($currentMonthlyReports): array {
                    $report = $currentMonthlyReports->firstWhere('fund_source_id', $fs->id);

                    return [
                        'fund_source' => $fs,
                        'report' => $report,
                        'status' => $report?->status ?? 'draft',
                    ];
                })
                ->values()
            : collect();
        $divisionAnalytics = $this->buildDivisionAnalytics($operatingUnit, $currentYear);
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
            'submittedToHeadBedCount',
            'endorsedToPmoBedCount',
            'approvedBedCount',
            'encoderFundSubmissions',
            'overallComment',
            'currentMonthNumber',
            'currentMonthlyReports',
            'currentMonthlyReport',
            'availableYears',
            'approvedFundSourcesForMonthly',
            'divisionAnalytics'
        ));
    }

    public function executive(Request $request): View
    {
        return view('dashboard.executive', $this->buildExecutiveOverviewContext($request));
    }

    /**
     * Render a print-optimized 1-2 page A4 ManCom Executive Briefing packet honoring active filters.
     */
    public function printExecutiveBriefing(Request $request): View
    {
        $ctx = $this->buildExecutiveOverviewContext($request);
        $currentYear = $ctx['currentYear'];
        $af = $ctx['analyticsFilters'];

        $selectedOuId = $af['operating_unit_id'] !== 'all' ? (int) $af['operating_unit_id'] : null;
        $selectedFundSourceId = $af['fund_source_id'] !== 'all' ? (int) $af['fund_source_id'] : null;

        $amendmentsQuery = Bed2PlanAmendment::where('year', $currentYear)
            ->when($selectedOuId, fn ($q) => $q->where('operating_unit_id', $selectedOuId))
            ->when($selectedFundSourceId, fn ($q) => $q->where('fund_source_id', $selectedFundSourceId));

        $approvedAmendmentsCount = (clone $amendmentsQuery)->where('status', Bed2PlanAmendment::STATUS_APPROVED)->count();
        $pendingAmendmentsCount = (clone $amendmentsQuery)
            ->whereIn('status', [Bed2PlanAmendment::STATUS_PENDING_HEAD, Bed2PlanAmendment::STATUS_HEAD_ENDORSED])
            ->count();

        $pendingUnlockCount = UnlockRequest::where('status', 'pending')
            ->when($selectedOuId, fn ($q) => $q->where('operating_unit_id', $selectedOuId))
            ->count();

        /** @var User $currentUser */
        $currentUser = Auth::user();
        $backRouteName = match (true) {
            $currentUser->hasRole('higher-up') => 'executive.dashboard',
            $currentUser->hasRole('evaluator') => 'evaluator.dashboard',
            default => 'admin.dashboard',
        };

        return view('dashboard.executive-briefing-print', array_merge($ctx, [
            'approvedAmendmentsCount' => $approvedAmendmentsCount,
            'pendingAmendmentsCount' => $pendingAmendmentsCount,
            'pendingUnlockCount' => $pendingUnlockCount,
            'backRouteName' => $backRouteName,
            'preparedByUser' => $currentUser,
        ]));
    }

    /**
     * Shared context builder for both /executive/dashboard and /executive/briefing/print.
     *
     * @return array<string, mixed>
     */
    private function buildExecutiveOverviewContext(Request $request): array
    {
        $activeCycle = $this->getActiveCycle();
        $currentYear = $this->resolveSelectedYear($request, $activeCycle);
        $availableYears = $this->resolveAvailableYears($currentYear);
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
        $fundSources = $this->getActiveFundSources();
        $analyticsFilters = $this->resolveAnalyticsFilters($request, $operatingUnits, $fundSources, $currentYear, $activeCycle);
        $bureauAnalytics = $this->buildBureauMonthlyAnalytics($currentYear, $operatingUnits, $analyticsFilters);

        return compact(
            'activeCycle',
            'currentYear',
            'availableYears',
            'now',
            'operatingUnits',
            'fundSources',
            'analyticsFilters',
            'totalOUs',
            'ousWithApprovedBed2',
            'complianceRate',
            'totalBureauTarget',
            'approvedBureauTarget',
            'totalIndicatorsTracked',
            'pendingApprovalCount',
            'bureauAnalytics'
        );
    }

    private function resolveSelectedYear(Request $request, ?ReportingPeriod $activeCycle): int
    {
        $requested = $request->integer('year');
        if ($requested >= 2020 && $requested <= 2050) {
            return $requested;
        }

        return $activeCycle?->year ?? (int) date('Y');
    }

    /**
     * @return list<int>
     */
    private function resolveAvailableYears(int $currentYear): array
    {
        return collect([
            ...Bed2Plan::select('year')->distinct()->pluck('year')->map(fn (mixed $y): int => (int) $y)->all(),
            ...ReportingPeriod::select('year')->distinct()->pluck('year')->map(fn (mixed $y): int => (int) $y)->all(),
            (int) date('Y'),
            $currentYear,
        ])->unique()->sortDesc()->values()->all();
    }

    /**
     * @return Collection<int, FundSource>
     */
    private function getActiveFundSources(): Collection
    {
        return FundSource::where('is_active', true)
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
            ->orderBy('code')
            ->get();
    }

    /**
     * Resolve interactive executive/evaluator analytics slice parameters.
     *
     * @param  Collection<int, OperatingUnit>  $operatingUnits
     * @param  Collection<int, FundSource>  $fundSources
     * @return array<string, mixed>
     */
    private function resolveAnalyticsFilters(
        Request $request,
        Collection $operatingUnits,
        Collection $fundSources,
        int $currentYear,
        ?ReportingPeriod $activeCycle,
    ): array {
        $rawPeriodType = strtolower(trim((string) $request->input('period_type', 'year')));
        $periodType = in_array($rawPeriodType, ['year', 'quarter', 'month'], true) ? $rawPeriodType : 'year';

        $defaultMonth = (int) ($activeCycle?->month ?? date('n'));
        $requestedMonth = $request->integer('month', $defaultMonth);
        $month = max(1, min(12, $requestedMonth > 0 ? $requestedMonth : $defaultMonth));

        $defaultQuarter = (int) ceil($defaultMonth / 3);
        $requestedQuarter = $request->integer('quarter', $defaultQuarter);
        $quarter = max(1, min(4, $requestedQuarter > 0 ? $requestedQuarter : $defaultQuarter));

        $rawOu = $request->input('operating_unit_id', 'all');
        $selectedOu = ($rawOu !== 'all' && is_numeric($rawOu))
            ? $operatingUnits->firstWhere('id', (int) $rawOu)
            : null;
        $ouParam = $selectedOu ? (int) $selectedOu->id : 'all';

        $rawFs = $request->input('fund_source_id', 'all');
        $selectedFs = ($rawFs !== 'all' && is_numeric($rawFs))
            ? $fundSources->firstWhere('id', (int) $rawFs)
            : null;
        $fsParam = $selectedFs ? (int) $selectedFs->id : 'all';

        $validatedOnly = $request->boolean('validated_only', false);

        $quarterRanges = [
            1 => [1, 2, 3],
            2 => [4, 5, 6],
            3 => [7, 8, 9],
            4 => [10, 11, 12],
        ];
        $fullMonthNames = [
            1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
            5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
            9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
        ];
        $quarterLabels = [
            1 => 'Q1 (Jan–Mar)',
            2 => 'Q2 (Apr–Jun)',
            3 => 'Q3 (Jul–Sep)',
            4 => 'Q4 (Oct–Dec)',
        ];

        $monthsInScope = match ($periodType) {
            'quarter' => $quarterRanges[$quarter],
            'month' => [$month],
            default => range(1, 12),
        };

        $periodLabel = match ($periodType) {
            'quarter' => "{$quarterLabels[$quarter]} {$currentYear}",
            'month' => "{$fullMonthNames[$month]} {$currentYear}",
            default => "FY {$currentYear} (Full Year)",
        };

        $ouLabel = $selectedOu ? "{$selectedOu->code} ({$selectedOu->name})" : 'All Operating Units';
        $fsLabel = $selectedFs ? "[{$selectedFs->code}]" : 'All Funds';
        $scopeLabel = "{$periodLabel} • {$ouLabel} • {$fsLabel}".($validatedOnly ? ' • Validated Only' : '');

        $hasActiveFilters = $periodType !== 'year'
            || $ouParam !== 'all'
            || $fsParam !== 'all'
            || $validatedOnly;

        return [
            'year' => $currentYear,
            'period_type' => $periodType,
            'quarter' => $quarter,
            'month' => $month,
            'months_in_scope' => $monthsInScope,
            'operating_unit_id' => $ouParam,
            'selected_ou' => $selectedOu,
            'fund_source_id' => $fsParam,
            'selected_fund_source' => $selectedFs,
            'validated_only' => $validatedOnly,
            'period_label' => $periodLabel,
            'scope_label' => $scopeLabel,
            'has_active_filters' => $hasActiveFilters,
            'month_names' => $fullMonthNames,
        ];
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
     * Build bureau-wide (or filtered slice) accomplishment rollup, quarterly pulse, slippage/RCA, and OU matrix.
     *
     * @param  Collection<int, OperatingUnit>  $operatingUnits
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function buildBureauMonthlyAnalytics(int $year, Collection $operatingUnits, array $filters = []): array
    {
        $monthNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
        ];
        $quarterRanges = [
            1 => [1, 2, 3],
            2 => [4, 5, 6],
            3 => [7, 8, 9],
            4 => [10, 11, 12],
        ];

        $monthsInScope = $filters['months_in_scope'] ?? range(1, 12);
        $rawOu = $filters['operating_unit_id'] ?? 'all';
        $selectedOuId = ($rawOu !== 'all' && $rawOu !== null) ? (int) $rawOu : null;
        $rawFs = $filters['fund_source_id'] ?? 'all';
        $selectedFundSourceId = ($rawFs !== 'all' && $rawFs !== null) ? (int) $rawFs : null;
        $validatedOnly = (bool) ($filters['validated_only'] ?? false);

        $periodsByMonth = ReportingPeriod::where('year', $year)
            ->get()
            ->keyBy('month');

        $reports = MonthlyReport::with([
            'operatingUnit',
            'fundSource',
            'items.performanceIndicator',
            'items.bed2Plan.pap',
        ])
            ->where('year', $year)
            ->when($selectedOuId, fn ($q) => $q->where('operating_unit_id', $selectedOuId))
            ->when($selectedFundSourceId, fn ($q) => $q->where('fund_source_id', $selectedFundSourceId))
            ->when($validatedOnly, fn ($q) => $q->where('status', 'evaluated'))
            ->get();

        $approvedPlanMonthlyTargets = [];
        $approvedPlans = Bed2Plan::where('year', $year)
            ->where('status', 'approved')
            ->when($selectedOuId, fn ($q) => $q->where('operating_unit_id', $selectedOuId))
            ->when($selectedFundSourceId, fn ($q) => $q->where('fund_source_id', $selectedFundSourceId))
            ->get(['id', 'operating_unit_id', 'fund_source_id', 'annual_target', 'q1_target', 'q2_target', 'q3_target', 'q4_target', 'm1_target', 'm2_target', 'm3_target', 'm4_target', 'm5_target', 'm6_target', 'm7_target', 'm8_target', 'm9_target', 'm10_target', 'm11_target', 'm12_target']);

        $approvedOuIds = $approvedPlans->pluck('operating_unit_id')->unique()->all();

        for ($m = 1; $m <= 12; $m++) {
            $approvedPlanMonthlyTargets[$m] = (float) $approvedPlans->sum("m{$m}_target");
        }

        // Quarterly Pulse across Q1-Q4 (filtered by OU, Fund Source, and Validated state)
        $quarterlySummary = [];
        foreach ($quarterRanges as $qNum => $qMonths) {
            $qReports = $reports->whereIn('month', $qMonths);
            $qItems = $qReports->flatMap(fn (MonthlyReport $r): Collection => $r->items);
            $qTarget = (float) $qItems->sum('target');
            if ($qTarget <= 0.0) {
                $qTarget = (float) $approvedPlans->sum("q{$qNum}_target");
            }
            $qActual = (float) $qItems->sum('actual');
            $qPct = $qTarget > 0.0 ? round(($qActual / $qTarget) * 100, 1) : null;

            $quarterlySummary[$qNum] = [
                'quarter' => $qNum,
                'label' => "Q{$qNum}",
                'months_label' => "{$monthNames[$qMonths[0]]}–{$monthNames[$qMonths[2]]}",
                'target_sum' => round($qTarget, 2),
                'actual_sum' => round($qActual, 2),
                'accomplishment_pct' => $qPct,
                'reports_count' => $qReports->count(),
                'slippage_count' => $qItems->whereIn('status', ['caution', 'critical_slippage'])->count(),
            ];
        }

        // Narrow reports & items to active timeframe slice (Full Year / Quarter / Month)
        $scopedReports = $reports->whereIn('month', $monthsInScope)->values();
        $allItems = $scopedReports->flatMap(fn (MonthlyReport $report): Collection => $report->items);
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
            ->map(function (MonthlyReportItem $item) use ($scopedReports, $monthNames): array {
                $parentReport = $scopedReports->firstWhere('id', $item->monthly_report_id);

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
                    'immediate_correction' => trim((string) $item->immediate_correction),
                    'preventative_action' => trim((string) $item->preventative_action),
                    'has_full_rca' => trim((string) $item->root_cause) !== ''
                        && trim((string) $item->immediate_correction) !== ''
                        && trim((string) $item->preventative_action) !== '',
                ];
            })
            ->values();

        // Top 12 concrete KPI records in the active slice for the Executive Spotlight Table
        $indicatorSpotlight = $allItems
            ->sortBy(function (MonthlyReportItem $item): array {
                $statusRank = match ($item->status) {
                    'critical_slippage' => 0,
                    'caution' => 1,
                    default => 2,
                };

                return [$statusRank, -abs((float) $item->variance), -(float) $item->target];
            })
            ->take(12)
            ->map(function (MonthlyReportItem $item) use ($scopedReports, $monthNames, $year): array {
                $parentReport = $scopedReports->firstWhere('id', $item->monthly_report_id);
                $target = (float) $item->target;
                $actual = (float) $item->actual;
                $pct = $target > 0.0 ? round(($actual / $target) * 100, 1) : null;
                $m = (int) ($parentReport?->month ?? 1);

                return [
                    'ou_code' => $parentReport?->operatingUnit?->code ?? 'OU',
                    'ou_name' => $parentReport?->operatingUnit?->name ?? 'Operating Unit',
                    'fund_code' => $parentReport?->fundSource?->code ?? FundSource::DEFAULT_CODE,
                    'month' => $m,
                    'month_short' => $monthNames[$m] ?? "M{$m}",
                    'pap_name' => $item->bed2Plan?->pap?->name ?? '',
                    'indicator_name' => $item->performanceIndicator?->name ?? 'Performance Indicator',
                    'target' => $target,
                    'actual' => $actual,
                    'variance' => (float) $item->variance,
                    'pct' => $pct,
                    'status' => $item->status,
                    'root_cause' => trim((string) $item->root_cause),
                    'immediate_correction' => trim((string) $item->immediate_correction),
                    'preventative_action' => trim((string) $item->preventative_action),
                    'sheet_url' => route('monthly-reports.index', array_filter([
                        'year' => $year,
                        'month' => $m,
                        'operating_unit_id' => $parentReport?->operating_unit_id,
                        'fund_source_id' => $parentReport?->fund_source_id,
                    ])),
                ];
            })
            ->values();

        $reportsByMonth = $scopedReports->groupBy('month');
        $monthlyTrend = [];
        foreach ($monthsInScope as $m) {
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

        // OU x 12-Month Compliance Grid (respecting OU/Fund/Validated filter)
        $reportsByOuMonth = $reports->groupBy(fn (MonthlyReport $r): string => "{$r->operating_unit_id}:{$r->month}");
        $complianceRows = [];
        $monthEvaluatedOuTotals = array_fill(1, 12, 0);
        $gridUnits = $selectedOuId
            ? $operatingUnits->where('id', $selectedOuId)->values()
            : $operatingUnits;
        $expectedOuCount = $selectedOuId
            ? $gridUnits->count()
            : (count($approvedOuIds) > 0 ? count($approvedOuIds) : $gridUnits->count());

        foreach ($gridUnits as $ou) {
            $hasApprovedBed2 = in_array($ou->id, $approvedOuIds, true);
            $cells = [];
            $evaluatedMonths = 0;

            for ($m = 1; $m <= 12; $m++) {
                $cellReports = $reportsByOuMonth->get("{$ou->id}:{$m}", collect());
                $period = $periodsByMonth->get($m);
                $isOpenMonth = $period !== null && $period->isCurrentlyOpen();
                $reportCount = $cellReports->count();
                $targetReport = null;

                if ($cellReports->isEmpty()) {
                    $cellState = $hasApprovedBed2
                        ? ($isOpenMonth ? 'due' : 'missing')
                        : 'no_bed2';
                    $label = $cellState === 'due' ? 'Open' : '—';
                } elseif ($cellReports->contains('status', 'returned')) {
                    $cellState = 'returned';
                    $label = 'Ret';
                    $targetReport = $cellReports->firstWhere('status', 'returned');
                } elseif ($cellReports->every(fn (MonthlyReport $r): bool => $r->status === 'evaluated')) {
                    $cellState = 'evaluated';
                    $label = $reportCount > 1 ? "✓{$reportCount}" : '✓';
                    $evaluatedMonths++;
                    $monthEvaluatedOuTotals[$m]++;
                    $targetReport = $cellReports->first();
                } elseif ($cellReports->contains('status', 'head_approved')) {
                    $cellState = 'head_approved';
                    $label = 'PMO';
                    $targetReport = $cellReports->firstWhere('status', 'head_approved');
                } elseif ($cellReports->contains('status', 'submitted')) {
                    $cellState = 'submitted';
                    $label = 'Head';
                    $targetReport = $cellReports->firstWhere('status', 'submitted');
                } else {
                    $cellState = 'draft';
                    $label = 'Drft';
                    $targetReport = $cellReports->firstWhere('status', 'draft') ?? $cellReports->first();
                }

                $cells[$m] = [
                    'state' => $cellState,
                    'label' => $label,
                    'count' => $reportCount,
                    'url' => route('monthly-reports.index', array_filter([
                        'year' => $year,
                        'month' => $m,
                        'operating_unit_id' => $ou->id,
                        'fund_source_id' => $targetReport?->fund_source_id,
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

        // Fund Source Breakdown (within active timeframe/OU slice)
        $involvedFsIds = collect([
            ...$approvedPlans->pluck('fund_source_id')->filter()->all(),
            ...$scopedReports->pluck('fund_source_id')->filter()->all(),
        ])->map(fn (mixed $id): int => (int) $id)->unique()->values();

        $fundSourceBreakdown = $involvedFsIds->isNotEmpty()
            ? FundSource::whereIn('id', $involvedFsIds)
                ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [FundSource::DEFAULT_CODE])
                ->orderBy('code')
                ->get()
                ->map(function (FundSource $fs) use ($scopedReports, $approvedPlans): array {
                    $fsReports = $scopedReports->where('fund_source_id', $fs->id);
                    $fsItems = $fsReports->flatMap(fn (MonthlyReport $r): Collection => $r->items);
                    $tSum = (float) $fsItems->sum('target');
                    $aSum = (float) $fsItems->sum('actual');
                    $pct = $tSum > 0.0 ? round(($aSum / $tSum) * 100, 1) : 0.0;

                    return [
                        'id' => (int) $fs->id,
                        'code' => $fs->code,
                        'name' => $fs->name,
                        'target_sum' => round($tSum, 2),
                        'actual_sum' => round($aSum, 2),
                        'accomplishment_pct' => $pct,
                        'indicator_count' => $approvedPlans->where('fund_source_id', $fs->id)->count(),
                        'slippage_count' => $fsItems->whereIn('status', ['caution', 'critical_slippage'])->count(),
                    ];
                })
                ->values()
                ->all()
            : [];

        // Operating Unit Performance Ranking (within active timeframe/Fund slice)
        $ouPerformance = $gridUnits
            ->map(function (OperatingUnit $ou) use ($scopedReports, $year, $selectedFundSourceId, $validatedOnly, $filters): array {
                $ouReports = $scopedReports->where('operating_unit_id', $ou->id);
                $ouItems = $ouReports->flatMap(fn (MonthlyReport $r): Collection => $r->items);
                $tSum = (float) $ouItems->sum('target');
                $aSum = (float) $ouItems->sum('actual');
                $pct = $tSum > 0.0 ? round(($aSum / $tSum) * 100, 1) : 0.0;

                return [
                    'ou_id' => (int) $ou->id,
                    'code' => $ou->code,
                    'name' => $ou->name,
                    'target_sum' => round($tSum, 2),
                    'actual_sum' => round($aSum, 2),
                    'accomplishment_pct' => $pct,
                    'has_data' => $ouItems->isNotEmpty(),
                    'on_track_count' => $ouItems->where('status', 'on_track')->count(),
                    'slippage_count' => $ouItems->whereIn('status', ['caution', 'critical_slippage'])->count(),
                    'bar1_url' => route('quarterly-reports.index', array_filter([
                        'year' => $year,
                        'quarter' => ($filters['period_type'] ?? 'year') === 'quarter' ? ($filters['quarter'] ?? null) : null,
                        'operating_unit_id' => $ou->id,
                        'fund_source_id' => $selectedFundSourceId,
                        'validated_only' => $validatedOnly ? 1 : null,
                    ])),
                ];
            })
            ->sort(function (array $a, array $b): int {
                if ($a['has_data'] !== $b['has_data']) {
                    return $b['has_data'] <=> $a['has_data'];
                }
                if (abs($b['accomplishment_pct'] - $a['accomplishment_pct']) > 0.01) {
                    return $b['accomplishment_pct'] <=> $a['accomplishment_pct'];
                }

                return strcmp($a['code'], $b['code']);
            })
            ->values()
            ->all();

        $topPerformers = collect($ouPerformance)
            ->filter(fn (array $row): bool => $row['has_data'] && $row['accomplishment_pct'] >= 80.0)
            ->take(4)
            ->values()
            ->all();

        $watchlistUnits = collect($ouPerformance)
            ->filter(fn (array $row): bool => $row['has_data'] && ($row['slippage_count'] > 0 || $row['accomplishment_pct'] < 80.0))
            ->sortBy('accomplishment_pct')
            ->take(4)
            ->values()
            ->all();

        return [
            'year' => $year,
            'month_names' => $monthNames,
            'periods_by_month' => $periodsByMonth,
            'reports_total' => $scopedReports->count(),
            'reports_evaluated' => $scopedReports->where('status', 'evaluated')->count(),
            'reports_in_review' => $scopedReports->whereIn('status', ['submitted', 'head_approved'])->count(),
            'reports_returned' => $scopedReports->where('status', 'returned')->count(),
            'reported_target_sum' => $reportedTargetSum,
            'reported_actual_sum' => $reportedActualSum,
            'accomplishment_pct' => $accomplishmentPct,
            'on_track_count' => $onTrackCount,
            'caution_count' => $cautionCount,
            'critical_slippage_count' => $criticalSlippageCount,
            'rca_required_count' => $rcaRequiredCount,
            'rca_completed_count' => $rcaCompletedCount,
            'slippage_highlights' => $slippageHighlights,
            'indicator_spotlight' => $indicatorSpotlight,
            'quarterly_summary' => $quarterlySummary,
            'monthly_trend' => $monthlyTrend,
            'compliance_rows' => $complianceRows,
            'month_evaluated_totals' => $monthEvaluatedOuTotals,
            'expected_ou_count' => $expectedOuCount,
            'fund_source_breakdown' => $fundSourceBreakdown,
            'ou_performance' => $ouPerformance,
            'top_performers' => $topPerformers,
            'watchlist_units' => $watchlistUnits,
            'active_filters' => $filters,
        ];
    }

    /**
     * Build OU-scoped Jan-Dec accomplishment trajectory, status mix, and fund-source metrics.
     *
     * @return array<string, mixed>
     */
    private function buildDivisionAnalytics(?OperatingUnit $operatingUnit, int $year): array
    {
        $monthNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
        ];

        if (! $operatingUnit) {
            return [
                'year' => $year,
                'accomplishment_pct' => 0.0,
                'on_track_count' => 0,
                'caution_count' => 0,
                'critical_slippage_count' => 0,
                'monthly_trend' => array_map(fn (int $m): array => [
                    'month' => $m,
                    'short' => $monthNames[$m],
                    'target_sum' => 0.0,
                    'actual_sum' => 0.0,
                    'accomplishment_pct' => null,
                ], range(1, 12)),
                'fund_sources' => [],
            ];
        }

        $approvedPlans = Bed2Plan::with('fundSource')
            ->where('operating_unit_id', $operatingUnit->id)
            ->where('year', $year)
            ->where('status', 'approved')
            ->get();

        $reports = MonthlyReport::with(['fundSource', 'items'])
            ->where('operating_unit_id', $operatingUnit->id)
            ->where('year', $year)
            ->get();

        $allItems = $reports->flatMap(fn (MonthlyReport $r): Collection => $r->items);
        $reportedTargetSum = (float) $allItems->sum('target');
        $reportedActualSum = (float) $allItems->sum('actual');
        $accomplishmentPct = $reportedTargetSum > 0.0
            ? round(($reportedActualSum / $reportedTargetSum) * 100, 1)
            : 0.0;
        $reportsByMonth = $reports->groupBy('month');
        $monthlyTrend = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthItems = $reportsByMonth->get($m, collect())
                ->flatMap(fn (MonthlyReport $r): Collection => $r->items);
            $mTarget = (float) $monthItems->sum('target');
            if ($mTarget <= 0.0) {
                $mTarget = (float) $approvedPlans->sum("m{$m}_target");
            }
            $mActual = (float) $monthItems->sum('actual');
            $monthlyTrend[] = [
                'month' => $m,
                'short' => $monthNames[$m],
                'target_sum' => round($mTarget, 2),
                'actual_sum' => round($mActual, 2),
                'accomplishment_pct' => $mTarget > 0.0 ? round(($mActual / $mTarget) * 100, 1) : null,
            ];
        }
        $fundSources = $approvedPlans
            ->groupBy(fn (Bed2Plan $p): int => (int) ($p->fund_source_id ?? FundSource::defaultId()))
            ->map(function (Collection $group) use ($reports): array {
                $first = $group->first();
                $fsId = (int) ($first?->fund_source_id ?? FundSource::defaultId());
                $fsItems = $reports->where('fund_source_id', $fsId)->flatMap(fn (MonthlyReport $r): Collection => $r->items);
                $tSum = (float) $fsItems->sum('target');
                $aSum = (float) $fsItems->sum('actual');

                return [
                    'code' => $first?->fundSource?->code ?? FundSource::DEFAULT_CODE,
                    'name' => $first?->fundSource?->name ?? 'Regular GAA',
                    'accomplishment_pct' => $tSum > 0.0 ? round(($aSum / $tSum) * 100, 1) : 0.0,
                    'target_sum' => round($tSum, 2),
                    'actual_sum' => round($aSum, 2),
                ];
            })
            ->values()
            ->all();
        return [
            'year' => $year,
            'accomplishment_pct' => $accomplishmentPct,
            'on_track_count' => $allItems->where('status', 'on_track')->count(),
            'caution_count' => $allItems->where('status', 'caution')->count(),
            'critical_slippage_count' => $allItems->where('status', 'critical_slippage')->count(),
            'monthly_trend' => $monthlyTrend,
            'fund_sources' => $fundSources,
        ];
    }
}
