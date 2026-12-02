<?php
namespace App\Http\Controllers;
use App\Models\AuditLog;
use App\Models\Bed2DraftComment;
use App\Models\Bed2Plan;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use App\Models\PerformanceIndicator;
use App\Models\ReportingPeriod;
use App\Models\UnlockRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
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
            'evaluatedMonthlyReportsCount'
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
        $pendingPmoPlans = Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'headApprovedBy', 'submittedBy', 'comments'])
            ->where('year', $currentYear)
            ->where('status', 'head_approved')
            ->latest()
            ->get();
        $pendingPmoSubmissions = $pendingPmoPlans
            ->groupBy(fn (Bed2Plan $plan): string => "{$plan->operating_unit_id}:{$plan->year}")
            ->map(function ($group): array {
                $first = $group->first();
                $latest = $group->sortByDesc('updated_at')->first();
                $unbalancedCount = $group->filter(fn (Bed2Plan $plan): bool => ! $plan->isBalanced())->count();
                $cellCommentsCount = $group->sum(fn (Bed2Plan $plan): int => $plan->comments->count());
                $hasOverallComment = Bed2DraftComment::where('operating_unit_id', $first->operating_unit_id)
                    ->where('year', $first->year)
                    ->pluck('comment')
                    ->contains(fn (?string $comment): bool => trim((string) $comment) !== '');
                $hasReturnRemarks = $group->contains(function (Bed2Plan $plan): bool {
                    $remarks = trim((string) $plan->remarks);

                    return str_starts_with($remarks, 'Returned by Division Chief:') || str_starts_with($remarks, 'Returned by PMO:');
                });

                return [
                    'operating_unit' => $first->operatingUnit,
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
            'evaluatedMonthlyCount'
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
            $myPlans = Bed2Plan::with(['pap', 'performanceIndicator', 'submittedBy'])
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
        $pendingHeadCount = $pendingHeadPlans->isNotEmpty() ? 1 : 0;
        $endorsedCount = $myPlans->where('status', 'head_approved')->isNotEmpty() ? 1 : 0;
        $approvedCount = ($totalIndicators > 0 && $myPlans->where('status', 'approved')->count() === $totalIndicators) ? 1 : 0;
        $draftCount = $myPlans->where('status', 'draft')->isNotEmpty() ? 1 : 0;
        $returnedCount = $myPlans->where('status', 'returned')->isNotEmpty() ? 1 : 0;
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
            $myPlans = Bed2Plan::with(['pap', 'performanceIndicator', 'headApprovedBy', 'pmoApprovedBy'])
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
        $overallComment = $operatingUnit
            ? Bed2DraftComment::with('user')
                ->where('operating_unit_id', $operatingUnit->id)
                ->where('year', $currentYear)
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
            'pendingApprovalCount'
        ));
    }
    private function getActiveCycle(): ?ReportingPeriod
    {
        return ReportingPeriod::where('is_active', true)
            ->orWhere('status', 'open')
            ->orderByDesc('is_active')
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();
    }
}