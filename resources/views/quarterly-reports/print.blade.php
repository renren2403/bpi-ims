<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DBM BAR Form No. 1 - FY {{ $year }} ({{ $isAllOperatingUnits ? 'ALL-OUS' : ($selectedOu?->code ?? 'UNIT') }})</title>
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
    @php
        $quarterTitle = $selectedQuarter ? "Quarter {$selectedQuarter} (Q{$selectedQuarter})" : 'Full Year (Q1-Q4)';
        $sharedParams = array_filter([
            'year' => $year,
            'quarter' => $quarterQueryParam,
            'operating_unit_id' => $isPmoOrExec ? ($ouQueryParam ?? $selectedOuId) : null,
            'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null,
            'validated_only' => $validatedOnly ? 1 : null,
        ], fn (mixed $v): bool => $v !== null && $v !== '');
    @endphp

    <div class="no-print max-w-[1400px] mx-auto mb-5 flex flex-wrap items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center gap-3">
            <a href="{{ route('quarterly-reports.index', $sharedParams) }}"
                class="px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition">
                &larr; Back to BAR-1 Sheet
            </a>
            <div>
                <p class="text-xs font-extrabold text-slate-900">Official DBM BAR Form No. 1 Print Preview</p>
                <p class="text-[10.5px] text-slate-400">
                    {{ $isAllOperatingUnits ? 'All Operating Units' : ($selectedOu?->name ?? 'Operating Unit') }}
                    &bull;
                    @if ($isConsolidatedFundSources)
                        All Funding Sources (Consolidated)
                    @elseif ($selectedFundSource)
                        [{{ $selectedFundSource->code }}]
                    @endif
                    &bull; FY {{ $year }} &bull; {{ $quarterTitle }}
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('quarterly-reports.export.csv', $sharedParams) }}"
                class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl shadow-xs transition">
                Download CSV
            </a>
            <a href="{{ route('quarterly-reports.export.xlsx', $sharedParams) }}"
                class="px-4 py-2 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-800 text-xs font-extrabold rounded-xl shadow-xs transition">
                Download Excel (.xlsx)
            </a>
            <button type="button" onclick="window.print()"
                class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold rounded-xl shadow-sm transition">
                Print BAR-1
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
                    <p class="text-xs font-bold text-emerald-800">DBM BAR Form No. 1 &mdash; Quarterly Physical Report of Operation</p>
                </div>
            </div>
            <div class="text-right text-xs">
                <p class="font-extrabold text-slate-900">
                    {{ $isAllOperatingUnits ? 'All Covered Operating Units ('.$bar1Summary['operating_unit_count'].' Units)' : (($selectedOu?->name ?? 'Operating Unit').' ('.($selectedOu?->code ?? 'OU').')') }}
                </p>
                <p class="text-indigo-800 font-bold">
                    @if ($isConsolidatedFundSources)
                        Fund Source: All Funding Sources ({{ $isAllOperatingUnits ? 'Bureau-Wide Consolidated' : 'Consolidated' }})
                    @elseif ($selectedFundSource)
                        Fund Source: [{{ $selectedFundSource->code }}] {{ $selectedFundSource->name }}{{ $isAllOperatingUnits ? ' (Banner Consolidated)' : '' }}
                    @endif
                </p>
                <p class="text-slate-600">Fiscal Year: <strong>FY {{ $year }} &bull; {{ $quarterTitle }}</strong></p>
                <p class="text-[10.5px] text-slate-500 uppercase font-bold mt-0.5">
                    Data Scope: {{ $validatedOnly ? 'PMO VALIDATED REPORTS ONLY' : 'ALL SAVED & VALIDATED REPORTS' }}
                </p>
            </div>
        </div>

        <!-- Matrix Table -->
        <table class="w-full text-[9.5px] border-collapse border border-slate-400">
            <thead>
                @if ($selectedQuarter === null)
                    <tr class="bg-slate-900 text-white font-extrabold uppercase">
                        <th rowspan="2" class="p-1.5 border border-slate-500 text-left">Program / Activity / Key Indicator</th>
                        <th rowspan="2" class="p-1.5 border border-slate-500 text-right">Annual Target</th>
                        <th colspan="3" class="p-1 border border-slate-500 text-center bg-sky-900">Q1 (Jan-Mar)</th>
                        <th colspan="3" class="p-1 border border-slate-500 text-center bg-indigo-900">Q2 (Apr-Jun)</th>
                        <th colspan="3" class="p-1 border border-slate-500 text-center bg-amber-800">Q3 (Jul-Sep)</th>
                        <th colspan="3" class="p-1 border border-slate-500 text-center bg-purple-900">Q4 (Oct-Dec)</th>
                        <th colspan="3" class="p-1 border border-slate-500 text-center bg-emerald-900">Full Year Total</th>
                        <th rowspan="2" class="p-1.5 border border-slate-500 text-left">Remarks / RCA</th>
                    </tr>
                    <tr class="bg-slate-800 text-white font-bold uppercase text-[8.5px]">
                        @foreach ([1, 2, 3, 4] as $qNum)
                            <th class="p-1 border border-slate-500 text-right">Tgt</th>
                            <th class="p-1 border border-slate-500 text-right">Act</th>
                            <th class="p-1 border border-slate-500 text-center">%</th>
                        @endforeach
                        <th class="p-1 border border-slate-500 text-right">Actual</th>
                        <th class="p-1 border border-slate-500 text-center">%</th>
                        <th class="p-1 border border-slate-500 text-right">Var</th>
                    </tr>
                @else
                    <tr class="bg-slate-900 text-white font-extrabold uppercase">
                        <th rowspan="2" class="p-1.5 border border-slate-500 text-left">Program / Activity / Key Indicator</th>
                        <th colspan="3" class="p-1 border border-slate-500 text-center bg-blue-900">Q{{ $selectedQuarter }} Monthly Actuals</th>
                        <th colspan="4" class="p-1 border border-slate-500 text-center bg-indigo-900">Q{{ $selectedQuarter }} Accomplishment</th>
                        <th colspan="2" class="p-1 border border-slate-500 text-center bg-emerald-900">YTD Through Q{{ $selectedQuarter }}</th>
                        <th rowspan="2" class="p-1.5 border border-slate-500 text-left">Remarks / RCA</th>
                    </tr>
                    <tr class="bg-slate-800 text-white font-bold uppercase text-[8.5px]">
                        @foreach ($focusMonths as $fm)
                            <th class="p-1 border border-slate-500 text-right">{{ $monthShorts[$fm] ?? "M{$fm}" }}</th>
                        @endforeach
                        <th class="p-1 border border-slate-500 text-right">Target</th>
                        <th class="p-1 border border-slate-500 text-right">Actual</th>
                        <th class="p-1 border border-slate-500 text-center">%</th>
                        <th class="p-1 border border-slate-500 text-right">Variance</th>
                        <th class="p-1 border border-slate-500 text-right">YTD Act</th>
                        <th class="p-1 border border-slate-500 text-center">YTD %</th>
                    </tr>
                @endif
            </thead>
            <tbody>
                @php
                    $colspan = $selectedQuarter === null ? 18 : 11;
                    $currentFundSourceId = null;
                    $currentOuId = null;
                    $currentCategory = null;
                    $currentActivity = null;
                @endphp
                @foreach ($bar1Rows as $row)
                    @php
                        /** @var \App\Models\Bed2Plan $plan */
                        $plan = $row['plan'];
                        $pap = $plan->pap;
                        $categoryTitle = ! empty(trim($pap?->category ?? ''))
                            ? strtoupper(trim($pap->category))
                            : strtoupper(trim($pap?->name ?? 'OPERATIONS'));
                        $activity = trim($plan->performanceIndicator?->activity ?? '');
                        $subActivity = trim($plan->performanceIndicator?->sub_activity ?? '');
                        $indicatorName = $plan->performanceIndicator?->name ?? 'Indicator';
                    @endphp

                    @if ($isConsolidatedFundSources && $currentFundSourceId !== $plan->fund_source_id)
                        @php
                            $currentFundSourceId = $plan->fund_source_id;
                            $currentOuId = null;
                            $currentCategory = null;
                            $currentActivity = null;
                            $sectionFs = $plan->fundSource;
                        @endphp
                        <tr class="bg-indigo-100 text-indigo-950 font-black uppercase">
                            <td colspan="{{ $colspan }}" class="p-1.5 border border-slate-400">
                                Funding Source: [{{ $sectionFs?->code ?? 'GAA' }}] {{ $sectionFs?->name ?? 'Regular / GAA' }}
                            </td>
                        </tr>
                    @endif

                    @if ($isAllOperatingUnits && $currentOuId !== $plan->operating_unit_id)
                        @php
                            $currentOuId = $plan->operating_unit_id;
                            $currentCategory = null;
                            $currentActivity = null;
                            $sectionOu = $plan->operatingUnit;
                        @endphp
                        <tr class="bg-emerald-100/80 text-emerald-950 font-black uppercase">
                            <td colspan="{{ $colspan }}" class="p-1.5 border border-slate-400">
                                {{ $sectionOu?->name ?? 'Operating Unit' }} ({{ $sectionOu?->code ?? 'OU' }})
                            </td>
                        </tr>
                    @endif

                    @if ($currentCategory !== $categoryTitle)
                        @php $currentCategory = $categoryTitle; $currentActivity = null; @endphp
                        <tr class="bg-amber-100/70 font-black">
                            <td colspan="{{ $colspan }}" class="p-1.5 border border-slate-300">{{ $categoryTitle }}</td>
                        </tr>
                    @endif

                    @if ($activity !== '' && $currentActivity !== $activity)
                        @php $currentActivity = $activity; @endphp
                        <tr class="bg-slate-100 font-bold">
                            <td colspan="{{ $colspan }}" class="p-1 pl-3 border border-slate-300">{{ $activity }}</td>
                        </tr>
                    @endif

                    <tr>
                        <td class="p-1.5 pl-5 border border-slate-300">
                            <span class="font-bold">{{ $subActivity !== '' ? $subActivity.' — ' : '' }}</span>{{ $indicatorName }}
                        </td>

                        @if ($selectedQuarter === null)
                            <td class="p-1.5 border border-slate-300 text-right font-mono">{{ number_format((float) $plan->annual_target, 2) }}</td>
                            @foreach ([1, 2, 3, 4] as $qNum)
                                @php $qData = $row['quarters'][$qNum]; @endphp
                                <td class="p-1.5 border border-slate-300 text-right font-mono">{{ number_format((float) $qData['target'], 2) }}</td>
                                <td class="p-1.5 border border-slate-300 text-right font-mono font-bold">{{ number_format((float) $qData['actual'], 2) }}</td>
                                <td class="p-1.5 border border-slate-300 text-center font-mono">{{ $qData['pct'] !== null ? number_format((float) $qData['pct'], 1).'%' : 'N/A' }}</td>
                            @endforeach
                            <td class="p-1.5 border border-slate-300 text-right font-mono font-bold">{{ number_format((float) $row['ytd_actual'], 2) }}</td>
                            <td class="p-1.5 border border-slate-300 text-center font-mono">{{ $row['ytd_pct'] !== null ? number_format((float) $row['ytd_pct'], 1).'%' : 'N/A' }}</td>
                            <td class="p-1.5 border border-slate-300 text-right font-mono">{{ number_format((float) $row['ytd_variance'], 2) }}</td>
                        @else
                            @foreach ($focusMonths as $fm)
                                @php $mVal = $row['monthly_actuals'][$fm] ?? null; @endphp
                                <td class="p-1.5 border border-slate-300 text-right font-mono">{{ $mVal !== null ? number_format($mVal, 2) : '—' }}</td>
                            @endforeach
                            <td class="p-1.5 border border-slate-300 text-right font-mono">{{ number_format((float) $row['focus_target'], 2) }}</td>
                            <td class="p-1.5 border border-slate-300 text-right font-mono font-bold">{{ number_format((float) $row['focus_actual'], 2) }}</td>
                            <td class="p-1.5 border border-slate-300 text-center font-mono">{{ $row['focus_pct'] !== null ? number_format((float) $row['focus_pct'], 1).'%' : 'N/A' }}</td>
                            <td class="p-1.5 border border-slate-300 text-right font-mono">{{ number_format((float) $row['focus_variance'], 2) }}</td>
                            <td class="p-1.5 border border-slate-300 text-right font-mono font-bold">{{ number_format((float) $row['ytd_actual'], 2) }}</td>
                            <td class="p-1.5 border border-slate-300 text-center font-mono">{{ $row['ytd_pct'] !== null ? number_format((float) $row['ytd_pct'], 1).'%' : 'N/A' }}</td>
                        @endif

                        <td class="p-1.5 border border-slate-300">
                            {{ $row['remarks_summary'] !== '' ? $row['remarks_summary'] : ($row['has_slippage'] ? 'Pending RCA' : 'ON TRACK') }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- Signatory Block -->
        <div class="grid grid-cols-3 gap-6 mt-8 pt-4 text-xs">
            <div>
                <p class="text-[10px] uppercase font-bold text-slate-500">Prepared by:</p>
                <div class="mt-6 border-t border-slate-800 pt-1">
                    <p class="font-extrabold text-slate-900">{{ $selectedOu?->reportingOfficer?->name ?? 'Planning Officer / Focal Person' }}</p>
                    <p class="text-[10px] text-slate-500">{{ $selectedOu?->name ?? 'Planning and Management Office' }}</p>
                </div>
            </div>
            <div>
                <p class="text-[10px] uppercase font-bold text-slate-500">Reviewed by:</p>
                <div class="mt-6 border-t border-slate-800 pt-1">
                    <p class="font-extrabold text-slate-900">{{ $selectedOu?->divisionChief?->name ?? 'Division Chief / Center Director' }}</p>
                    <p class="text-[10px] text-slate-500">Division Chief / PMO Evaluator</p>
                </div>
            </div>
            <div>
                <p class="text-[10px] uppercase font-bold text-slate-500">Approved by:</p>
                <div class="mt-6 border-t border-slate-800 pt-1">
                    <p class="font-extrabold text-slate-900">Director, Bureau of Plant Industry</p>
                    <p class="text-[10px] text-slate-500">Department of Agriculture &bull; BPI</p>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
