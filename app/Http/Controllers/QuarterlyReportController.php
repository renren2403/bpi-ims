<?php
#QuarterlyReportController.php
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MeansOfVerification;
use App\Models\MonthlyReport;
use App\Models\MonthlyReportItem;
use App\Models\OperatingUnit;
use App\Models\Permission;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Evidence\EvidencePackBuilder;
use App\Services\Spreadsheet\Ims2026WorkbookExporter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class QuarterlyReportController extends Controller
{
    /**
     * @var array<int, array<int, int>>
     */
    private const QUARTER_MONTHS = [
        1 => [1, 2, 3],
        2 => [4, 5, 6],
        3 => [7, 8, 9],
        4 => [10, 11, 12],
    ];

    /**
     * @var array<int, string>
     */
    private const MONTH_SHORT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'May',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Aug',
        9 => 'Sep',
        10 => 'Oct',
        11 => 'Nov',
        12 => 'Dec',
    ];

    /**
     * Display the Quarterly DBM BAR No. 1 Physical Accomplishment Report.
     */
    public function index(Request $request): View
    {
        return view('quarterly-reports.index', $this->resolveQuarterlyContext($request));
    }

    /**
     * Display printable A4 Landscape DBM BAR Form No. 1.
     */
    public function printDocument(Request $request): View
    {
        return view('quarterly-reports.print', $this->resolveQuarterlyContext($request));
    }

    /**
     * Export Quarterly DBM BAR No. 1 as UTF-8 CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $ctx = $this->resolveQuarterlyContext($request);
        $year = $ctx['year'];
        $selectedQuarter = $ctx['selectedQuarter'];
        $isAllOus = $ctx['isAllOperatingUnits'];
        $isConsolidatedFunds = $ctx['isConsolidatedFundSources'];

        if ($isAllOus && $isConsolidatedFunds) {
            $scopeSlug = 'BUREAU-ALL-FUNDS';
        } elseif ($isAllOus && $ctx['selectedFundSource']) {
            $scopeSlug = 'ALL-OUS-'.$ctx['selectedFundSource']->code;
        } elseif ($ctx['selectedOu'] && $isConsolidatedFunds) {
            $scopeSlug = $ctx['selectedOu']->code.'-ALL-FUNDS';
        } else {
            $ouCode = $ctx['selectedOu']?->code ?? 'UNIT';
            $fsCode = $ctx['selectedFundSource']?->code ?? FundSource::DEFAULT_CODE;
            $scopeSlug = "{$ouCode}-{$fsCode}";
        }

        $quarterSlug = $selectedQuarter ? "Q{$selectedQuarter}" : 'FULL-YEAR';
        $filename = "DBM-BAR1-{$scopeSlug}-FY{$year}-{$quarterSlug}.csv";

        return response()->streamDownload(function () use ($ctx, $isAllOus, $isConsolidatedFunds): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            $headers = [];
            if ($isAllOus) {
                $headers[] = 'Operating Unit';
                $headers[] = 'Funding Source';
            } elseif ($isConsolidatedFunds) {
                $headers[] = 'Funding Source';
            }

            array_push(
                $headers,
                'Program',
                'Activity',
                'Sub-activity',
                'Sub-group',
                'Task / Step',
                'Key Performance Indicator',
                'Mode',
                'Annual Target',
                'Q1 Target',
                'Q1 Actual',
                'Q1 Variance',
                'Q2 Target',
                'Q2 Actual',
                'Q2 Variance',
                'Q3 Target',
                'Q3 Actual',
                'Q3 Variance',
                'Q4 Target',
                'Q4 Actual',
                'Q4 Variance',
                'Total / YTD Target',
                'Total / YTD Actual',
                '% Accomp',
                'Total Variance',
                'Remarks / RCA',
            );
            fputcsv($handle, $headers);

            foreach ($ctx['bar1Rows'] as $rowItem) {
                /** @var Bed2Plan $plan */
                $plan = $rowItem['plan'];
                $row = [];
                if ($isAllOus) {
                    $ou = $plan->operatingUnit;
                    $fs = $plan->fundSource;
                    $row[] = $ou ? "{$ou->name} ({$ou->code})" : 'N/A';
                    $row[] = $fs ? "[{$fs->code}] {$fs->name}" : FundSource::DEFAULT_CODE;
                } elseif ($isConsolidatedFunds) {
                    $fs = $plan->fundSource;
                    $row[] = $fs ? "[{$fs->code}] {$fs->name}" : FundSource::DEFAULT_CODE;
                }

                $q = $rowItem['quarters'];
                $ytdPctLabel = $rowItem['ytd_pct'] !== null ? number_format((float) $rowItem['ytd_pct'], 1, '.', '').'%' : 'N/A';

                array_push(
                    $row,
                    $plan->pap?->category ?: $plan->pap?->name,
                    $plan->performanceIndicator?->activity,
                    $plan->performanceIndicator?->sub_program,
                    $plan->performanceIndicator?->sub_group,
                    $plan->performanceIndicator?->sub_activity,
                    $plan->performanceIndicator?->name,
                    $rowItem['is_maintained'] ? 'Recurring / Maintained' : 'Cumulative',
                    number_format((float) $plan->annual_target, 2, '.', ''),
                    number_format((float) $q[1]['target'], 2, '.', ''),
                    number_format((float) $q[1]['actual'], 2, '.', ''),
                    number_format((float) $q[1]['variance'], 2, '.', ''),
                    number_format((float) $q[2]['target'], 2, '.', ''),
                    number_format((float) $q[2]['actual'], 2, '.', ''),
                    number_format((float) $q[2]['variance'], 2, '.', ''),
                    number_format((float) $q[3]['target'], 2, '.', ''),
                    number_format((float) $q[3]['actual'], 2, '.', ''),
                    number_format((float) $q[3]['variance'], 2, '.', ''),
                    number_format((float) $q[4]['target'], 2, '.', ''),
                    number_format((float) $q[4]['actual'], 2, '.', ''),
                    number_format((float) $q[4]['variance'], 2, '.', ''),
                    number_format((float) $rowItem['ytd_target'], 2, '.', ''),
                    number_format((float) $rowItem['ytd_actual'], 2, '.', ''),
                    $ytdPctLabel,
                    number_format((float) $rowItem['ytd_variance'], 2, '.', ''),
                    $rowItem['remarks_summary'],
                );
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Export Quarterly DBM BAR No. 1 as formatted .xlsx workbook.
     */
    public function exportXlsx(Request $request, Ims2026WorkbookExporter $exporter): StreamedResponse
    {
        $ctx = $this->resolveQuarterlyContext($request);
        $year = $ctx['year'];
        $selectedQuarter = $ctx['selectedQuarter'];
        $isAllOus = $ctx['isAllOperatingUnits'];
        $isConsolidatedFunds = $ctx['isConsolidatedFundSources'];

        if ($isAllOus && $isConsolidatedFunds) {
            $scopeSlug = 'BUREAU-ALL-FUNDS';
        } elseif ($isAllOus && $ctx['selectedFundSource']) {
            $scopeSlug = 'ALL-OUS-'.$ctx['selectedFundSource']->code;
        } elseif ($ctx['selectedOu'] && $isConsolidatedFunds) {
            $scopeSlug = $ctx['selectedOu']->code.'-ALL-FUNDS';
        } else {
            $ouCode = $ctx['selectedOu']?->code ?? 'UNIT';
            $fsCode = $ctx['selectedFundSource']?->code ?? FundSource::DEFAULT_CODE;
            $scopeSlug = "{$ouCode}-{$fsCode}";
        }

        $quarterSlug = $selectedQuarter ? "Q{$selectedQuarter}" : 'FULL-YEAR';
        $filename = "DBM-BAR1-{$scopeSlug}-FY{$year}-{$quarterSlug}.xlsx";
        $binary = $exporter->buildQuarterlyBar1Workbook($ctx)->toBinary();

        return response()->streamDownload(function () use ($binary): void {
            echo $binary;
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Download a 1-click ZIP Evidence Pack containing all MOV files for the filtered quarter or full year.
     */
    public function exportEvidencePack(Request $request, EvidencePackBuilder $builder): StreamedResponse|RedirectResponse
    {
        $ctx = $this->resolveQuarterlyContext($request);
        $year = (int) $ctx['year'];
        $selectedQuarter = $ctx['selectedQuarter'];
        $validatedOnly = (bool) $ctx['validatedOnly'];
        $isAllOus = (bool) $ctx['isAllOperatingUnits'];
        $isConsolidatedFunds = (bool) $ctx['isConsolidatedFundSources'];

        $ouSlug = $isAllOus ? 'BUREAU' : ($ctx['selectedOu']?->code ?? 'UNIT');
        $fundSlug = $isConsolidatedFunds ? 'ALL-FUNDS' : ($ctx['selectedFundSource']?->code ?? FundSource::DEFAULT_CODE);
        $quarterSlug = $selectedQuarter ? "Q{$selectedQuarter}" : 'FULL-YEAR';
        $validatedSuffix = $validatedOnly ? '_Validated' : '';

        $planIds = $ctx['approvedPlans']->pluck('id')->filter()->values();
        $evidenceMonths = $ctx['evidenceMonths'];

        $movs = $planIds->isNotEmpty()
            ? MeansOfVerification::with([
                'uploadedBy',
                'monthlyReportItem.monthlyReport.operatingUnit',
                'monthlyReportItem.monthlyReport.fundSource',
                'monthlyReportItem.bed2Plan.pap',
                'monthlyReportItem.bed2Plan.performanceIndicator',
            ])
                ->whereHas('monthlyReportItem', function ($itemQuery) use ($planIds, $year, $evidenceMonths, $validatedOnly): void {
                    $itemQuery->whereIn('bed2_plan_id', $planIds)
                        ->whereHas('monthlyReport', function ($reportQuery) use ($year, $evidenceMonths, $validatedOnly): void {
                            $reportQuery->where('year', $year)
                                ->whereIn('month', $evidenceMonths)
                                ->when($validatedOnly, fn ($q) => $q->where('status', 'evaluated'));
                        });
                })
                ->get()
            : collect();

        if ($movs->isEmpty()) {
            return back()->with('error', 'No MOV evidence files are attached for the selected quarterly reporting scope.');
        }

        $archiveTitle = "BPI-IPMS COA Quarterly Evidence Pack — {$ouSlug} / {$fundSlug} / FY {$year} ({$quarterSlug})";
        $result = $builder->buildZip($movs, $archiveTitle);
        $downloadName = "BPI_Evidence_Pack_{$ouSlug}_{$fundSlug}_{$year}_{$quarterSlug}{$validatedSuffix}.zip";

        try {
            AuditLog::record(
                action: 'mov.evidence_pack_downloaded',
                newValues: [
                    'scope' => 'quarterly',
                    'year' => $year,
                    'quarter' => $ctx['quarterQueryParam'],
                    'operating_unit_id' => $ctx['ouQueryParam'],
                    'fund_source_id' => $ctx['fundSourceQueryParam'],
                    'validated_only' => $validatedOnly,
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

    /**
     * Resolve filters, approved baselines, quarterly aggregations, and BAR-1 summary metrics.
     *
     * @return array<string, mixed>
     */
    private function resolveQuarterlyContext(Request $request): array
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $canViewReports = $this->hasReportPermission($currentUser, 'reports.view', ['admin', 'evaluator', 'higher-up', 'ou-head', 'encoder'])
            || $this->hasReportPermission($currentUser, 'reports.create', ['admin', 'encoder']);

        if (! $canViewReports) {
            abort(403, 'Unauthorized to view quarterly physical accomplishment reports.');
        }

        $isPmoOrExec = $this->canAccessAllUnitsForReports($currentUser);

        $year = (int) $request->input('year', date('Y'));
        $rawQuarter = strtolower(trim((string) $request->input('quarter', 'all')));
        $selectedQuarter = in_array($rawQuarter, ['1', '2', '3', '4'], true) ? (int) $rawQuarter : null;
        $quarterQueryParam = $selectedQuarter ? (string) $selectedQuarter : 'all';
        $validatedOnly = $request->boolean('validated_only', false);

        $operatingUnits = OperatingUnit::coveredForReporting()
            ->where('is_active', true)
            ->orderBy('code')
            ->get();
        $coveredOuIds = $operatingUnits->pluck('id')->all();
        $ouOrderMap = $operatingUnits->values()->mapWithKeys(fn (OperatingUnit $ou, int $idx): array => [(int) $ou->id => $idx]);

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
                $ouWithApproved = ! empty($coveredOuIds)
                    ? Bed2Plan::where('year', $year)
                        ->where('status', 'approved')
                        ->whereIn('operating_unit_id', $coveredOuIds)
                        ->value('operating_unit_id')
                    : null;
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

        $rawFsInput = $request->input('fund_source_id');
        $isConsolidatedFundSources = (is_string($rawFsInput) && strtolower(trim($rawFsInput)) === 'all')
            || ($isAllOperatingUnits && ! $request->filled('fund_source_id'));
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
        } else {
            $selectedFundSource = $fundSources->first() ?? FundSource::find(FundSource::defaultId());
            $selectedFundSourceId = (int) ($selectedFundSource?->id ?? FundSource::defaultId());
            $fundSourceQueryParam = $selectedFundSourceId;
        }

        $isAnyConsolidatedMode = $isAllOperatingUnits || $isConsolidatedFundSources;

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
        } else {
            $approvedPlans = $selectedOuId
                ? Bed2Plan::with(['operatingUnit', 'pap', 'performanceIndicator', 'fundSource'])
                    ->where('operating_unit_id', $selectedOuId)
                    ->where('year', $year)
                    ->where('status', 'approved')
                    ->when(! $isConsolidatedFundSources, fn ($q) => $q->where('fund_source_id', $selectedFundSourceId))
                    ->get()
                    ->sortBy(function (Bed2Plan $plan) use ($fundSourceOrderMap): array {
                        return [
                            $fundSourceOrderMap->get((int) $plan->fund_source_id, 9999),
                            (int) $plan->pap_id,
                            (int) $plan->id,
                        ];
                    })
                    ->values()
                : collect();
        }

        $itemsByPlanMonth = collect();
        if ($approvedPlans->isNotEmpty()) {
            $itemsByPlanMonth = MonthlyReportItem::query()
                ->join('monthly_reports', 'monthly_reports.id', '=', 'monthly_report_items.monthly_report_id')
                ->whereIn('monthly_report_items.bed2_plan_id', $approvedPlans->pluck('id'))
                ->where('monthly_reports.year', $year)
                ->when($validatedOnly, fn ($q) => $q->where('monthly_reports.status', 'evaluated'))
                ->select([
                    'monthly_report_items.bed2_plan_id',
                    'monthly_report_items.actual',
                    'monthly_report_items.root_cause',
                    'monthly_report_items.immediate_correction',
                    'monthly_report_items.preventative_action',
                    'monthly_reports.month',
                    'monthly_reports.status as report_status',
                ])
                ->get()
                ->toBase()
                ->groupBy('bed2_plan_id')
                ->map(fn (Collection $rows): Collection => $rows->keyBy(fn (MonthlyReportItem $row): int => (int) $row->month));
        }

        $bar1Rows = $approvedPlans->map(function (Bed2Plan $plan) use ($itemsByPlanMonth, $selectedQuarter): array {
            $isMaintained = $plan->isMaintainedTarget();
            /** @var Collection<int, MonthlyReportItem> $planMonths */
            $planMonths = $itemsByPlanMonth->get($plan->id, collect());

            $quarters = [];
            $monthlyActuals = [];
            for ($m = 1; $m <= 12; $m++) {
                $item = $planMonths->get($m);
                $monthlyActuals[$m] = $item ? (float) $item->actual : null;
            }

            for ($q = 1; $q <= 4; $q++) {
                $qTarget = (float) $plan->{"q{$q}_target"};
                $qMonths = self::QUARTER_MONTHS[$q];
                $qItems = $planMonths->only($qMonths);
                $qHasData = $qItems->isNotEmpty();

                if ($isMaintained) {
                    $qActual = $qHasData ? (float) $qItems->sortBy('month')->last()->actual : 0.0;
                } else {
                    $qActual = (float) $qItems->sum('actual');
                }

                $qVariance = $qActual - $qTarget;
                $qPct = $qTarget > 0.0 ? round(($qActual / $qTarget) * 100, 1) : null;

                $quarters[$q] = [
                    'target' => $qTarget,
                    'actual' => $qActual,
                    'variance' => $qVariance,
                    'pct' => $qPct,
                    'has_data' => $qHasData,
                ];
            }

            if ($selectedQuarter !== null) {
                $maxMonth = $selectedQuarter * 3;
                $uptoItems = $planMonths->filter(fn (mixed $item, int|string $m): bool => (int) $m <= $maxMonth);

                if ($isMaintained) {
                    $ytdTarget = (float) $plan->annual_target;
                    $ytdActual = $uptoItems->isNotEmpty() ? (float) $uptoItems->sortBy('month')->last()->actual : 0.0;
                } else {
                    $ytdTarget = 0.0;
                    $ytdActual = 0.0;
                    for ($q = 1; $q <= $selectedQuarter; $q++) {
                        $ytdTarget += $quarters[$q]['target'];
                        $ytdActual += $quarters[$q]['actual'];
                    }
                }
            } else {
                $ytdTarget = (float) $plan->annual_target;
                if ($isMaintained) {
                    $ytdActual = $planMonths->isNotEmpty() ? (float) $planMonths->sortBy('month')->last()->actual : 0.0;
                } else {
                    $ytdActual = $quarters[1]['actual'] + $quarters[2]['actual'] + $quarters[3]['actual'] + $quarters[4]['actual'];
                }
            }

            $ytdVariance = $ytdActual - $ytdTarget;
            $ytdPct = $ytdTarget > 0.0 ? round(($ytdActual / $ytdTarget) * 100, 1) : null;

            $focusQuarter = $selectedQuarter !== null ? $quarters[$selectedQuarter] : [
                'target' => $ytdTarget,
                'actual' => $ytdActual,
                'variance' => $ytdVariance,
                'pct' => $ytdPct,
                'has_data' => $planMonths->isNotEmpty(),
            ];

            $activeTarget = (float) $focusQuarter['target'];
            $activeActual = (float) $focusQuarter['actual'];
            $hasSlippage = $activeTarget > 0.0 && ($activeActual + 0.0001) < $activeTarget;

            $rcaScopeMonths = $selectedQuarter !== null ? self::QUARTER_MONTHS[$selectedQuarter] : range(1, 12);
            $remarkParts = [];
            foreach ($rcaScopeMonths as $mNum) {
                $mItem = $planMonths->get($mNum);
                if (! $mItem) {
                    continue;
                }
                $rc = trim((string) ($mItem->root_cause ?? ''));
                $corr = trim((string) ($mItem->immediate_correction ?? ''));
                $prev = trim((string) ($mItem->preventative_action ?? ''));
                if ($rc !== '' || $corr !== '' || $prev !== '') {
                    $label = self::MONTH_SHORT[$mNum] ?? "M{$mNum}";
                    $text = $rc !== '' ? $rc : ($corr !== '' ? $corr : $prev);
                    $actionNote = $prev !== '' && $prev !== $text ? " (Action: {$prev})" : ($corr !== '' && $corr !== $text ? " (Fix: {$corr})" : '');
                    $remarkParts[] = "[{$label}] {$text}{$actionNote}";
                }
            }

            return [
                'plan' => $plan,
                'is_maintained' => $isMaintained,
                'quarters' => $quarters,
                'monthly_actuals' => $monthlyActuals,
                'focus_target' => $focusQuarter['target'],
                'focus_actual' => $focusQuarter['actual'],
                'focus_variance' => $focusQuarter['variance'],
                'focus_pct' => $focusQuarter['pct'],
                'ytd_target' => $ytdTarget,
                'ytd_actual' => $ytdActual,
                'ytd_variance' => $ytdVariance,
                'ytd_pct' => $ytdPct,
                'has_slippage' => $hasSlippage,
                'remarks_summary' => implode('; ', $remarkParts),
            ];
        })->values();

        $pctRows = $bar1Rows->filter(fn (array $r): bool => $r['focus_pct'] !== null);
        $avgAccompPct = $pctRows->isNotEmpty()
            ? round((float) $pctRows->avg('focus_pct'), 1)
            : null;
        $slippageCount = $bar1Rows->where('has_slippage', true)->count();

        $scopeOuIds = $isAllOperatingUnits
            ? $approvedPlans->pluck('operating_unit_id')->filter()->unique()->values()->all()
            : ($selectedOuId ? [$selectedOuId] : []);
        $scopeFsIds = $isConsolidatedFundSources
            ? $approvedPlans->pluck('fund_source_id')->filter()->unique()->values()->all()
            : ($selectedFundSourceId ? [$selectedFundSourceId] : []);
        $scopeMonths = $selectedQuarter !== null ? self::QUARTER_MONTHS[$selectedQuarter] : range(1, 12);

        $scopeMonthlyReports = (! empty($scopeOuIds) && ! empty($scopeFsIds))
            ? MonthlyReport::whereIn('operating_unit_id', $scopeOuIds)
                ->whereIn('fund_source_id', $scopeFsIds)
                ->where('year', $year)
                ->whereIn('month', $scopeMonths)
                ->get()
            : collect();

        $bar1Summary = [
            'total_indicators' => $bar1Rows->count(),
            'avg_accomplishment_pct' => $avgAccompPct,
            'on_track_count' => $bar1Rows->count() - $slippageCount,
            'slippage_count' => $slippageCount,
            'validated_monthly_reports' => $scopeMonthlyReports->where('status', 'evaluated')->count(),
            'total_monthly_reports' => $scopeMonthlyReports->count(),
            'operating_unit_count' => $approvedPlans->pluck('operating_unit_id')->filter()->unique()->count(),
            'fund_source_count' => $approvedPlans->pluck('fund_source_id')->filter()->unique()->count(),
            'codes' => $approvedPlans->pluck('fundSource.code')->filter()->unique()->values()->all(),
        ];

        $availableYears = collect([
            ...Bed2Plan::select('year')->distinct()->pluck('year')->map(fn (mixed $y): int => (int) $y)->all(),
            ...ReportingPeriod::select('year')->distinct()->pluck('year')->map(fn (mixed $y): int => (int) $y)->all(),
            (int) date('Y'),
            $year,
        ])->unique()->sortDesc()->values()->all();

        $quarterMonths = self::QUARTER_MONTHS;
        $monthShorts = self::MONTH_SHORT;
        $focusMonths = $selectedQuarter !== null ? self::QUARTER_MONTHS[$selectedQuarter] : [];
        $evidenceMonths = $selectedQuarter !== null ? self::QUARTER_MONTHS[$selectedQuarter] : range(1, 12);

        $approvedPlanIds = $approvedPlans->pluck('id')->filter()->values();
        $evidenceMovCount = $approvedPlanIds->isNotEmpty()
            ? MeansOfVerification::query()
                ->whereHas('monthlyReportItem', function ($itemQuery) use ($approvedPlanIds, $year, $evidenceMonths, $validatedOnly): void {
                    $itemQuery->whereIn('bed2_plan_id', $approvedPlanIds)
                        ->whereHas('monthlyReport', function ($reportQuery) use ($year, $evidenceMonths, $validatedOnly): void {
                            $reportQuery->where('year', $year)
                                ->whereIn('month', $evidenceMonths)
                                ->when($validatedOnly, fn ($q) => $q->where('status', 'evaluated'));
                        });
                })
                ->count()
            : 0;

        return compact(
            'year',
            'availableYears',
            'selectedQuarter',
            'quarterQueryParam',
            'validatedOnly',
            'quarterMonths',
            'monthShorts',
            'focusMonths',
            'evidenceMonths',
            'evidenceMovCount',
            'operatingUnits',
            'selectedOu',
            'selectedOuId',
            'ouQueryParam',
            'isAllOperatingUnits',
            'approvedFundSourceIds',
            'fundSources',
            'selectedFundSource',
            'selectedFundSourceId',
            'fundSourceQueryParam',
            'isConsolidatedFundSources',
            'isAnyConsolidatedMode',
            'approvedPlans',
            'bar1Rows',
            'bar1Summary',
            'isPmoOrExec',
        );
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
     * Determine whether the user can access cross-unit quarterly BAR-1 reports.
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
}
