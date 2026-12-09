<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DBM BED Form No. 2 - Physical Plan FY {{ $year }} ({{ ($isAllOperatingUnits ?? false) ? 'CONSOLIDATED' : $operatingUnit->code }})</title>
    <link rel="icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    @vite(['resources/css/app.css'])
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .serif-official {
            font-family: 'Tinos', 'Times New Roman', serif;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background: white !important;
                padding: 0 !important;
            }

            .page-break {
                page-break-after: always;
            }

            @page {
                size: A4 landscape;
                margin: 10mm 8mm 10mm 8mm;
            }
        }
    </style>
</head>

<body class="bg-slate-100 text-slate-900 min-h-screen py-8 px-4 antialiased">
    <!-- Floating Top Action Bar (Hidden on Print) -->
    <div
        class="no-print max-w-[1300px] mx-auto mb-6 flex flex-col sm:flex-row items-center justify-between gap-4 bg-white p-4 rounded-2xl border border-slate-200/80 shadow-md">
        <div class="flex items-center gap-3">
            <a href="{{ route('bed2-plans.index', array_filter(['year' => $year, 'operating_unit_id' => ($isAllOperatingUnits ?? false) ? null : $operatingUnit?->id, 'fund_source_id' => $fundSource?->id, 'status' => $statusFilter ?? null])) }}"
                class="px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition flex items-center gap-1.5">
                <span>&larr;</span> Back to Target Matrix
            </a>
            <div class="h-6 w-px bg-slate-200"></div>
            <div>
                <p class="text-xs font-extrabold text-slate-900">Official Government Printout Preview</p>
                <p class="text-[10px] text-slate-400">
                    DBM BED Form No. 2 &bull;
                    @if ($isAllOperatingUnits ?? false)
                        All Operating Units ({{ $distinctOperatingUnitCount ?? 0 }}) &bull;
                    @elseif ($operatingUnit)
                        {{ $operatingUnit->code }} &bull;
                    @endif
                    @if ($fundSource)
                        {{ $fundSource->code }} &bull;
                    @elseif ($isMultiFundSource ?? false)
                        All Funding Sources &bull;
                    @endif
                    Ready for A4 Landscape physical printing or PDF archival.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2.5">
            <a href="{{ route('bed2-plans.export.csv', array_filter(['year' => $year, 'operating_unit_id' => $ouQueryParam ?? $operatingUnit?->id, 'fund_source_id' => $fundSource?->id, 'status' => $statusFilter ?? null])) }}"
                class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl shadow-sm transition flex items-center gap-1.5">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span>Download CSV</span>
            </a>
            <a href="{{ route('bed2-plans.export.xlsx', array_filter(['year' => $year, 'operating_unit_id' => $ouQueryParam ?? $operatingUnit?->id, 'fund_source_id' => $fundSource?->id, 'status' => $statusFilter ?? null])) }}"
                class="px-4 py-2 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-800 text-xs font-extrabold rounded-xl shadow-sm transition flex items-center gap-1.5">
                <span>Download Excel (.xlsx)</span>
            </a>
            <button type="button" onclick="window.print()"
                class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold rounded-xl shadow-md shadow-emerald-600/20 transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span>Print Official BED-2 Form</span>
            </button>
        </div>
    </div>
    <!-- Official DBM Document Container -->
    <div
        class="max-w-[1300px] mx-auto bg-white border border-slate-300 shadow-xl print:shadow-none print:border-none p-8 print:p-0">
        <!-- DBM Document Header -->
        <div class="border-b-2 border-slate-900 pb-4 mb-4">
            <div class="flex items-center justify-between mb-3">
                <div class="flex items-center gap-3">
                    <img src="{{ asset('images/bpi-logo.png') }}" alt="BPI Logo"
                        class="w-16 h-16 object-contain">
                    <div class="serif-official">
                        <p class="text-[11px] uppercase tracking-wider text-slate-700 leading-tight">Republic of the
                            Philippines</p>
                        <p class="text-sm font-bold uppercase tracking-wide text-slate-900 leading-tight">Department of
                            Agriculture</p>
                        <p class="text-base font-bold uppercase tracking-wide text-emerald-900 leading-tight">Bureau of
                            Plant Industry</p>
                        <p class="text-[10px] text-slate-500 italic mt-0.5">
                            {{ ($isAllOperatingUnits ?? false) ? 'Bureau-Wide Consolidated Physical Targets' : ($operatingUnit?->location ?? 'Bureau of Plant Industry') }}
                        </p>
                    </div>
                </div>
                <div class="text-right">
                    <div
                        class="inline-block border-2 border-slate-900 px-3 py-1 font-black text-xs uppercase tracking-widest bg-slate-50">
                        DBM BED FORM NO. 2
                    </div>
                    <p class="text-[9px] uppercase font-bold text-slate-500 mt-1">Physical Plan Matrix</p>
                    <p class="text-[9px] text-slate-400">Generated on {{ date('F d, Y g:i A') }}</p>
                </div>
            </div>

            <div class="text-center pt-2">
                <h1 class="text-lg font-black uppercase tracking-wider text-slate-900">ANNUAL PHYSICAL PLAN</h1>
                <p class="text-xs font-bold text-slate-600 uppercase tracking-widest">Fiscal Year {{ $year }}
                </p>
            </div>
        </div>
        <!-- Entity Metadata Header Grid -->
        <div class="grid grid-cols-2 gap-4 text-xs mb-5 border border-slate-300 p-3 bg-slate-50/50">
            <div class="space-y-1">
                <div class="flex">
                    <span class="w-32 font-bold text-slate-600">Department:</span>
                    <span class="font-extrabold text-slate-900">Department of Agriculture (DA)</span>
                </div>
                <div class="flex">
                    <span class="w-32 font-bold text-slate-600">Agency:</span>
                    <span class="font-extrabold text-slate-900">Bureau of Plant Industry (BPI)</span>
                </div>
                <div class="flex">
                    <span class="w-32 font-bold text-slate-600">Operating Unit:</span>
                    <span class="font-extrabold text-emerald-900">
                        {{ ($isAllOperatingUnits ?? false) ? 'All Covered Operating Units ('.($distinctOperatingUnitCount ?? 0).' Units)' : ($operatingUnit?->name ?? 'Operating Unit') }}
                    </span>
                </div>
            </div>
            <div class="space-y-1 text-right sm:text-left sm:pl-6 border-t sm:border-t-0 sm:border-l border-slate-200">
                <div class="flex sm:justify-start justify-end">
                    <span class="w-32 font-bold text-slate-600 text-left">Unit Code:</span>
                    <span class="font-mono font-extrabold text-slate-900">
                        {{ ($isAllOperatingUnits ?? false) ? 'ALL-OUS' : ($operatingUnit?->code ?? 'N/A') }}
                    </span>
                </div>
                <div class="flex sm:justify-start justify-end">
                    <span class="w-32 font-bold text-slate-600 text-left">Funding Source:</span>
                    <span class="font-extrabold text-slate-900">
                        @if ($fundSource)
                            [{{ $fundSource->code }}] {{ $fundSource->name }}{{ ($isAllOperatingUnits ?? false) ? ' (Banner Consolidated)' : '' }}
                        @elseif ($isMultiFundSource ?? false)
                            All Funding Sources ({{ ($isAllOperatingUnits ?? false) ? 'Bureau-Wide Consolidated' : 'Consolidated' }})
                        @else
                            {{ $plans->pluck('fundSource.name')->filter()->unique()->implode(', ') ?: 'Regular General Appropriations Act (GAA)' }}
                        @endif
                    </span>
                </div>
                <div class="flex sm:justify-start justify-end">
                    <span class="w-32 font-bold text-slate-600 text-left">Plan Status:</span>
                    <span class="font-extrabold text-slate-900 uppercase">
                        @if (($isAllOperatingUnits ?? false) || ($isMultiFundSource ?? false))
                            Consolidated ({{ $signOffPairs->count() }} Plan Group(s))
                        @else
                            {{ $latestApprovedPlan && $latestApprovedPlan->isApproved() ? 'Approved Official Baseline' : 'Under Review / Draft' }}
                        @endif
                    </span>
                </div>
            </div>
        </div>
        <!-- Official Matrix Table -->
        <table class="w-full text-left text-[10px] border-collapse border border-slate-300">
            <thead>
                <tr class="bg-slate-200/90 text-slate-900 font-extrabold text-center border-b border-slate-300">
                    <th rowspan="2" class="p-2 border border-slate-300 w-1/4 text-left">Programs / Activities /
                        Projects (PAP) &amp; Key Indicators</th>
                    <th colspan="4" class="p-1 border border-slate-300 bg-slate-100">1st Quarter</th>
                    <th colspan="4" class="p-1 border border-slate-300 bg-slate-100">2nd Quarter</th>
                    <th colspan="4" class="p-1 border border-slate-300 bg-slate-100">3rd Quarter</th>
                    <th colspan="4" class="p-1 border border-slate-300 bg-slate-100">4th Quarter</th>
                    <th rowspan="2"
                        class="p-2 border border-slate-300 bg-emerald-50 text-emerald-950 font-black w-20">Full Year
                        Target</th>
                </tr>
                <tr class="bg-slate-100 text-slate-700 font-bold text-center border-b border-slate-300 text-[9px]">
                    <!-- Q1 -->
                    <th class="p-1 border border-slate-300 w-8">M1</th>
                    <th class="p-1 border border-slate-300 w-8">M2</th>
                    <th class="p-1 border border-slate-300 w-8">M3</th>
                    <th class="p-1 border border-slate-300 w-10 bg-slate-200 font-extrabold text-slate-900">Q1</th>
                    <!-- Q2 -->
                    <th class="p-1 border border-slate-300 w-8">M4</th>
                    <th class="p-1 border border-slate-300 w-8">M5</th>
                    <th class="p-1 border border-slate-300 w-8">M6</th>
                    <th class="p-1 border border-slate-300 w-10 bg-slate-200 font-extrabold text-slate-900">Q2</th>
                    <!-- Q3 -->
                    <th class="p-1 border border-slate-300 w-8">M7</th>
                    <th class="p-1 border border-slate-300 w-8">M8</th>
                    <th class="p-1 border border-slate-300 w-8">M9</th>
                    <th class="p-1 border border-slate-300 w-10 bg-slate-200 font-extrabold text-slate-900">Q3</th>
                    <!-- Q4 -->
                    <th class="p-1 border border-slate-300 w-8">M10</th>
                    <th class="p-1 border border-slate-300 w-8">M11</th>
                    <th class="p-1 border border-slate-300 w-8">M12</th>
                    <th class="p-1 border border-slate-300 w-10 bg-slate-200 font-extrabold text-slate-900">Q4</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $currentFundSourceId = null;
                    $currentOuId = null;
                    $currentCategory = null;
                    $currentPapId = null;
                    $lastSubHeader = null;
                @endphp
                @forelse ($plans as $plan)
                    @php
                        $pap = $plan->pap;
                        $categoryTitle = ! empty(trim($pap?->category ?? ''))
                            ? strtoupper(trim($pap->category))
                            : 'OPERATIONS';
                        $indicatorFullName = $plan->performanceIndicator?->name ?? 'Indicator';
                        $subProgram = trim($plan->performanceIndicator?->sub_program ?? '');
                        $subGroup = trim($plan->performanceIndicator?->sub_group ?? '');
                        $activity = trim($plan->performanceIndicator?->activity ?? '');
                        $subActivity = trim($plan->performanceIndicator?->sub_activity ?? '');

                        $subHeader = null;
                        $displayName = $indicatorFullName;

                        if (! empty($activity)) {
                            $subHeader = collect([$subProgram, $activity, $subGroup])->filter()->implode(' › ');
                        } elseif (! empty($subProgram) || ! empty($subGroup)) {
                            $subHeader = collect([$subProgram, $subGroup])->filter()->implode(' › ');
                        } elseif (str_contains($indicatorFullName, ':')) {
                            [$prefix, $rest] = explode(':', $indicatorFullName, 2);
                            $subHeader = trim($prefix);
                            $displayName = trim($rest);
                        }
                    @endphp

                    @if (($isMultiFundSource ?? false) && $currentFundSourceId !== $plan->fund_source_id)
                        @php
                            $currentFundSourceId = $plan->fund_source_id;
                            $currentOuId = null;
                            $currentCategory = null;
                            $currentPapId = null;
                            $lastSubHeader = null;
                            $sectionFs = $plan->fundSource;
                        @endphp
                        <tr class="bg-indigo-100 text-indigo-950 font-black uppercase tracking-wide">
                            <td colspan="18" class="p-2 border border-slate-400">
                                Funding Source: [{{ $sectionFs?->code ?? 'GAA' }}] {{ $sectionFs?->name ?? 'Regular / GAA' }}
                            </td>
                        </tr>
                    @endif

                    @if (($isAllOperatingUnits ?? false) && $currentOuId !== $plan->operating_unit_id)
                        @php
                            $currentOuId = $plan->operating_unit_id;
                            $currentCategory = null;
                            $currentPapId = null;
                            $lastSubHeader = null;
                            $sectionOu = $plan->operatingUnit;
                        @endphp
                        <tr class="bg-emerald-100/80 text-emerald-950 font-black uppercase tracking-wide">
                            <td colspan="18" class="p-1.5 border border-slate-400">
                                Operating Unit: {{ $sectionOu?->name ?? 'Operating Unit' }} ({{ $sectionOu?->code ?? 'OU' }})
                            </td>
                        </tr>
                    @endif

                    <!-- 1. Category Banner (e.g. II. SUPPORT TO OPERATIONS) -->
                    @if ($currentCategory !== $categoryTitle)
                        @php
                            $currentCategory = $categoryTitle;
                            $currentPapId = null;
                            $lastSubHeader = null;
                        @endphp
                        <tr class="bg-slate-800 text-white font-black text-xs uppercase tracking-wider">
                            <td class="p-2 border border-slate-900 font-black">
                                {{ $categoryTitle }}
                            </td>
                            @for ($c = 1; $c <= 17; $c++)
                                <td class="border border-slate-700 bg-slate-800"></td>
                            @endfor
                        </tr>
                    @endif

                    <!-- 2. Program / PAP Banner -->
                    @if ($currentPapId !== $plan->pap_id)
                        @php
                            $currentPapId = $plan->pap_id;
                            $lastSubHeader = null;
                        @endphp
                        <tr class="bg-emerald-50/70 font-extrabold text-emerald-950 border-t border-b border-emerald-200">
                            <td class="p-2 border border-slate-300 uppercase tracking-wide text-[11px]">
                                <span class="font-mono text-emerald-800">{{ $pap?->code }}</span> &mdash;
                                {{ $pap?->name }}
                            </td>
                            @for ($c = 1; $c <= 17; $c++)
                                <td class="border border-slate-300 bg-emerald-50/40"></td>
                            @endfor
                        </tr>
                    @endif

                    <!-- 3. Sub-Breakdown Header Row -->
                    @if ($subHeader && $subHeader !== $lastSubHeader)
                        @php $lastSubHeader = $subHeader; @endphp
                        <tr class="bg-slate-100/80 font-bold border-b border-slate-200 text-slate-800">
                            <td class="p-1.5 pl-6 border border-slate-300 italic text-[10px]">
                                {{ $subHeader }}
                            </td>
                            @for ($c = 1; $c <= 17; $c++)
                                <td class="border border-slate-300 bg-slate-50"></td>
                            @endfor
                        </tr>
                    @elseif (! $subHeader)
                        @php $lastSubHeader = null; @endphp
                    @endif
                    <tr class="border-b border-slate-200 hover:bg-slate-50/50">
                        <!-- Indicator Column -->
                        <td
                            class="p-2 border border-slate-300 {{ $subHeader ? 'pl-9 text-slate-700' : 'pl-5 text-slate-900 font-bold' }}">
                            @if ($subActivity)
                                <div class="font-bold text-slate-900 text-[10px] leading-tight">{{ $subActivity }}</div>
                                <div class="text-[9px] text-slate-600 mt-0.5 leading-tight"><span class="font-semibold text-slate-500">Key Indicator:</span> {{ $displayName }}</div>
                            @else
                                <div>{{ $displayName }}</div>
                            @endif
                            <div class="text-[8px] font-mono text-slate-400 mt-0.5">
                                {{ $plan->performanceIndicator?->code }} &bull;
                                {{ strtoupper($plan->performanceIndicator?->type ?? 'OUTPUT') }}
                            </div>
                        </td>
                        <!-- Q1 Breakdown -->
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m1_target, 0) }}</td>
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m2_target, 0) }}</td>
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m3_target, 0) }}</td>
                        <td
                            class="p-1 border border-slate-300 text-right font-mono font-bold bg-slate-50 text-slate-900">
                            {{ number_format($plan->q1_target, 0) }}</td>
                        <!-- Q2 Breakdown -->
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m4_target, 0) }}</td>
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m5_target, 0) }}</td>
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m6_target, 0) }}</td>
                        <td
                            class="p-1 border border-slate-300 text-right font-mono font-bold bg-slate-50 text-slate-900">
                            {{ number_format($plan->q2_target, 0) }}</td>
                        <!-- Q3 Breakdown -->
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m7_target, 0) }}</td>
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m8_target, 0) }}</td>
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m9_target, 0) }}</td>
                        <td
                            class="p-1 border border-slate-300 text-right font-mono font-bold bg-slate-50 text-slate-900">
                            {{ number_format($plan->q3_target, 0) }}</td>
                        <!-- Q4 Breakdown -->
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m10_target, 0) }}</td>
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m11_target, 0) }}</td>
                        <td class="p-1 border border-slate-300 text-right font-mono">
                            {{ number_format($plan->m12_target, 0) }}</td>
                        <td
                            class="p-1 border border-slate-300 text-right font-mono font-bold bg-slate-50 text-slate-900">
                            {{ number_format($plan->q4_target, 0) }}</td>
                        <!-- Full Year Annual Target -->
                        <td
                            class="p-2 border border-slate-300 text-right font-mono font-black text-slate-950 bg-emerald-50/70">
                            {{ number_format($plan->annual_target, 2) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="18" class="p-8 text-center text-slate-400 italic font-medium">
                            No physical indicator targets encoded for this scope in FY {{ $year }}.
                        </td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="bg-slate-200/90 font-black text-slate-900 border-t-2 border-slate-900 text-right">
                    <td class="p-2 text-left uppercase tracking-wider text-[10px]">Total Bureau
                        Allocations:</td>
                    <td colspan="4" class="p-2 border border-slate-300 font-mono text-center">
                        <span class="text-[9px] text-slate-500 block">Q1 Target</span>
                        {{ number_format($overallQ1, 2) }}
                    </td>
                    <td colspan="4" class="p-2 border border-slate-300 font-mono text-center">
                        <span class="text-[9px] text-slate-500 block">Q2 Target</span>
                        {{ number_format($overallQ2, 2) }}
                    </td>
                    <td colspan="4" class="p-2 border border-slate-300 font-mono text-center">
                        <span class="text-[9px] text-slate-500 block">Q3 Target</span>
                        {{ number_format($overallQ3, 2) }}
                    </td>
                    <td colspan="4" class="p-2 border border-slate-300 font-mono text-center">
                        <span class="text-[9px] text-slate-500 block">Q4 Target</span>
                        {{ number_format($overallQ4, 2) }}
                    </td>
                    <td
                        class="p-2 border border-slate-300 bg-emerald-100 font-mono font-black text-emerald-950 text-right">
                        {{ number_format($overallAnnual, 2) }}
                    </td>
                </tr>
            </tfoot>
        </table>

        <!-- Official Signatories Certification Block -->
        @if (($isAllOperatingUnits ?? false) || ($isMultiFundSource ?? false))
            <div class="mt-6 pt-4 border-t border-slate-300">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-700 mb-2">
                    BED-2 Baseline Sign-Off Summary
                </p>
                <table class="w-full text-[10px] border-collapse border border-slate-300">
                    <thead>
                        <tr class="bg-slate-100 text-slate-800 font-bold uppercase">
                            <th class="p-1.5 border border-slate-300 text-left">Operating Unit</th>
                            <th class="p-1.5 border border-slate-300 text-left">Funding Source</th>
                            <th class="p-1.5 border border-slate-300 text-center">Indicators</th>
                            <th class="p-1.5 border border-slate-300 text-center">Status</th>
                            <th class="p-1.5 border border-slate-300 text-left">Prepared By</th>
                            <th class="p-1.5 border border-slate-300 text-left">Division Chief</th>
                            <th class="p-1.5 border border-slate-300 text-left">PMO Approved By</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (($signOffPairs ?? collect()) as $pair)
                            @php
                                $pairOu = $pair['operating_unit'];
                                $pairFs = $pair['fund_source'];
                            @endphp
                            <tr>
                                <td class="p-1.5 border border-slate-300 font-bold">{{ $pairOu?->name ?? 'Operating Unit' }} ({{ $pairOu?->code ?? 'OU' }})</td>
                                <td class="p-1.5 border border-slate-300 font-bold">[{{ $pairFs?->code ?? 'GAA' }}] {{ $pairFs?->name ?? 'Regular / GAA' }}</td>
                                <td class="p-1.5 border border-slate-300 text-center font-mono">{{ $pair['indicator_count'] }}</td>
                                <td class="p-1.5 border border-slate-300 text-center uppercase font-bold">{{ $pair['status_label'] }}</td>
                                <td class="p-1.5 border border-slate-300">{{ $pair['submitted_by'] }}</td>
                                <td class="p-1.5 border border-slate-300">{{ $pair['head_approved_by'] }}</td>
                                <td class="p-1.5 border border-slate-300">{{ $pair['pmo_approved_by'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="mt-8 pt-4 border-t border-slate-300 grid grid-cols-3 gap-8 text-[11px] leading-tight">
                <!-- Prepared By -->
                <div>
                    <p class="text-slate-500 font-bold uppercase tracking-wider text-[9px] mb-8">Prepared by:</p>
                    <p class="font-black text-slate-900 uppercase underline text-xs">
                        {{ $operatingUnit?->reportingOfficer?->name ?? ($latestApprovedPlan?->submittedBy?->name ?? 'Planning Officer / OU Encoder') }}
                    </p>
                    <p class="text-slate-600 font-medium">
                        {{ $operatingUnit?->reportingOfficer?->designation ?? 'Planning Officer / Designated Encoder' }}
                    </p>
                    <p class="text-slate-400 text-[9px] mt-0.5">{{ $operatingUnit?->name }}</p>
                </div>

                <!-- Recommending Approval / Reviewed By -->
                <div>
                    <p class="text-slate-500 font-bold uppercase tracking-wider text-[9px] mb-8">Recommending Approval:</p>
                    <p class="font-black text-slate-900 uppercase underline text-xs">
                        {{ $operatingUnit?->divisionChief?->name ?? ($latestApprovedPlan?->headApprovedBy?->name ?? 'Division Chief / Center Director') }}
                    </p>
                    <p class="text-slate-600 font-medium">
                        {{ $operatingUnit?->divisionChief?->designation ?? 'Chief, Operating Unit / Division Head' }}
                    </p>
                    <p class="text-slate-400 text-[9px] mt-0.5">{{ $operatingUnit?->name }}</p>
                </div>

                <!-- Approved By -->
                <div>
                    <p class="text-slate-500 font-bold uppercase tracking-wider text-[9px] mb-8">Approved by:</p>
                    <p class="font-black text-slate-900 uppercase underline text-xs">
                        {{ $latestApprovedPlan?->pmoApprovedBy?->name ?? 'Charles Dickens' }}
                    </p>
                    <p class="text-slate-600 font-medium">
                        {{ $latestApprovedPlan?->pmoApprovedBy?->designation ?? 'Director, Bureau of Plant Industry' }}
                    </p>
                    <p class="text-slate-400 text-[9px] mt-0.5">PMO Administrator / Bureau Oversight</p>
                </div>
            </div>
        @endif

    </div>

</body>

</html>
