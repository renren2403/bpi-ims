<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monthly Physical Accomplishment Report - {{ $monthName }} {{ $year }} ({{ ($isAllOperatingUnits ?? false) ? 'ALL-OUs' : $selectedOu->code }})</title>
    <link rel="icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    @vite(['resources/css/app.css'])
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background: white !important;
                padding: 0 !important;
            }

            @page {
                size: A4 landscape;
                margin: 9mm 8mm;
            }
        }
    </style>
</head>

<body class="bg-slate-100 text-slate-900 min-h-screen py-6 px-4 antialiased">
    <div class="no-print max-w-[1400px] mx-auto mb-5 flex flex-wrap items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center gap-3">
            <a href="{{ route('monthly-reports.index', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $ouQueryParam ?? $selectedOu?->id, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSource?->id])) }}"
                class="px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition">
                &larr; Back to Monthly Sheet
            </a>
            <div>
                <p class="text-xs font-extrabold text-slate-900">Official Monthly Accomplishment Print Preview</p>
                <p class="text-[10.5px] text-slate-400">
                    {{ ($isAllOperatingUnits ?? false) ? 'All Operating Units' : $selectedOu->name }}
                    @if ($isAllOperatingUnits ?? false)
                        @if ($isConsolidatedFundSources ?? false)
                            &bull; All Funding Sources (Bureau-Wide Consolidated)
                        @elseif (! empty($selectedFundSource))
                            &bull; [{{ $selectedFundSource->code }}] Banner Consolidated
                        @endif
                    @elseif ($isConsolidatedFundSources ?? false)
                        &bull; All Funding Sources (Consolidated)
                    @elseif (! empty($selectedFundSource))
                        &bull; {{ $selectedFundSource->code }}
                    @endif
                    &bull; {{ $monthName }} {{ $year }}
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('monthly-reports.export.csv', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $ouQueryParam ?? $selectedOu?->id, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSource?->id])) }}"
                class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl shadow-xs transition">
                Download CSV
            </a>
            <a href="{{ route('monthly-reports.export.xlsx', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $ouQueryParam ?? $selectedOu?->id, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSource?->id])) }}"
                class="px-4 py-2 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-800 text-xs font-extrabold rounded-xl shadow-xs transition">
                Download Excel (.xlsx)
            </a>
            <button type="button" onclick="window.print()"
                class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold rounded-xl shadow-sm transition">
                Print Report
            </button>
        </div>
    </div>

    <div class="max-w-[1400px] mx-auto bg-white border border-slate-300 shadow-xl print:shadow-none print:border-none p-6 print:p-0">
        <!-- Header -->
        <div class="border-b-2 border-slate-900 pb-3 mb-4 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/bpi-logo.png') }}" alt="BPI Logo" class="w-12 h-12 object-contain">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Department of Agriculture</p>
                    <h1 class="text-base font-black text-slate-900 uppercase">Bureau of Plant Industry</h1>
                    <p class="text-xs font-bold text-emerald-800">Monthly Physical Accomplishment &amp; Root Cause Analysis Report</p>
                </div>
            </div>
            <div class="text-right text-xs">
                @if ($isAllOperatingUnits ?? false)
                    <p class="font-extrabold text-slate-900">All Covered Operating Units ({{ $consolidatedScopeSummary['operating_unit_count'] ?? 0 }} Units)</p>
                    @if ($isConsolidatedFundSources ?? false)
                        <p class="text-indigo-800 font-bold">
                            Fund Source: All Funding Sources (Bureau-Wide Consolidated
                            @if (! empty($consolidatedScopeSummary['codes']))
                                &mdash; {{ implode(', ', $consolidatedScopeSummary['codes']) }}
                            @endif)
                        </p>
                    @elseif (! empty($selectedFundSource))
                        <p class="text-indigo-800 font-bold">Fund Source: [{{ $selectedFundSource->code }}] {{ $selectedFundSource->name }} (Banner Consolidated)</p>
                    @endif
                    <p class="text-slate-600">Period: <strong>{{ $monthName }} {{ $year }}</strong></p>
                    <p class="text-[10.5px] text-slate-500 uppercase font-bold mt-0.5">
                        Status: CONSOLIDATED ({{ $consolidatedScopeSummary['evaluated_pairs'] ?? 0 }}/{{ $consolidatedScopeSummary['total_pairs'] ?? 0 }} VALIDATED)
                    </p>
                @else
                    <p class="font-extrabold text-slate-900">{{ $selectedOu->name }} ({{ $selectedOu->code }})</p>
                    @if ($isConsolidatedFundSources ?? false)
                        <p class="text-indigo-800 font-bold">
                            Fund Source: All Funding Sources (Consolidated
                            @if (! empty($consolidatedStatusSummary['codes']))
                                &mdash; {{ implode(', ', $consolidatedStatusSummary['codes']) }}
                            @endif)
                        </p>
                        <p class="text-slate-600">Period: <strong>{{ $monthName }} {{ $year }}</strong></p>
                        <p class="text-[10.5px] text-slate-500 uppercase font-bold mt-0.5">
                            Status: CONSOLIDATED ({{ $consolidatedStatusSummary['evaluated'] ?? 0 }}/{{ $consolidatedStatusSummary['total'] ?? 0 }} VALIDATED)
                        </p>
                    @else
                        @if (! empty($selectedFundSource))
                            <p class="text-indigo-800 font-bold">Fund Source: [{{ $selectedFundSource->code }}] {{ $selectedFundSource->name }}</p>
                        @endif
                        <p class="text-slate-600">Period: <strong>{{ $monthName }} {{ $year }}</strong></p>
                        <p class="text-[10.5px] text-slate-500 uppercase font-bold mt-0.5">
                            Status: {{ strtoupper(str_replace('_', ' ', $monthlyReport?->status ?? 'draft')) }}
                        </p>
                    @endif
                @endif
            </div>
        </div>

        <!-- Matrix Table -->
        <table class="w-full text-[10px] border-collapse border border-slate-400">
            <thead>
                <tr class="bg-slate-900 text-white font-extrabold uppercase">
                    <th rowspan="2" class="p-1.5 border border-slate-500 text-left">Program / Projects / Activities</th>
                    <th rowspan="2" class="p-1.5 border border-slate-500 text-left">Unit of Measure / Key Indicator</th>
                    <th rowspan="2" class="p-1.5 border border-slate-500 text-right">Annual Target</th>
                    <th rowspan="2" class="p-1.5 border border-slate-500 text-right">Annual Accomp</th>
                    <th rowspan="2" class="p-1.5 border border-slate-500 text-center">Annual %</th>
                    <th rowspan="2" class="p-1.5 border border-slate-500 text-right">Annual Var</th>
                    <th colspan="4" class="p-1 border border-slate-500 text-center bg-blue-800">{{ strtoupper($monthName) }}</th>
                    <th colspan="3" class="p-1 border border-slate-500 text-center bg-blue-900">Root Cause Analysis</th>
                    <th rowspan="2" class="p-1.5 border border-slate-500 text-center">MOVs</th>
                </tr>
                <tr class="bg-blue-700 text-white font-bold uppercase text-[9px]">
                    <th class="p-1 border border-slate-500 text-right">Target</th>
                    <th class="p-1 border border-slate-500 text-right">Accomp</th>
                    <th class="p-1 border border-slate-500 text-center">% Accomp</th>
                    <th class="p-1 border border-slate-500 text-right">Variance</th>
                    <th class="p-1 border border-slate-500 text-left">Root Cause</th>
                    <th class="p-1 border border-slate-500 text-left">Correction</th>
                    <th class="p-1 border border-slate-500 text-left">Corrective Action</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $currentFundSourceId = null;
                    $currentOuId = null;
                    $currentCategory = null;
                    $currentActivity = null;
                    $currentSubProgram = null;
                    $currentSubGroup = null;
                @endphp
                @foreach ($approvedPlans as $plan)
                    @php
                        $categoryTitle = ! empty(trim($plan->pap?->category ?? ''))
                            ? strtoupper(trim($plan->pap->category))
                            : strtoupper(trim($plan->pap?->name ?? 'OPERATIONS'));
                        $activity = trim($plan->performanceIndicator?->activity ?? '');
                        $subProgram = trim($plan->performanceIndicator?->sub_program ?? '');
                        $subGroup = trim($plan->performanceIndicator?->sub_group ?? '');
                        $subActivity = trim($plan->performanceIndicator?->sub_activity ?? '');

                        $item = $reportItemsByPlan->get($plan->id);
                        $monthlyTarget = (float) $plan->{"m{$month}_target"};
                        $monthlyActual = $item ? (float) $item->actual : 0.0;
                        $annualTarget = (float) $plan->annual_target;
                        $isMaintained = $plan->isMaintainedTarget();
                        $annualActual = $isMaintained
                            ? $monthlyActual
                            : (((float) ($otherMonthsActuals[$plan->id] ?? 0.0)) + $monthlyActual);

                        $annualPct = $annualTarget > 0 ? round(($annualActual / $annualTarget) * 100, 1).'%' : 'N/A';
                        $monthPct = $monthlyTarget > 0 ? round(($monthlyActual / $monthlyTarget) * 100, 1).'%' : 'N/A';
                        $needsRca = \App\Http\Controllers\MonthlyReportController::requiresRootCauseAnalysis($monthlyTarget, $monthlyActual, $annualTarget, $annualActual, $isMaintained);
                    @endphp

                    @if (($isConsolidatedFundSources ?? false) && $currentFundSourceId !== $plan->fund_source_id)
                        @php
                            $currentFundSourceId = $plan->fund_source_id;
                            $currentOuId = null;
                            $currentCategory = null;
                            $currentActivity = null;
                            $currentSubProgram = null;
                            $currentSubGroup = null;
                            $sectionFs = $plan->fundSource;
                            $fsStatus = ($consolidatedReportsByFundSource ?? collect())->get($plan->fund_source_id)?->status ?? 'not_started';
                        @endphp
                        <tr class="bg-indigo-100 text-indigo-950 font-black uppercase">
                            <td colspan="14" class="p-1.5 border border-slate-400">
                                [{{ $sectionFs?->code ?? 'GAA' }}] {{ $sectionFs?->name ?? 'Regular / GAA' }}
                                @if (! ($isAllOperatingUnits ?? false))
                                    &mdash; Status: {{ strtoupper(str_replace('_', ' ', $fsStatus)) }}
                                @endif
                            </td>
                        </tr>
                    @endif

                    @if (($isAllOperatingUnits ?? false) && $currentOuId !== $plan->operating_unit_id)
                        @php
                            $currentOuId = $plan->operating_unit_id;
                            $currentCategory = null;
                            $currentActivity = null;
                            $currentSubProgram = null;
                            $currentSubGroup = null;
                            $sectionOu = $plan->operatingUnit;
                            $ouStatus = ($consolidatedReportsByKey ?? collect())->get("{$plan->operating_unit_id}:{$plan->fund_source_id}")?->status ?? 'not_started';
                        @endphp
                        <tr class="bg-emerald-100/80 text-emerald-950 font-black uppercase">
                            <td colspan="14" class="p-1.5 border border-slate-400">
                                {{ $sectionOu?->name ?? 'Operating Unit' }} ({{ $sectionOu?->code ?? 'OU' }})
                                &mdash; Status: {{ strtoupper(str_replace('_', ' ', $ouStatus)) }}
                            </td>
                        </tr>
                    @endif

                    @if ($currentCategory !== $categoryTitle)
                        @php $currentCategory = $categoryTitle; $currentActivity = null; $currentSubProgram = null; $currentSubGroup = null; @endphp
                        <tr class="bg-amber-100/70 font-black">
                            <td colspan="14" class="p-1.5 border border-slate-300">{{ $categoryTitle }}</td>
                        </tr>
                    @endif
                    @if ($activity !== '' && $currentActivity !== $activity)
                        @php $currentActivity = $activity; $currentSubProgram = null; $currentSubGroup = null; @endphp
                        <tr class="bg-slate-100 font-bold">
                            <td colspan="14" class="p-1 pl-3 border border-slate-300">{{ $activity }}</td>
                        </tr>
                    @endif
                    @if ($subProgram !== '' && $currentSubProgram !== $subProgram)
                        @php $currentSubProgram = $subProgram; $currentSubGroup = null; @endphp
                        <tr class="bg-slate-50 font-semibold">
                            <td colspan="14" class="p-1 pl-5 border border-slate-300">{{ $subProgram }}</td>
                        </tr>
                    @endif
                    @if ($subGroup !== '' && $currentSubGroup !== $subGroup)
                        @php $currentSubGroup = $subGroup; @endphp
                        <tr class="bg-teal-50/40 font-semibold">
                            <td colspan="14" class="p-1 pl-7 border border-slate-300">{{ $subGroup }}</td>
                        </tr>
                    @elseif ($subGroup === '')
                        @php $currentSubGroup = null; @endphp
                    @endif

                    <tr>
                        <td class="p-1.5 pl-8 border border-slate-300 font-bold">{{ $subActivity ?: ($plan->performanceIndicator?->code ?? 'Indicator') }}</td>
                        <td class="p-1.5 border border-slate-300">{{ $plan->performanceIndicator?->name }}</td>
                        <td class="p-1.5 border border-slate-300 text-right font-mono">{{ number_format($annualTarget, 2) }}</td>
                        <td class="p-1.5 border border-slate-300 text-right font-mono font-bold">{{ number_format($annualActual, 2) }}</td>
                        <td class="p-1.5 border border-slate-300 text-center font-mono">{{ $annualPct }}</td>
                        <td class="p-1.5 border border-slate-300 text-right font-mono">{{ number_format($annualActual - $annualTarget, 2) }}</td>
                        <td class="p-1.5 border border-slate-300 text-right font-mono">{{ number_format($monthlyTarget, 2) }}</td>
                        <td class="p-1.5 border border-slate-300 text-right font-mono font-bold">{{ $item ? number_format($monthlyActual, 2) : '—' }}</td>
                        <td class="p-1.5 border border-slate-300 text-center font-mono {{ $needsRca ? 'bg-rose-100 font-bold text-rose-900' : 'bg-emerald-50 text-emerald-800' }}">{{ $monthPct }}</td>
                        <td class="p-1.5 border border-slate-300 text-right font-mono">{{ number_format($monthlyActual - $monthlyTarget, 2) }}</td>
                        <td class="p-1.5 border border-slate-300">{{ $item?->root_cause ?: ($needsRca ? '' : 'GOOD') }}</td>
                        <td class="p-1.5 border border-slate-300">{{ $item?->immediate_correction ?: ($needsRca ? '' : 'GOOD') }}</td>
                        <td class="p-1.5 border border-slate-300">{{ $item?->preventative_action ?: ($needsRca ? '' : 'GOOD') }}</td>
                        <td class="p-1.5 border border-slate-300 text-center font-mono">{{ $item?->meansOfVerification?->count() ?? 0 }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- Signatory Block -->
        @if ($isAllOperatingUnits ?? false)
            <div class="mt-6 pt-4 border-t border-slate-300">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-700 mb-2">Operating Unit &amp; Funding Source Sign-Off Summary</p>
                <table class="w-full text-[10px] border-collapse border border-slate-300">
                    <thead>
                        <tr class="bg-slate-100 text-slate-800 font-bold uppercase">
                            <th class="p-1.5 border border-slate-300 text-left">Operating Unit</th>
                            <th class="p-1.5 border border-slate-300 text-left">Funding Source</th>
                            <th class="p-1.5 border border-slate-300 text-center">Status</th>
                            <th class="p-1.5 border border-slate-300 text-left">Prepared By (Encoder)</th>
                            <th class="p-1.5 border border-slate-300 text-left">Endorsed By (Division Chief)</th>
                            <th class="p-1.5 border border-slate-300 text-left">Validated By (PMO Evaluator)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (($consolidatedScopePairs ?? collect()) as $pair)
                            @php
                                $pairOu = $pair['operating_unit'];
                                $pairFs = $pair['fund_source'];
                                $pairReport = $pair['report'];
                            @endphp
                            <tr>
                                <td class="p-1.5 border border-slate-300 font-bold">{{ $pairOu?->name ?? 'Operating Unit' }} ({{ $pairOu?->code ?? 'OU' }})</td>
                                <td class="p-1.5 border border-slate-300 font-bold">[{{ $pairFs?->code ?? 'GAA' }}] {{ $pairFs?->name ?? 'Regular / GAA' }}</td>
                                <td class="p-1.5 border border-slate-300 text-center uppercase font-bold">{{ strtoupper(str_replace('_', ' ', $pairReport?->status ?? 'not_started')) }}</td>
                                <td class="p-1.5 border border-slate-300">{{ $pairReport?->submittedBy?->name ?? 'Pending Submission' }}</td>
                                <td class="p-1.5 border border-slate-300">{{ $pairReport?->headApprovedBy?->name ?? 'Pending Endorsement' }}</td>
                                <td class="p-1.5 border border-slate-300">{{ $pairReport?->evaluatedBy?->name ?? 'Pending PMO Validation' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @elseif ($isConsolidatedFundSources ?? false)
            <div class="mt-6 pt-4 border-t border-slate-300">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-700 mb-2">Funding Source Sign-Off Summary</p>
                <table class="w-full text-[10px] border-collapse border border-slate-300">
                    <thead>
                        <tr class="bg-slate-100 text-slate-800 font-bold uppercase">
                            <th class="p-1.5 border border-slate-300 text-left">Funding Source</th>
                            <th class="p-1.5 border border-slate-300 text-center">Status</th>
                            <th class="p-1.5 border border-slate-300 text-left">Prepared By (Encoder)</th>
                            <th class="p-1.5 border border-slate-300 text-left">Endorsed By (Division Chief)</th>
                            <th class="p-1.5 border border-slate-300 text-left">Validated By (PMO Evaluator)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (($consolidatedFundSources ?? collect()) as $summaryFs)
                            @php
                                $summaryReport = ($consolidatedReportsByFundSource ?? collect())->get($summaryFs->id);
                            @endphp
                            <tr>
                                <td class="p-1.5 border border-slate-300 font-bold">[{{ $summaryFs->code }}] {{ $summaryFs->name }}</td>
                                <td class="p-1.5 border border-slate-300 text-center uppercase font-bold">{{ strtoupper(str_replace('_', ' ', $summaryReport?->status ?? 'not_started')) }}</td>
                                <td class="p-1.5 border border-slate-300">{{ $summaryReport?->submittedBy?->name ?? 'Pending Submission' }}</td>
                                <td class="p-1.5 border border-slate-300">{{ $summaryReport?->headApprovedBy?->name ?? 'Pending Endorsement' }}</td>
                                <td class="p-1.5 border border-slate-300">{{ $summaryReport?->evaluatedBy?->name ?? 'Pending PMO Validation' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="grid grid-cols-3 gap-6 mt-8 pt-4 text-xs">
                <div>
                    <p class="text-[10px] uppercase font-bold text-slate-500">Prepared by (Encoder):</p>
                    <div class="mt-6 border-t border-slate-800 pt-1">
                        <p class="font-extrabold text-slate-900">{{ $monthlyReport?->submittedBy?->name ?? '________________________' }}</p>
                        <p class="text-[10px] text-slate-500">{{ $monthlyReport?->submitted_at?->format('M d, Y g:i A') ?? 'Pending Submission' }}</p>
                    </div>
                </div>
                <div>
                    <p class="text-[10px] uppercase font-bold text-slate-500">Reviewed &amp; Endorsed by (Division Chief):</p>
                    <div class="mt-6 border-t border-slate-800 pt-1">
                        <p class="font-extrabold text-slate-900">{{ $monthlyReport?->headApprovedBy?->name ?? '________________________' }}</p>
                        <p class="text-[10px] text-slate-500">{{ $monthlyReport?->head_approved_at?->format('M d, Y g:i A') ?? 'Pending Endorsement' }}</p>
                    </div>
                </div>
                <div>
                    <p class="text-[10px] uppercase font-bold text-slate-500">Validated by (PMO Evaluator):</p>
                    <div class="mt-6 border-t border-slate-800 pt-1">
                        <p class="font-extrabold text-slate-900">{{ $monthlyReport?->evaluatedBy?->name ?? '________________________' }}</p>
                        <p class="text-[10px] text-slate-500">{{ $monthlyReport?->evaluated_at?->format('M d, Y g:i A') ?? 'Pending PMO Validation' }}</p>
                    </div>
                </div>
            </div>
        @endif
    </div>
</body>

</html>
