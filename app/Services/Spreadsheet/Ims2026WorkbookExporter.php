<?php
#Ims2026WorkbookExporter.php
namespace App\Services\Spreadsheet;

use App\Http\Controllers\MonthlyReportController;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use Illuminate\Support\Collection;
class Ims2026WorkbookExporter
{
    /**
     * Build a formatted DBM BED Form No. 2 workbook matching IMS 2026 styling and formulas.
     *
     * @param  array<string, mixed>  $ctx
     */
    public function buildBed2Workbook(array $ctx): XlsxWorkbook
    {
        $workbook = new XlsxWorkbook;
        $sheet = $workbook->addSheet('BED-2 Physical Plan');
        $year = (int) $ctx['year'];
        $operatingUnit = $ctx['operatingUnit'] ?? null;
        $fundSource = $ctx['fundSource'] ?? null;
        $isAllOus = (bool) ($ctx['isAllOperatingUnits'] ?? false);
        $isMultiFund = (bool) ($ctx['isMultiFundSource'] ?? false);
        $statusFilter = $ctx['statusFilter'] ?? null;
        /** @var Collection<int, Bed2Plan> $plans */
        $plans = $ctx['plans'];
        /** @var Collection<int, array<string, mixed>> $signOffPairs */
        $signOffPairs = $ctx['signOffPairs'] ?? collect();
        $prefixCols = $isAllOus ? 2 : ($isMultiFund ? 1 : 0);
        // Core columns: PAP, Activity/Sub-Program, Sub-Group, Indicator, Mode (5)
        // + 4*(Jan,Feb,Mar,QTotal) (16) + Annual (1) + Status (1) + Remarks (1) = 24
        $totalCols = $prefixCols + 24;
        $widths = [];
        $col = 1;
        if ($isAllOus) {
            $widths[$col++] = 24;
            $widths[$col++] = 18;
        } elseif ($isMultiFund) {
            $widths[$col++] = 18;
        }
        $widths[$col++] = 22; // PAP
        $widths[$col++] = 24; // Activity
        $widths[$col++] = 20; // Sub-Group
        $widths[$col++] = 38; // Key Performance Indicator
        $widths[$col++] = 13; // Mode
        $mStartCol = $col;
        for ($i = 0; $i < 16; $i++) {
            $widths[$col++] = ($i % 4 === 3) ? 12 : 10;
        }
        $annualCol = $col++;
        $widths[$annualCol] = 14;
        $statusCol = $col++;
        $widths[$statusCol] = 16;
        $remarksCol = $col;
        $widths[$remarksCol] = 28;
        $sheet->setColumnWidths($widths);

        // Header block (Rows 1-3)
        $sheet->fillBannerRow(1, $totalCols, 'DEPARTMENT OF AGRICULTURE • BUREAU OF PLANT INDUSTRY (BPI)', XlsxWorkbook::STYLE_TITLE, 26);
        $scopeSubtitle = $isAllOus
            ? ($fundSource ? "[{$fundSource->code}] {$fundSource->name} — Banner Consolidated" : 'Bureau-Wide Consolidated (All Operating Units & Funding Sources)')
            : (($operatingUnit?->name ?? 'Operating Unit').($fundSource ? " • [{$fundSource->code}] {$fundSource->name}" : ' • All Funding Sources'));
        $sheet->fillBannerRow(2, $totalCols, "DBM BED FORM NO. 2 — PHYSICAL TARGET PLAN (FY {$year}) • {$scopeSubtitle}", XlsxWorkbook::STYLE_SUBTITLE, 21);

        $sheet->setText(1, 3, 'Operating Unit:', XlsxWorkbook::STYLE_META_LABEL);
        $ouLabel = $isAllOus
            ? 'All Covered Operating Units ('.($ctx['distinctOperatingUnitCount'] ?? 0).' Units)'
            : (($operatingUnit?->name ?? 'N/A').($operatingUnit?->code ? " ({$operatingUnit->code})" : ''));
        $sheet->setText(2, 3, $ouLabel, XlsxWorkbook::STYLE_META_VALUE);
        $sheet->mergeCells(2, 3, min($totalCols, 6), 3);

        $sheet->setText(7, 3, 'Funding Source:', XlsxWorkbook::STYLE_META_LABEL);
        $fsLabel = $fundSource
            ? "[{$fundSource->code}] {$fundSource->name}"
            : ($isMultiFund ? 'All Funding Sources (Consolidated)' : FundSource::DEFAULT_CODE);
        $sheet->setText(8, 3, $fsLabel, XlsxWorkbook::STYLE_META_VALUE);
        $sheet->mergeCells(8, 3, min($totalCols, 14), 3);

        $sheet->setText(15, 3, 'Filter & Scope:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setText(16, 3, ($statusFilter ? strtoupper($statusFilter) : 'ALL STATUSES')." • {$plans->count()} indicator(s)", XlsxWorkbook::STYLE_META_VALUE);
        $sheet->mergeCells(16, 3, $totalCols, 3);
        $sheet->styleRange(2, 3, $totalCols, 3, XlsxWorkbook::STYLE_META_VALUE);
        // Re-apply meta labels cleanly after styleRange
        $sheet->setText(1, 3, 'Operating Unit:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setText(7, 3, 'Funding Source:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setText(15, 3, 'Filter & Scope:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setRowHeight(3, 20);
        $sheet->setRowHeight(4, 8);

        // Two-row grouped table headers (Rows 5-6)
        $sheet->setRowHeight(5, 22);
        $sheet->setRowHeight(6, 20);
        $c = 1;
        $fixedHeaders = [];
        if ($isAllOus) {
            $fixedHeaders[] = 'Operating Unit';
            $fixedHeaders[] = 'Funding Source';
        } elseif ($isMultiFund) {
            $fixedHeaders[] = 'Funding Source';
        }
        array_push($fixedHeaders, 'Program / PAP', 'Activity / Sub-Program', 'Sub-Group', 'Key Performance Indicator', 'Mode');
        foreach ($fixedHeaders as $label) {
            $sheet->setText($c, 5, $label, XlsxWorkbook::STYLE_HEADER_DARK);
            $sheet->setText($c, 6, '', XlsxWorkbook::STYLE_HEADER_DARK);
            $sheet->mergeCells($c, 5, $c, 6);
            $c++;
        }

        $quarters = [
            ['Q1 TARGET', ['Jan', 'Feb', 'Mar', 'Q1 Total']],
            ['Q2 TARGET', ['Apr', 'May', 'Jun', 'Q2 Total']],
            ['Q3 TARGET', ['Jul', 'Aug', 'Sep', 'Q3 Total']],
            ['Q4 TARGET', ['Oct', 'Nov', 'Dec', 'Q4 Total']],
        ];
        foreach ($quarters as $qIndex => [$qTitle, $qCols]) {
            $qStart = $mStartCol + ($qIndex * 4);
            $qStyle = ($qIndex % 2 === 0) ? XlsxWorkbook::STYLE_HEADER_INDIGO : XlsxWorkbook::STYLE_HEADER_BLUE;
            for ($offset = 0; $offset < 4; $offset++) {
                $sheet->setText($qStart + $offset, 5, $offset === 0 ? $qTitle : '', $qStyle);
                $sheet->setText($qStart + $offset, 6, $qCols[$offset], $qStyle);
            }
            $sheet->mergeCells($qStart, 5, $qStart + 3, 5);
        }

        foreach ([$annualCol => 'Annual Target', $statusCol => 'Status', $remarksCol => 'Remarks'] as $tailCol => $tailLabel) {
            $tailStyle = $tailCol === $annualCol ? XlsxWorkbook::STYLE_HEADER_EMERALD : XlsxWorkbook::STYLE_HEADER_DARK;
            $sheet->setText($tailCol, 5, $tailLabel, $tailStyle);
            $sheet->setText($tailCol, 6, '', $tailStyle);
            $sheet->mergeCells($tailCol, 5, $tailCol, 6);
        }

        $sheet->freezeRows(6);

        $row = 7;
        $lastFsId = null;
        $lastOuId = null;
        $lastPapId = null;

        foreach ($plans as $plan) {
            if (($isAllOus || $isMultiFund) && (int) $plan->fund_source_id !== $lastFsId) {
                $fs = $plan->fundSource;
                $fsText = $fs ? "FUNDING SOURCE: [{$fs->code}] {$fs->name}" : 'FUNDING SOURCE: '.FundSource::DEFAULT_CODE;
                $sheet->fillBannerRow($row++, $totalCols, $fsText, XlsxWorkbook::STYLE_SECTION_FUNDSOURCE, 21);
                $lastFsId = (int) $plan->fund_source_id;
                $lastOuId = null;
                $lastPapId = null;
            }

            if ($isAllOus && (int) $plan->operating_unit_id !== $lastOuId) {
                $ou = $plan->operatingUnit;
                $ouText = $ou ? "Operating Unit: {$ou->name} ({$ou->code})" : 'Operating Unit';
                $sheet->fillBannerRow($row++, $totalCols, $ouText, XlsxWorkbook::STYLE_SECTION_OU, 20);
                $lastOuId = (int) $plan->operating_unit_id;
                $lastPapId = null;
            }

            if ((int) $plan->pap_id !== $lastPapId) {
                $papName = $plan->pap ? trim(($plan->pap->category ? "{$plan->pap->category} — " : '').$plan->pap->name) : 'Program / PAP';
                $sheet->fillBannerRow($row++, $totalCols, $papName, XlsxWorkbook::STYLE_SECTION_PAP, 19);
                $lastPapId = (int) $plan->pap_id;
            }

            $c = 1;
            if ($isAllOus) {
                $sheet->setText($c++, $row, $plan->operatingUnit?->code ?? 'N/A', XlsxWorkbook::STYLE_DATA_CENTER);
                $sheet->setText($c++, $row, $plan->fundSource?->code ?? FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_DATA_CENTER);
            } elseif ($isMultiFund) {
                $sheet->setText($c++, $row, $plan->fundSource?->code ?? FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_DATA_CENTER);
            }

            $sheet->setText($c++, $row, $plan->pap?->name ?? '', XlsxWorkbook::STYLE_DATA_TEXT);
            $activityLabel = trim(collect([
                $plan->performanceIndicator?->activity,
                $plan->performanceIndicator?->sub_program,
            ])->filter()->implode(' / '));
            $sheet->setText($c++, $row, $activityLabel, XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setText($c++, $row, $plan->performanceIndicator?->sub_group ?? '', XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setText($c++, $row, $plan->performanceIndicator?->name ?? '', XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
            $sheet->setText($c++, $row, $plan->isMaintainedTarget() ? 'Maintained' : 'Cumulative', XlsxWorkbook::STYLE_DATA_CENTER);

            $qTotalRefs = [];
            $qSumCached = 0.0;
            for ($q = 1; $q <= 4; $q++) {
                $mStartIdx = (($q - 1) * 3) + 1;
                $m1 = (float) $plan->{'m'.$mStartIdx.'_target'};
                $m2 = (float) $plan->{'m'.($mStartIdx + 1).'_target'};
                $m3 = (float) $plan->{'m'.($mStartIdx + 2).'_target'};
                $qTarget = (float) $plan->{"q{$q}_target"};

                $colM1 = $c;
                $sheet->setNumber($c++, $row, $m1);
                $sheet->setNumber($c++, $row, $m2);
                $colM3 = $c;
                $sheet->setNumber($c++, $row, $m3);

                $qCol = $c++;
                $qTotalRefs[] = XlsxWorkbook::cellRef($qCol, $row);
                if (! $plan->isMaintainedTarget() && abs(($m1 + $m2 + $m3) - $qTarget) < 0.01) {
                    $range = XlsxWorkbook::cellRef($colM1, $row).':'.XlsxWorkbook::cellRef($colM3, $row);
                    $sheet->setFormula($qCol, $row, "SUM({$range})", $qTarget, XlsxWorkbook::STYLE_DATA_NUM_BOLD);
                } else {
                    $sheet->setNumber($qCol, $row, $qTarget, XlsxWorkbook::STYLE_DATA_NUM_BOLD);
                }
                $qSumCached += $qTarget;
            }

            $annualTarget = (float) $plan->annual_target;
            if (! $plan->isMaintainedTarget() && abs($qSumCached - $annualTarget) < 0.01) {
                $sheet->setFormula($c++, $row, implode('+', $qTotalRefs), $annualTarget, XlsxWorkbook::STYLE_DATA_NUM_BOLD);
            } else {
                $sheet->setNumber($c++, $row, $annualTarget, XlsxWorkbook::STYLE_DATA_NUM_BOLD);
            }

            $sheet->setText($c++, $row, $plan->statusLabel(), XlsxWorkbook::STYLE_DATA_CENTER);
            $sheet->setText($c, $row, $plan->remarks ?? '', XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setRowHeight($row, 22);
            $row++;
        }

        // Signatory block on Sheet 1
        $row++;
        $latestApproved = $ctx['latestApprovedPlan'] ?? null;
        $preparedBy = $isAllOus ? 'Operating Unit Planning Officers (See Sheet 2)' : ($latestApproved?->submittedBy?->name ?? $operatingUnit?->reportingOfficer?->name ?? 'Planning Officer');
        $reviewedBy = $isAllOus ? 'Division Chiefs / Center Directors (See Sheet 2)' : ($latestApproved?->headApprovedBy?->name ?? $operatingUnit?->divisionChief?->name ?? 'Division Chief');
        $approvedBy = $latestApproved?->pmoApprovedBy?->name ?? 'PMO Evaluator / Director';
        $this->appendSignatoryBlock($sheet, $row, $totalCols, $preparedBy, $reviewedBy, $approvedBy);

        if ($isAllOus || $isMultiFund) {
            $summary = $workbook->addSheet('Summary & Sign-Off');
            $summary->setColumnWidths([1 => 30, 2 => 26, 3 => 14, 4 => 16, 5 => 18, 6 => 24, 7 => 24, 8 => 24]);
            $summary->fillBannerRow(1, 8, "DBM BED FORM NO. 2 — SIGN-OFF SUMMARY (FY {$year})", XlsxWorkbook::STYLE_TITLE, 25);
            $summary->fillBannerRow(2, 8, 'Consolidated submission & certification status across covered operating units and funding sources', XlsxWorkbook::STYLE_SUBTITLE, 20);
            $summary->setRowHeight(3, 8);

            $headers = ['Operating Unit', 'Funding Source', 'Indicators', 'Annual Target', 'Sign-Off Status', 'Planning Officer', 'Division Chief', 'PMO Approver'];
            foreach ($headers as $idx => $h) {
                $summary->setText($idx + 1, 4, $h, XlsxWorkbook::STYLE_HEADER_DARK);
            }
            $summary->setRowHeight(4, 22);
            $summary->freezeRows(4);

            $sRow = 5;
            foreach ($signOffPairs as $pair) {
                $ou = $pair['operating_unit'];
                $fs = $pair['fund_source'];
                $summary->setText(1, $sRow, $ou ? "{$ou->name} ({$ou->code})" : 'N/A', XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
                $summary->setText(2, $sRow, $fs ? "[{$fs->code}] {$fs->name}" : FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_DATA_TEXT);
                $summary->setNumber(3, $sRow, (int) ($pair['indicator_count'] ?? 0), XlsxWorkbook::STYLE_DATA_INT);
                $summary->setNumber(4, $sRow, (float) ($pair['annual_target'] ?? 0), XlsxWorkbook::STYLE_DATA_NUM);
                $summary->setText(5, $sRow, (string) ($pair['status_label'] ?? ''), XlsxWorkbook::STYLE_DATA_CENTER);
                $summary->setText(6, $sRow, (string) ($pair['submitted_by'] ?? ''), XlsxWorkbook::STYLE_DATA_TEXT);
                $summary->setText(7, $sRow, (string) ($pair['head_approved_by'] ?? ''), XlsxWorkbook::STYLE_DATA_TEXT);
                $summary->setText(8, $sRow, (string) ($pair['pmo_approved_by'] ?? ''), XlsxWorkbook::STYLE_DATA_TEXT);
                $summary->setRowHeight($sRow, 20);
                $sRow++;
            }
        }

        return $workbook;
    }

    /**
     * Build a formatted Monthly Physical Accomplishment & RCA workbook matching IMS 2026 columns and formulas.
     *
     * @param  array<string, mixed>  $ctx
     */
    public function buildMonthlyWorkbook(array $ctx): XlsxWorkbook
    {
        $workbook = new XlsxWorkbook;
        $year = (int) $ctx['year'];
        $month = (int) $ctx['month'];
        $monthName = (string) $ctx['monthName'];
        $sheet = $workbook->addSheet(substr($monthName, 0, 3)." {$year} Report");

        $selectedOu = $ctx['selectedOu'] ?? null;
        $selectedFundSource = $ctx['selectedFundSource'] ?? null;
        $isAllOus = (bool) ($ctx['isAllOperatingUnits'] ?? false);
        $isConsolidatedFunds = (bool) ($ctx['isConsolidatedFundSources'] ?? false);
        /** @var Collection<int, Bed2Plan> $approvedPlans */
        $approvedPlans = $ctx['approvedPlans'];
        $reportItemsByPlan = $ctx['reportItemsByPlan'];
        $otherMonthsActuals = $ctx['otherMonthsActuals'] ?? [];
        $consolidatedReportsByKey = $ctx['consolidatedReportsByKey'] ?? collect();
        $consolidatedReportsByFundSource = $ctx['consolidatedReportsByFundSource'] ?? collect();
        $monthlyReport = $ctx['monthlyReport'] ?? null;

        $prefixCols = $isAllOus ? 3 : ($isConsolidatedFunds ? 2 : 0);
        // Core: Program, Activity/Sub-Program, Sub-Group, Task/Step, KPI, Mode (6)
        // + Annual (4) + Monthly (4) + RCA (3) + MOV (1) = 18
        $totalCols = $prefixCols + 18;

        $widths = [];
        $c = 1;
        if ($isAllOus) {
            $widths[$c++] = 22;
            $widths[$c++] = 16;
            $widths[$c++] = 15;
        } elseif ($isConsolidatedFunds) {
            $widths[$c++] = 18;
            $widths[$c++] = 15;
        }
        $widths[$c++] = 20; // Program
        $widths[$c++] = 22; // Activity
        $widths[$c++] = 18; // Sub-group
        $widths[$c++] = 20; // Task
        $widths[$c++] = 38; // KPI
        $widths[$c++] = 13; // Mode
        for ($i = 0; $i < 8; $i++) {
            $widths[$c++] = 14;
        }
        $widths[$c++] = 26; // Root Cause
        $widths[$c++] = 24; // Correction
        $widths[$c++] = 26; // Corrective Action
        $widths[$c] = 11; // MOV Count
        $sheet->setColumnWidths($widths);

        $sheet->fillBannerRow(1, $totalCols, 'DEPARTMENT OF AGRICULTURE • BUREAU OF PLANT INDUSTRY (BPI)', XlsxWorkbook::STYLE_TITLE, 26);
        $scopeSubtitle = $isAllOus
            ? ($selectedFundSource ? "[{$selectedFundSource->code}] {$selectedFundSource->name} (Banner Consolidated)" : 'All Funding Sources (Bureau-Wide Consolidated)')
            : (($selectedOu?->name ?? 'Operating Unit').($isConsolidatedFunds ? ' • All Funding Sources' : ($selectedFundSource ? " • [{$selectedFundSource->code}]" : '')));
        $sheet->fillBannerRow(2, $totalCols, "MONTHLY PHYSICAL ACCOMPLISHMENT & RCA REPORT — ".strtoupper($monthName)." {$year} • {$scopeSubtitle}", XlsxWorkbook::STYLE_SUBTITLE, 21);

        $sheet->setText(1, 3, 'Period Covered:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setText(2, 3, "{$monthName} {$year}", XlsxWorkbook::STYLE_META_VALUE);
        $sheet->setText(5, 3, 'Scope:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setText(6, 3, "{$approvedPlans->count()} indicator(s)", XlsxWorkbook::STYLE_META_VALUE);
        $sheet->styleRange(2, 3, 4, 3, XlsxWorkbook::STYLE_META_VALUE);
        $sheet->styleRange(6, 3, $totalCols, 3, XlsxWorkbook::STYLE_META_VALUE);
        $sheet->mergeCells(2, 3, 4, 3);
        $sheet->mergeCells(6, 3, $totalCols, 3);
        $sheet->setText(1, 3, 'Period Covered:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setText(5, 3, 'Scope:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setRowHeight(3, 20);
        $sheet->setRowHeight(4, 8);

        // Headers Rows 5-6
        $sheet->setRowHeight(5, 22);
        $sheet->setRowHeight(6, 22);
        $col = 1;
        $fixed = [];
        if ($isAllOus) {
            array_push($fixed, 'Operating Unit', 'Funding Source', 'Report Status');
        } elseif ($isConsolidatedFunds) {
            array_push($fixed, 'Funding Source', 'Report Status');
        }
        array_push($fixed, 'Program / PAP', 'Activity / Sub-Activity', 'Sub-Group', 'Task / Step', 'Key Performance Indicator', 'Mode');
        foreach ($fixed as $label) {
            $sheet->setText($col, 5, $label, XlsxWorkbook::STYLE_HEADER_DARK);
            $sheet->setText($col, 6, '', XlsxWorkbook::STYLE_HEADER_DARK);
            $sheet->mergeCells($col, 5, $col, 6);
            $col++;
        }

        $groups = [
            ['ANNUAL / YTD PERFORMANCE', XlsxWorkbook::STYLE_HEADER_INDIGO, ['Annual Target', 'YTD Accomp', 'Annual % Accomp', 'Annual Variance']],
            [strtoupper($monthName)." {$year} PERFORMANCE", XlsxWorkbook::STYLE_HEADER_BLUE, ["{$monthName} Target", "{$monthName} Accomp", 'Monthly % Accomp', 'Monthly Variance']],
            ['ROOT CAUSE ANALYSIS & VERIFICATION', XlsxWorkbook::STYLE_HEADER_AMBER, ['Root Cause', 'Immediate Correction', 'Corrective Action', 'MOV Count']],
        ];
        foreach ($groups as [$title, $hStyle, $subHeaders]) {
            $gStart = $col;
            foreach ($subHeaders as $i => $sub) {
                $sheet->setText($gStart + $i, 5, $i === 0 ? $title : '', $hStyle);
                $sheet->setText($gStart + $i, 6, $sub, $hStyle);
            }
            $sheet->mergeCells($gStart, 5, $gStart + count($subHeaders) - 1, 5);
            $col += count($subHeaders);
        }
        $sheet->freezeRows(6);

        $row = 7;
        $lastFsId = null;
        $lastOuId = null;

        foreach ($approvedPlans as $plan) {
            if (($isAllOus || $isConsolidatedFunds) && (int) $plan->fund_source_id !== $lastFsId) {
                $fs = $plan->fundSource;
                $sheet->fillBannerRow($row++, $totalCols, $fs ? "FUNDING SOURCE: [{$fs->code}] {$fs->name}" : 'FUNDING SOURCE: '.FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_SECTION_FUNDSOURCE, 21);
                $lastFsId = (int) $plan->fund_source_id;
                $lastOuId = null;
            }
            if ($isAllOus && (int) $plan->operating_unit_id !== $lastOuId) {
                $ou = $plan->operatingUnit;
                $sheet->fillBannerRow($row++, $totalCols, $ou ? "Operating Unit: {$ou->name} ({$ou->code})" : 'Operating Unit', XlsxWorkbook::STYLE_SECTION_OU, 20);
                $lastOuId = (int) $plan->operating_unit_id;
            }

            $item = $reportItemsByPlan->get($plan->id);
            $monthlyTarget = (float) $plan->{"m{$month}_target"};
            $monthlyActual = $item ? (float) $item->actual : 0.0;
            $annualTarget = (float) $plan->annual_target;
            $isMaintained = $plan->isMaintainedTarget();
            $annualActual = $isMaintained
                ? $monthlyActual
                : (((float) ($otherMonthsActuals[$plan->id] ?? 0.0)) + $monthlyActual);
            $needsRca = MonthlyReportController::requiresRootCauseAnalysis($monthlyTarget, $monthlyActual, $annualTarget, $annualActual, $isMaintained);

            $c = 1;
            if ($isAllOus) {
                $pairReport = $consolidatedReportsByKey->get("{$plan->operating_unit_id}:{$plan->fund_source_id}");
                $sheet->setText($c++, $row, $plan->operatingUnit?->code ?? 'N/A', XlsxWorkbook::STYLE_DATA_CENTER);
                $sheet->setText($c++, $row, $plan->fundSource?->code ?? FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_DATA_CENTER);
                $sheet->setText($c++, $row, strtoupper(str_replace('_', ' ', $pairReport?->status ?? 'not_started')), XlsxWorkbook::STYLE_DATA_CENTER);
            } elseif ($isConsolidatedFunds) {
                $fsReport = $consolidatedReportsByFundSource->get($plan->fund_source_id);
                $sheet->setText($c++, $row, $plan->fundSource?->code ?? FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_DATA_CENTER);
                $sheet->setText($c++, $row, strtoupper(str_replace('_', ' ', $fsReport?->status ?? 'not_started')), XlsxWorkbook::STYLE_DATA_CENTER);
            }

            $sheet->setText($c++, $row, $plan->pap?->category ?: ($plan->pap?->name ?? ''), XlsxWorkbook::STYLE_DATA_TEXT);
            $act = trim(collect([$plan->performanceIndicator?->activity, $plan->performanceIndicator?->sub_program])->filter()->implode(' / '));
            $sheet->setText($c++, $row, $act, XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setText($c++, $row, $plan->performanceIndicator?->sub_group ?? '', XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setText($c++, $row, $plan->performanceIndicator?->sub_activity ?? '', XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setText($c++, $row, $plan->performanceIndicator?->name ?? '', XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
            $sheet->setText($c++, $row, $isMaintained ? 'Maintained' : 'Cumulative', XlsxWorkbook::STYLE_DATA_CENTER);

            // Annual 4 cols
            $annTgtCol = $c++;
            $annActCol = $c++;
            $annPctCol = $c++;
            $annVarCol = $c++;
            $sheet->setNumber($annTgtCol, $row, $annualTarget);
            $sheet->setNumber($annActCol, $row, $annualActual, XlsxWorkbook::STYLE_DATA_NUM_BOLD);

            $annTgtRef = XlsxWorkbook::cellRef($annTgtCol, $row);
            $annActRef = XlsxWorkbook::cellRef($annActCol, $row);
            $annRatio = $annualTarget > 0 ? ($annualActual / $annualTarget) : 0.0;
            $annPctStyle = $annualTarget <= 0 ? XlsxWorkbook::STYLE_DATA_PCT : ($annRatio >= 1.0 ? XlsxWorkbook::STYLE_DATA_PCT_GOOD : XlsxWorkbook::STYLE_DATA_PCT_BAD);
            $sheet->setFormula($annPctCol, $row, "IF({$annTgtRef}>0,{$annActRef}/{$annTgtRef},0)", $annRatio, $annPctStyle);

            $annVar = $annualActual - $annualTarget;
            $annVarStyle = $annVar >= -0.0001 ? XlsxWorkbook::STYLE_DATA_VAR_POS : XlsxWorkbook::STYLE_DATA_VAR_NEG;
            $sheet->setFormula($annVarCol, $row, "{$annActRef}-{$annTgtRef}", $annVar, $annVarStyle);

            // Monthly 4 cols
            $mTgtCol = $c++;
            $mActCol = $c++;
            $mPctCol = $c++;
            $mVarCol = $c++;
            $sheet->setNumber($mTgtCol, $row, $monthlyTarget);
            $sheet->setNumber($mActCol, $row, $monthlyActual, XlsxWorkbook::STYLE_DATA_NUM_BOLD);

            $mTgtRef = XlsxWorkbook::cellRef($mTgtCol, $row);
            $mActRef = XlsxWorkbook::cellRef($mActCol, $row);
            $mRatio = $monthlyTarget > 0 ? ($monthlyActual / $monthlyTarget) : 0.0;
            $mPctStyle = $monthlyTarget <= 0 ? XlsxWorkbook::STYLE_DATA_PCT : ($mRatio >= 1.0 ? XlsxWorkbook::STYLE_DATA_PCT_GOOD : XlsxWorkbook::STYLE_DATA_PCT_BAD);
            $sheet->setFormula($mPctCol, $row, "IF({$mTgtRef}>0,{$mActRef}/{$mTgtRef},0)", $mRatio, $mPctStyle);

            $mVar = $monthlyActual - $monthlyTarget;
            $mVarStyle = $mVar >= -0.0001 ? XlsxWorkbook::STYLE_DATA_VAR_POS : XlsxWorkbook::STYLE_DATA_VAR_NEG;
            $sheet->setFormula($mVarCol, $row, "{$mActRef}-{$mTgtRef}", $mVar, $mVarStyle);

            // RCA 3 cols + MOV Count
            $rcText = $item?->root_cause ?: ($needsRca ? '' : 'GOOD');
            $corrText = $item?->immediate_correction ?: ($needsRca ? '' : 'GOOD');
            $prevText = $item?->preventative_action ?: ($needsRca ? '' : 'GOOD');
            $sheet->setText($c++, $row, $rcText, $rcText === 'GOOD' ? XlsxWorkbook::STYLE_RCA_GOOD : XlsxWorkbook::STYLE_RCA_ALERT);
            $sheet->setText($c++, $row, $corrText, $corrText === 'GOOD' ? XlsxWorkbook::STYLE_RCA_GOOD : XlsxWorkbook::STYLE_RCA_ALERT);
            $sheet->setText($c++, $row, $prevText, $prevText === 'GOOD' ? XlsxWorkbook::STYLE_RCA_GOOD : XlsxWorkbook::STYLE_RCA_ALERT);
            $sheet->setNumber($c, $row, $item?->meansOfVerification?->count() ?? 0, XlsxWorkbook::STYLE_DATA_INT);

            $sheet->setRowHeight($row, 24);
            $row++;
        }

        $row++;
        $preparedBy = $monthlyReport?->submittedBy?->name ?? $selectedOu?->reportingOfficer?->name ?? 'Planning Officer';
        $reviewedBy = $monthlyReport?->headApprovedBy?->name ?? $selectedOu?->divisionChief?->name ?? 'Division Chief';
        $approvedBy = $monthlyReport?->evaluatedBy?->name ?? 'PMO Evaluator';
        $this->appendSignatoryBlock($sheet, $row, $totalCols, $preparedBy, $reviewedBy, $approvedBy);

        if ($isAllOus || $isConsolidatedFunds) {
            $summary = $workbook->addSheet('Unit Status Summary');
            $summary->setColumnWidths([1 => 30, 2 => 26, 3 => 16, 4 => 14, 5 => 14, 6 => 24, 7 => 24]);
            $summary->fillBannerRow(1, 7, "MONTHLY SUBMISSION STATUS — ".strtoupper($monthName)." {$year}", XlsxWorkbook::STYLE_TITLE, 25);
            $summary->fillBannerRow(2, 7, 'Report workflow & MOV completeness across operating units and funding sources', XlsxWorkbook::STYLE_SUBTITLE, 20);
            $summary->setRowHeight(3, 8);

            $headers = ['Operating Unit', 'Funding Source', 'Report Status', 'Indicators', 'MOV Files', 'Submitted By', 'Validated By'];
            foreach ($headers as $idx => $h) {
                $summary->setText($idx + 1, 4, $h, XlsxWorkbook::STYLE_HEADER_DARK);
            }
            $summary->setRowHeight(4, 22);
            $summary->freezeRows(4);

            $pairs = $approvedPlans
                ->unique(fn (Bed2Plan $p): string => "{$p->operating_unit_id}:{$p->fund_source_id}")
                ->values();

            $sRow = 5;
            foreach ($pairs as $pairPlan) {
                $pairPlans = $approvedPlans->filter(
                    fn (Bed2Plan $p): bool => (int) $p->operating_unit_id === (int) $pairPlan->operating_unit_id
                        && (int) $p->fund_source_id === (int) $pairPlan->fund_source_id
                );
                /** @var MonthlyReport|null $rep */
                $rep = $isAllOus
                    ? $consolidatedReportsByKey->get("{$pairPlan->operating_unit_id}:{$pairPlan->fund_source_id}")
                    : $consolidatedReportsByFundSource->get($pairPlan->fund_source_id);

                $movTotal = $pairPlans->sum(fn (Bed2Plan $p): int => $reportItemsByPlan->get($p->id)?->meansOfVerification?->count() ?? 0);
                $ou = $pairPlan->operatingUnit;
                $fs = $pairPlan->fundSource;

                $summary->setText(1, $sRow, $ou ? "{$ou->name} ({$ou->code})" : 'N/A', XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
                $summary->setText(2, $sRow, $fs ? "[{$fs->code}] {$fs->name}" : FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_DATA_TEXT);
                $summary->setText(3, $sRow, strtoupper(str_replace('_', ' ', $rep?->status ?? 'not_started')), XlsxWorkbook::STYLE_DATA_CENTER);
                $summary->setNumber(4, $sRow, $pairPlans->count(), XlsxWorkbook::STYLE_DATA_INT);
                $summary->setNumber(5, $sRow, $movTotal, XlsxWorkbook::STYLE_DATA_INT);
                $summary->setText(6, $sRow, $rep?->submittedBy?->name ?? '—', XlsxWorkbook::STYLE_DATA_TEXT);
                $summary->setText(7, $sRow, $rep?->evaluatedBy?->name ?? '—', XlsxWorkbook::STYLE_DATA_TEXT);
                $summary->setRowHeight($sRow, 20);
                $sRow++;
            }
        }

        return $workbook;
    }

    /**
     * Build a formatted DBM BAR Form No. 1 Quarterly Physical Accomplishment workbook.
     *
     * @param  array<string, mixed>  $ctx
     */
    public function buildQuarterlyBar1Workbook(array $ctx): XlsxWorkbook
    {
        $workbook = new XlsxWorkbook;
        $year = (int) $ctx['year'];
        $selectedQuarter = $ctx['selectedQuarter'] ?? null;
        $qLabel = $selectedQuarter ? "Q{$selectedQuarter}" : 'Full Year';
        $sheet = $workbook->addSheet("BAR-1 FY{$year} {$qLabel}");

        $isAllOus = (bool) ($ctx['isAllOperatingUnits'] ?? false);
        $isConsolidatedFunds = (bool) ($ctx['isConsolidatedFundSources'] ?? false);
        $selectedOu = $ctx['selectedOu'] ?? null;
        $selectedFundSource = $ctx['selectedFundSource'] ?? null;
        $validatedOnly = (bool) ($ctx['validatedOnly'] ?? false);
        $monthShorts = $ctx['monthShorts'] ?? [];
        $focusMonths = $ctx['focusMonths'] ?? [];
        /** @var Collection<int, array<string, mixed>> $bar1Rows */
        $bar1Rows = $ctx['bar1Rows'];

        $prefixCols = $isAllOus ? 2 : ($isConsolidatedFunds ? 1 : 0);
        // Full Year: Identity (4: Program/Activity, Sub-group/Task, KPI, Mode) + Annual Target (1) + 4*3 Quarters (12) + YTD (4) + Remarks (1) = 22
        // Focus Quarter: Identity (3: Program/Activity/Sub-group, KPI, Mode) + 3 Months (3) + Quarter (4) + YTD (4) + Remarks (1) = 15
        $coreCols = $selectedQuarter === null ? 22 : 15;
        $totalCols = $prefixCols + $coreCols;

        $widths = [];
        $c = 1;
        if ($isAllOus) {
            $widths[$c++] = 22;
            $widths[$c++] = 16;
        } elseif ($isConsolidatedFunds) {
            $widths[$c++] = 18;
        }

        if ($selectedQuarter === null) {
            $widths[$c++] = 24; // Program / Activity
            $widths[$c++] = 22; // Sub-group / Task
            $widths[$c++] = 38; // KPI
            $widths[$c++] = 13; // Mode
            $widths[$c++] = 14; // Annual Target
            for ($i = 0; $i < 16; $i++) {
                $widths[$c++] = 12;
            }
            $widths[$c] = 30; // Remarks
        } else {
            $widths[$c++] = 26; // Program / Activity / Sub-group
            $widths[$c++] = 38; // KPI
            $widths[$c++] = 13; // Mode
            for ($i = 0; $i < 11; $i++) {
                $widths[$c++] = 12;
            }
            $widths[$c] = 30; // Remarks
        }
        $sheet->setColumnWidths($widths);

        $sheet->fillBannerRow(1, $totalCols, 'DEPARTMENT OF AGRICULTURE • BUREAU OF PLANT INDUSTRY (BPI)', XlsxWorkbook::STYLE_TITLE, 26);
        $scopeSubtitle = $isAllOus
            ? ($selectedFundSource ? "[{$selectedFundSource->code}] {$selectedFundSource->name} (Banner Consolidated)" : 'Bureau-Wide Consolidated')
            : (($selectedOu?->name ?? 'Operating Unit').($isConsolidatedFunds ? ' • All Funding Sources' : ($selectedFundSource ? " • [{$selectedFundSource->code}]" : '')));
        $sheet->fillBannerRow(2, $totalCols, "DBM BAR FORM NO. 1 — QUARTERLY PHYSICAL REPORT OF OPERATION (FY {$year} • {$qLabel}) • {$scopeSubtitle}", XlsxWorkbook::STYLE_SUBTITLE, 21);

        $sheet->setText(1, 3, 'Data Scope:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setText(2, 3, $validatedOnly ? 'PMO Validated Reports Only' : 'All Saved & Validated Monthly Reports', XlsxWorkbook::STYLE_META_VALUE);
        $sheet->setText(6, 3, 'Indicators:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setText(7, 3, "{$bar1Rows->count()} indicator(s)", XlsxWorkbook::STYLE_META_VALUE);
        $sheet->styleRange(2, 3, 5, 3, XlsxWorkbook::STYLE_META_VALUE);
        $sheet->styleRange(7, 3, $totalCols, 3, XlsxWorkbook::STYLE_META_VALUE);
        $sheet->mergeCells(2, 3, 5, 3);
        $sheet->mergeCells(7, 3, $totalCols, 3);
        $sheet->setText(1, 3, 'Data Scope:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setText(6, 3, 'Indicators:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->setRowHeight(3, 20);
        $sheet->setRowHeight(4, 8);

        // Headers Rows 5-6
        $sheet->setRowHeight(5, 22);
        $sheet->setRowHeight(6, 22);
        $col = 1;
        $fixed = [];
        if ($isAllOus) {
            array_push($fixed, 'Operating Unit', 'Funding Source');
        } elseif ($isConsolidatedFunds) {
            $fixed[] = 'Funding Source';
        }

        if ($selectedQuarter === null) {
            array_push($fixed, 'Program / Activity', 'Sub-Group / Task', 'Key Performance Indicator', 'Mode', 'Annual Target');
        } else {
            array_push($fixed, 'Program / Activity / Sub-Group', 'Key Performance Indicator', 'Mode');
        }
        foreach ($fixed as $label) {
            $sheet->setText($col, 5, $label, XlsxWorkbook::STYLE_HEADER_DARK);
            $sheet->setText($col, 6, '', XlsxWorkbook::STYLE_HEADER_DARK);
            $sheet->mergeCells($col, 5, $col, 6);
            $col++;
        }

        if ($selectedQuarter === null) {
            for ($q = 1; $q <= 4; $q++) {
                $qStyle = ($q % 2 === 1) ? XlsxWorkbook::STYLE_HEADER_INDIGO : XlsxWorkbook::STYLE_HEADER_BLUE;
                $sheet->setText($col, 5, "QUARTER {$q} (Q{$q})", $qStyle);
                $sheet->setText($col + 1, 5, '', $qStyle);
                $sheet->setText($col + 2, 5, '', $qStyle);
                $sheet->mergeCells($col, 5, $col + 2, 5);
                $sheet->setText($col, 6, 'Target', $qStyle);
                $sheet->setText($col + 1, 6, 'Actual', $qStyle);
                $sheet->setText($col + 2, 6, 'Variance', $qStyle);
                $col += 3;
            }
            $sheet->setText($col, 5, 'TOTAL / YTD ACCOMPLISHMENT', XlsxWorkbook::STYLE_HEADER_EMERALD);
            for ($i = 1; $i < 4; $i++) {
                $sheet->setText($col + $i, 5, '', XlsxWorkbook::STYLE_HEADER_EMERALD);
            }
            $sheet->mergeCells($col, 5, $col + 3, 5);
            foreach (['YTD Target', 'YTD Actual', '% Accomp', 'YTD Variance'] as $i => $sub) {
                $sheet->setText($col + $i, 6, $sub, XlsxWorkbook::STYLE_HEADER_EMERALD);
            }
            $col += 4;
        } else {
            $mHeaderStart = $col;
            foreach ($focusMonths as $idx => $mNum) {
                $sheet->setText($col + $idx, 5, $idx === 0 ? "Q{$selectedQuarter} MONTHLY ACTUALS" : '', XlsxWorkbook::STYLE_HEADER_BLUE);
                $sheet->setText($col + $idx, 6, $monthShorts[$mNum] ?? "M{$mNum}", XlsxWorkbook::STYLE_HEADER_BLUE);
            }
            $sheet->mergeCells($mHeaderStart, 5, $mHeaderStart + 2, 5);
            $col += 3;

            $sheet->setText($col, 5, "Q{$selectedQuarter} ACCOMPLISHMENT", XlsxWorkbook::STYLE_HEADER_INDIGO);
            for ($i = 1; $i < 4; $i++) {
                $sheet->setText($col + $i, 5, '', XlsxWorkbook::STYLE_HEADER_INDIGO);
            }
            $sheet->mergeCells($col, 5, $col + 3, 5);
            foreach (['Target', 'Actual', '% Accomp', 'Variance'] as $i => $sub) {
                $sheet->setText($col + $i, 6, $sub, XlsxWorkbook::STYLE_HEADER_INDIGO);
            }
            $col += 4;

            $sheet->setText($col, 5, "YTD THROUGH Q{$selectedQuarter}", XlsxWorkbook::STYLE_HEADER_EMERALD);
            for ($i = 1; $i < 4; $i++) {
                $sheet->setText($col + $i, 5, '', XlsxWorkbook::STYLE_HEADER_EMERALD);
            }
            $sheet->mergeCells($col, 5, $col + 3, 5);
            foreach (['YTD Target', 'YTD Actual', 'YTD %', 'YTD Variance'] as $i => $sub) {
                $sheet->setText($col + $i, 6, $sub, XlsxWorkbook::STYLE_HEADER_EMERALD);
            }
            $col += 4;
        }

        $sheet->setText($col, 5, 'Remarks / RCA', XlsxWorkbook::STYLE_HEADER_AMBER);
        $sheet->setText($col, 6, '', XlsxWorkbook::STYLE_HEADER_AMBER);
        $sheet->mergeCells($col, 5, $col, 6);
        $sheet->freezeRows(6);

        $row = 7;
        $lastFsId = null;
        $lastOuId = null;

        foreach ($bar1Rows as $item) {
            /** @var Bed2Plan $plan */
            $plan = $item['plan'];
            if (($isAllOus || $isConsolidatedFunds) && (int) $plan->fund_source_id !== $lastFsId) {
                $fs = $plan->fundSource;
                $sheet->fillBannerRow($row++, $totalCols, $fs ? "FUNDING SOURCE: [{$fs->code}] {$fs->name}" : 'FUNDING SOURCE: '.FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_SECTION_FUNDSOURCE, 21);
                $lastFsId = (int) $plan->fund_source_id;
                $lastOuId = null;
            }
            if ($isAllOus && (int) $plan->operating_unit_id !== $lastOuId) {
                $ou = $plan->operatingUnit;
                $sheet->fillBannerRow($row++, $totalCols, $ou ? "Operating Unit: {$ou->name} ({$ou->code})" : 'Operating Unit', XlsxWorkbook::STYLE_SECTION_OU, 20);
                $lastOuId = (int) $plan->operating_unit_id;
            }

            $c = 1;
            if ($isAllOus) {
                $sheet->setText($c++, $row, $plan->operatingUnit?->code ?? 'N/A', XlsxWorkbook::STYLE_DATA_CENTER);
                $sheet->setText($c++, $row, $plan->fundSource?->code ?? FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_DATA_CENTER);
            } elseif ($isConsolidatedFunds) {
                $sheet->setText($c++, $row, $plan->fundSource?->code ?? FundSource::DEFAULT_CODE, XlsxWorkbook::STYLE_DATA_CENTER);
            }

            $isMaintained = (bool) $item['is_maintained'];
            $papActivity = trim(collect([$plan->pap?->category ?: $plan->pap?->name, $plan->performanceIndicator?->activity])->filter()->implode(' • '));
            $subTask = trim(collect([$plan->performanceIndicator?->sub_program, $plan->performanceIndicator?->sub_group, $plan->performanceIndicator?->sub_activity])->filter()->implode(' / '));

            if ($selectedQuarter === null) {
                $sheet->setText($c++, $row, $papActivity, XlsxWorkbook::STYLE_DATA_TEXT);
                $sheet->setText($c++, $row, $subTask, XlsxWorkbook::STYLE_DATA_TEXT);
                $sheet->setText($c++, $row, $plan->performanceIndicator?->name ?? '', XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
                $sheet->setText($c++, $row, $isMaintained ? 'Maintained' : 'Cumulative', XlsxWorkbook::STYLE_DATA_CENTER);
                $sheet->setNumber($c++, $row, (float) $plan->annual_target, XlsxWorkbook::STYLE_DATA_NUM_BOLD);

                $qActRefs = [];
                for ($q = 1; $q <= 4; $q++) {
                    $qd = $item['quarters'][$q];
                    $qTgtCol = $c++;
                    $qActCol = $c++;
                    $qVarCol = $c++;
                    $sheet->setNumber($qTgtCol, $row, (float) $qd['target']);
                    $sheet->setNumber($qActCol, $row, (float) $qd['actual'], XlsxWorkbook::STYLE_DATA_NUM_BOLD);
                    $qTgtRef = XlsxWorkbook::cellRef($qTgtCol, $row);
                    $qActRef = XlsxWorkbook::cellRef($qActCol, $row);
                    $qActRefs[] = $qActRef;
                    $qVar = (float) $qd['variance'];
                    $qVarStyle = $qVar >= -0.0001 ? XlsxWorkbook::STYLE_DATA_VAR_POS : XlsxWorkbook::STYLE_DATA_VAR_NEG;
                    $sheet->setFormula($qVarCol, $row, "{$qActRef}-{$qTgtRef}", $qVar, $qVarStyle);
                }

                $ytdTgtCol = $c++;
                $ytdActCol = $c++;
                $ytdPctCol = $c++;
                $ytdVarCol = $c++;
                $ytdTgt = (float) $item['ytd_target'];
                $ytdAct = (float) $item['ytd_actual'];
                $sheet->setNumber($ytdTgtCol, $row, $ytdTgt);
                if (! $isMaintained) {
                    $sheet->setFormula($ytdActCol, $row, implode('+', $qActRefs), $ytdAct, XlsxWorkbook::STYLE_DATA_NUM_BOLD);
                } else {
                    // Maintained indicators use Selected-Month / latest reported month actual (never summed).
                    $sheet->setNumber($ytdActCol, $row, $ytdAct, XlsxWorkbook::STYLE_DATA_NUM_BOLD);
                }
                $ytdTgtRef = XlsxWorkbook::cellRef($ytdTgtCol, $row);
                $ytdActRef = XlsxWorkbook::cellRef($ytdActCol, $row);
                $ytdRatio = $ytdTgt > 0 ? ($ytdAct / $ytdTgt) : 0.0;
                $ytdPctStyle = $ytdTgt <= 0 ? XlsxWorkbook::STYLE_DATA_PCT : ($ytdRatio >= 1.0 ? XlsxWorkbook::STYLE_DATA_PCT_GOOD : XlsxWorkbook::STYLE_DATA_PCT_BAD);
                $sheet->setFormula($ytdPctCol, $row, "IF({$ytdTgtRef}>0,{$ytdActRef}/{$ytdTgtRef},0)", $ytdRatio, $ytdPctStyle);

                $ytdVar = (float) $item['ytd_variance'];
                $ytdVarStyle = $ytdVar >= -0.0001 ? XlsxWorkbook::STYLE_DATA_VAR_POS : XlsxWorkbook::STYLE_DATA_VAR_NEG;
                $sheet->setFormula($ytdVarCol, $row, "{$ytdActRef}-{$ytdTgtRef}", $ytdVar, $ytdVarStyle);
            } else {
                $fullContext = trim(collect([$papActivity, $subTask])->filter()->implode(' • '));
                $sheet->setText($c++, $row, $fullContext, XlsxWorkbook::STYLE_DATA_TEXT);
                $sheet->setText($c++, $row, $plan->performanceIndicator?->name ?? '', XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
                $sheet->setText($c++, $row, $isMaintained ? 'Maintained' : 'Cumulative', XlsxWorkbook::STYLE_DATA_CENTER);

                $mFirstCol = $c;
                foreach ($focusMonths as $mNum) {
                    $mVal = $item['monthly_actuals'][$mNum] ?? 0.0;
                    $sheet->setNumber($c++, $row, (float) ($mVal ?? 0.0));
                }
                $mLastCol = $c - 1;

                $qTgtCol = $c++;
                $qActCol = $c++;
                $qPctCol = $c++;
                $qVarCol = $c++;
                $qTgt = (float) $item['focus_target'];
                $qAct = (float) $item['focus_actual'];
                $sheet->setNumber($qTgtCol, $row, $qTgt);
                if (! $isMaintained) {
                    $mRange = XlsxWorkbook::cellRef($mFirstCol, $row).':'.XlsxWorkbook::cellRef($mLastCol, $row);
                    $sheet->setFormula($qActCol, $row, "SUM({$mRange})", $qAct, XlsxWorkbook::STYLE_DATA_NUM_BOLD);
                } else {
                    // Maintained indicators use Selected-Month / latest reported month inside the quarter.
                    $sheet->setNumber($qActCol, $row, $qAct, XlsxWorkbook::STYLE_DATA_NUM_BOLD);
                }
                $qTgtRef = XlsxWorkbook::cellRef($qTgtCol, $row);
                $qActRef = XlsxWorkbook::cellRef($qActCol, $row);
                $qRatio = $qTgt > 0 ? ($qAct / $qTgt) : 0.0;
                $qPctStyle = $qTgt <= 0 ? XlsxWorkbook::STYLE_DATA_PCT : ($qRatio >= 1.0 ? XlsxWorkbook::STYLE_DATA_PCT_GOOD : XlsxWorkbook::STYLE_DATA_PCT_BAD);
                $sheet->setFormula($qPctCol, $row, "IF({$qTgtRef}>0,{$qActRef}/{$qTgtRef},0)", $qRatio, $qPctStyle);

                $qVar = (float) $item['focus_variance'];
                $qVarStyle = $qVar >= -0.0001 ? XlsxWorkbook::STYLE_DATA_VAR_POS : XlsxWorkbook::STYLE_DATA_VAR_NEG;
                $sheet->setFormula($qVarCol, $row, "{$qActRef}-{$qTgtRef}", $qVar, $qVarStyle);

                $ytdTgtCol = $c++;
                $ytdActCol = $c++;
                $ytdPctCol = $c++;
                $ytdVarCol = $c++;
                $ytdTgt = (float) $item['ytd_target'];
                $ytdAct = (float) $item['ytd_actual'];
                $sheet->setNumber($ytdTgtCol, $row, $ytdTgt);
                $sheet->setNumber($ytdActCol, $row, $ytdAct, XlsxWorkbook::STYLE_DATA_NUM_BOLD);
                $ytdTgtRef = XlsxWorkbook::cellRef($ytdTgtCol, $row);
                $ytdActRef = XlsxWorkbook::cellRef($ytdActCol, $row);
                $ytdRatio = $ytdTgt > 0 ? ($ytdAct / $ytdTgt) : 0.0;
                $ytdPctStyle = $ytdTgt <= 0 ? XlsxWorkbook::STYLE_DATA_PCT : ($ytdRatio >= 1.0 ? XlsxWorkbook::STYLE_DATA_PCT_GOOD : XlsxWorkbook::STYLE_DATA_PCT_BAD);
                $sheet->setFormula($ytdPctCol, $row, "IF({$ytdTgtRef}>0,{$ytdActRef}/{$ytdTgtRef},0)", $ytdRatio, $ytdPctStyle);

                $ytdVar = (float) $item['ytd_variance'];
                $ytdVarStyle = $ytdVar >= -0.0001 ? XlsxWorkbook::STYLE_DATA_VAR_POS : XlsxWorkbook::STYLE_DATA_VAR_NEG;
                $sheet->setFormula($ytdVarCol, $row, "{$ytdActRef}-{$ytdTgtRef}", $ytdVar, $ytdVarStyle);
            }

            $remarksText = trim((string) ($item['remarks_summary'] ?? ''));
            $hasSlippage = (bool) ($item['has_slippage'] ?? false);
            $remarksStyle = $remarksText !== ''
                ? XlsxWorkbook::STYLE_RCA_ALERT
                : ($hasSlippage ? XlsxWorkbook::STYLE_RCA_ALERT : XlsxWorkbook::STYLE_RCA_GOOD);
            $sheet->setText($c, $row, $remarksText !== '' ? $remarksText : ($hasSlippage ? 'Pending RCA' : 'ON TRACK'), $remarksStyle);

            $sheet->setRowHeight($row, 24);
            $row++;
        }

        $row++;
        $this->appendSignatoryBlock(
            $sheet,
            $row,
            $totalCols,
            'Planning Officer / Focal Person',
            'Division Chief / PMO Evaluator',
            'Director, Bureau of Plant Industry'
        );

        return $workbook;
    }

    private function appendSignatoryBlock(
        XlsxSheet $sheet,
        int $startRow,
        int $totalCols,
        string $preparedBy,
        string $reviewedBy,
        string $approvedBy,
    ): void {
        $third = max(2, intdiv($totalCols, 3));
        $c1End = $third;
        $c2Start = $c1End + 1;
        $c2End = min($totalCols - 1, $c1End + $third);
        $c3Start = $c2End + 1;

        $sheet->setText(1, $startRow, 'Prepared by:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->mergeCells(1, $startRow, $c1End, $startRow);
        $sheet->setText($c2Start, $startRow, 'Reviewed by:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->mergeCells($c2Start, $startRow, $c2End, $startRow);
        $sheet->setText($c3Start, $startRow, 'Approved by:', XlsxWorkbook::STYLE_META_LABEL);
        $sheet->mergeCells($c3Start, $startRow, $totalCols, $startRow);
        $sheet->setRowHeight($startRow, 18);

        $sigRow = $startRow + 1;
        $sheet->setText(1, $sigRow, $preparedBy, XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
        $sheet->mergeCells(1, $sigRow, $c1End, $sigRow);
        $sheet->setText($c2Start, $sigRow, $reviewedBy, XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
        $sheet->mergeCells($c2Start, $sigRow, $c2End, $sigRow);
        $sheet->setText($c3Start, $sigRow, $approvedBy, XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
        $sheet->mergeCells($c3Start, $sigRow, $totalCols, $sigRow);
        $sheet->setRowHeight($sigRow, 22);
    }
}
