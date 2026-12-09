<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ManCom Physical Performance Briefing &bull; FY {{ $currentYear }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    @vite(['resources/css/app.css'])
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .avoid-break {
            break-inside: avoid;
            page-break-inside: avoid;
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
                size: A4 portrait;
                margin: 10mm 11mm;
            }
        }
    </style>
</head>

<body class="bg-slate-100 text-slate-900 min-h-screen py-6 px-4 antialiased">
    @php
        $af = $analyticsFilters;
        $ba = $bureauAnalytics;
        $quarterlySummary = $ba['quarterly_summary'] ?? [];
        $fundSourceBreakdown = $ba['fund_source_breakdown'] ?? [];
        $ouPerformance = collect($ba['ou_performance'] ?? []);
        $slippageHighlights = collect($ba['slippage_highlights'] ?? []);
        $totalItems = (int) ($ba['on_track_count'] ?? 0) + (int) ($ba['caution_count'] ?? 0) + (int) ($ba['critical_slippage_count'] ?? 0);
        $totalSlippages = (int) ($ba['caution_count'] ?? 0) + (int) ($ba['critical_slippage_count'] ?? 0);

        $sharedSliceParams = array_filter([
            'year' => $currentYear,
            'period_type' => $af['period_type'] !== 'year' ? $af['period_type'] : null,
            'quarter' => $af['period_type'] === 'quarter' ? $af['quarter'] : null,
            'month' => $af['period_type'] === 'month' ? $af['month'] : null,
            'operating_unit_id' => $af['operating_unit_id'] !== 'all' ? $af['operating_unit_id'] : null,
            'fund_source_id' => $af['fund_source_id'] !== 'all' ? $af['fund_source_id'] : null,
            'validated_only' => $af['validated_only'] ? 1 : null,
        ], fn (mixed $v): bool => $v !== null && $v !== '');

        $exportXlsxUrl = ($af['period_type'] === 'month')
            ? route('monthly-reports.export.xlsx', array_filter([
                'year' => $currentYear,
                'month' => $af['month'],
                'operating_unit_id' => $af['operating_unit_id'],
                'fund_source_id' => $af['fund_source_id'],
            ]))
            : route('quarterly-reports.export.xlsx', array_filter([
                'year' => $currentYear,
                'quarter' => $af['period_type'] === 'quarter' ? $af['quarter'] : 'all',
                'operating_unit_id' => $af['operating_unit_id'],
                'fund_source_id' => $af['fund_source_id'] !== 'all' ? $af['fund_source_id'] : null,
                'validated_only' => $af['validated_only'] ? 1 : null,
            ]));
    @endphp

    <!-- Floating Screen-Only Print Toolbar -->
    <div class="no-print max-w-[900px] mx-auto mb-5 flex flex-wrap items-center justify-between gap-3 bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ route($backRouteName, $sharedSliceParams) }}"
                class="px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition whitespace-nowrap">
                &larr; Back to Dashboard
            </a>
            <div class="min-w-0">
                <p class="text-xs font-extrabold text-slate-900">Printable A4 ManCom Executive Briefing</p>
                <p class="text-[10.5px] text-slate-500 truncate">{{ $af['scope_label'] }}</p>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <a href="{{ $exportXlsxUrl }}"
                class="px-3.5 py-2 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-800 text-xs font-extrabold rounded-xl transition">
                Download Excel (.xlsx)
            </a>
            <button type="button" onclick="window.print()"
                class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white text-xs font-extrabold rounded-xl shadow-sm transition">
                Print / Save A4 PDF
            </button>
        </div>
    </div>

    <!-- A4 ManCom Executive Packet -->
    <div class="max-w-[900px] mx-auto bg-white border border-slate-300 shadow-xl print:shadow-none print:border-none p-7 print:p-0 space-y-5">

        <!-- 1. Official DA-BPI Letterhead -->
        <div class="border-b-2 border-slate-900 pb-3.5 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/bpi-logo.png') }}" alt="BPI Logo" class="w-12 h-12 object-contain shrink-0">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">
                        Republic of the Philippines &bull; Department of Agriculture
                    </p>
                    <h1 class="text-base font-black text-slate-900 tracking-tight uppercase">
                        Bureau of Plant Industry (BPI)
                    </h1>
                    <p class="text-xs font-extrabold text-emerald-800 uppercase tracking-wide mt-0.5">
                        MANAGEMENT COMMITTEE (ManCom) PHYSICAL PERFORMANCE BRIEFING
                    </p>
                </div>
            </div>
            <div class="text-right text-[10.5px] leading-snug shrink-0">
                <p class="font-extrabold text-slate-900 uppercase">Active Data Slice</p>
                <p class="font-bold text-indigo-800">{{ $af['scope_label'] }}</p>
                <p class="text-slate-500 mt-0.5">
                    Generated {{ $now->format('M d, Y g:i A') }} &bull; {{ $preparedByUser->name }}
                </p>
            </div>
        </div>

        <!-- 2. 4-Column Executive KPI Strip -->
        <div class="grid grid-cols-4 gap-3 avoid-break">
            <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/60">
                <p class="text-[9.5px] font-extrabold uppercase tracking-wider text-slate-500">Physical Delivery Rate</p>
                <p class="text-xl font-black text-emerald-700 mt-1">{{ number_format((float) ($ba['accomplishment_pct'] ?? 0), 1) }}%</p>
                <p class="text-[10px] text-slate-600 mt-0.5 font-semibold">
                    {{ number_format((float) ($ba['reported_actual_sum'] ?? 0), 2) }} / {{ number_format((float) ($ba['reported_target_sum'] ?? 0), 2) }} units
                </p>
            </div>
            <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/60">
                <p class="text-[9.5px] font-extrabold uppercase tracking-wider text-slate-500">BED-2 Baseline Health</p>
                <p class="text-xl font-black text-slate-900 mt-1">{{ $ousWithApprovedBed2 }} / {{ $totalOUs }} <span class="text-xs font-bold text-slate-500">OUs</span></p>
                <p class="text-[10px] text-slate-600 mt-0.5 font-semibold">
                    {{ $complianceRate }}% Approved &bull; {{ $approvedAmendmentsCount }} v2+ Amended
                    @if ($pendingAmendmentsCount > 0)
                        ({{ $pendingAmendmentsCount }} Pending)
                    @endif
                </p>
            </div>
            <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/60">
                <p class="text-[9.5px] font-extrabold uppercase tracking-wider text-slate-500">Report Governance</p>
                <p class="text-xl font-black text-indigo-800 mt-1">{{ (int) ($ba['reports_evaluated'] ?? 0) }} <span class="text-xs font-bold text-slate-500">/ {{ (int) ($ba['reports_total'] ?? 0) }} Validated</span></p>
                <p class="text-[10px] text-slate-600 mt-0.5 font-semibold">
                    {{ (int) ($ba['reports_in_review'] ?? 0) }} In Review &bull; {{ (int) ($ba['reports_returned'] ?? 0) }} Returned &bull; {{ $pendingUnlockCount }} Unlocks
                </p>
            </div>
            <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/60">
                <p class="text-[9.5px] font-extrabold uppercase tracking-wider text-slate-500">COA RCA Readiness</p>
                <p class="text-xl font-black {{ ((int) ($ba['rca_required_count'] ?? 0) > (int) ($ba['rca_completed_count'] ?? 0)) ? 'text-rose-700' : 'text-emerald-700' }} mt-1">
                    {{ (int) ($ba['rca_completed_count'] ?? 0) }} / {{ (int) ($ba['rca_required_count'] ?? 0) }}
                </p>
                <p class="text-[10px] text-slate-600 mt-0.5 font-semibold">
                    {{ (int) ($ba['on_track_count'] ?? 0) }}/{{ $totalItems }} On-Track &bull; {{ $totalSlippages }} Slippages
                </p>
            </div>
        </div>

        <!-- 3. Quarterly Pulse + Funding Source Breakdown -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 avoid-break">
            <div>
                <h2 class="text-[11px] font-black uppercase tracking-wider text-slate-800 mb-1.5">
                    Quarterly Performance Pulse (FY {{ $currentYear }})
                </h2>
                <table class="w-full text-[10.5px] border border-slate-200 border-collapse">
                    <thead>
                        <tr class="bg-slate-900 text-white text-[9.5px] uppercase">
                            <th class="py-1.5 px-2.5 text-left border-r border-slate-700">Quarter</th>
                            <th class="py-1.5 px-2.5 text-right border-r border-slate-700">Target</th>
                            <th class="py-1.5 px-2.5 text-right border-r border-slate-700">Actual</th>
                            <th class="py-1.5 px-2.5 text-right">Accomp %</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($quarterlySummary as $qRow)
                            <tr class="border-t border-slate-200 {{ ($af['period_type'] === 'quarter' && (int) $af['quarter'] === (int) $qRow['quarter']) ? 'bg-indigo-50/70 font-bold' : '' }}">
                                <td class="py-1.5 px-2.5 border-r border-slate-200 font-bold">{{ $qRow['label'] }}</td>
                                <td class="py-1.5 px-2.5 border-r border-slate-200 text-right font-mono">{{ number_format((float) $qRow['target_sum'], 2) }}</td>
                                <td class="py-1.5 px-2.5 border-r border-slate-200 text-right font-mono">{{ number_format((float) $qRow['actual_sum'], 2) }}</td>
                                <td class="py-1.5 px-2.5 text-right font-mono font-extrabold {{ ($qRow['accomplishment_pct'] ?? 0) >= 80 ? 'text-emerald-700' : 'text-amber-700' }}">
                                    {{ $qRow['accomplishment_pct'] !== null ? number_format((float) $qRow['accomplishment_pct'], 1).'%' : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div>
                <h2 class="text-[11px] font-black uppercase tracking-wider text-slate-800 mb-1.5">
                    Funding Source Breakdown
                </h2>
                <table class="w-full text-[10.5px] border border-slate-200 border-collapse">
                    <thead>
                        <tr class="bg-slate-900 text-white text-[9.5px] uppercase">
                            <th class="py-1.5 px-2.5 text-left border-r border-slate-700">Fund Source</th>
                            <th class="py-1.5 px-2.5 text-right border-r border-slate-700">Target</th>
                            <th class="py-1.5 px-2.5 text-right border-r border-slate-700">Actual</th>
                            <th class="py-1.5 px-2.5 text-right border-r border-slate-700">%</th>
                            <th class="py-1.5 px-2.5 text-center">Slips</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($fundSourceBreakdown as $fsRow)
                            <tr class="border-t border-slate-200">
                                <td class="py-1.5 px-2.5 border-r border-slate-200 font-bold">[{{ $fsRow['code'] }}] {{ $fsRow['name'] }}</td>
                                <td class="py-1.5 px-2.5 border-r border-slate-200 text-right font-mono">{{ number_format((float) $fsRow['target_sum'], 2) }}</td>
                                <td class="py-1.5 px-2.5 border-r border-slate-200 text-right font-mono">{{ number_format((float) $fsRow['actual_sum'], 2) }}</td>
                                <td class="py-1.5 px-2.5 border-r border-slate-200 text-right font-mono font-extrabold {{ $fsRow['accomplishment_pct'] >= 80 ? 'text-emerald-700' : 'text-rose-700' }}">
                                    {{ number_format((float) $fsRow['accomplishment_pct'], 1) }}%
                                </td>
                                <td class="py-1.5 px-2.5 text-center font-mono">{{ $fsRow['slippage_count'] }}</td>
                            </tr>
                        @empty
                            <tr class="border-t border-slate-200">
                                <td colspan="5" class="py-3 px-2.5 text-center text-slate-400">No funding source records in this slice.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 4. Operating Unit Performance Ranking -->
        <div class="avoid-break">
            <h2 class="text-[11px] font-black uppercase tracking-wider text-slate-800 mb-1.5">
                Operating Unit Delivery Ranking
            </h2>
            <table class="w-full text-[10.5px] border border-slate-200 border-collapse">
                <thead>
                    <tr class="bg-emerald-950 text-white text-[9.5px] uppercase">
                        <th class="py-1.5 px-2.5 text-left border-r border-emerald-900 w-16">OU</th>
                        <th class="py-1.5 px-2.5 text-left border-r border-emerald-900">Operating Unit</th>
                        <th class="py-1.5 px-2.5 text-right border-r border-emerald-900">Target</th>
                        <th class="py-1.5 px-2.5 text-right border-r border-emerald-900">Actual</th>
                        <th class="py-1.5 px-2.5 text-right border-r border-emerald-900 w-24">Delivery %</th>
                        <th class="py-1.5 px-2.5 text-center border-r border-emerald-900 w-16">On-Track</th>
                        <th class="py-1.5 px-2.5 text-center w-16">Slippages</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ouPerformance as $ouRow)
                        <tr class="border-t border-slate-200">
                            <td class="py-1.5 px-2.5 border-r border-slate-200 font-mono font-extrabold text-slate-900">{{ $ouRow['code'] }}</td>
                            <td class="py-1.5 px-2.5 border-r border-slate-200 font-semibold text-slate-700">{{ $ouRow['name'] }}</td>
                            <td class="py-1.5 px-2.5 border-r border-slate-200 text-right font-mono">{{ number_format((float) $ouRow['target_sum'], 2) }}</td>
                            <td class="py-1.5 px-2.5 border-r border-slate-200 text-right font-mono">{{ number_format((float) $ouRow['actual_sum'], 2) }}</td>
                            <td class="py-1.5 px-2.5 border-r border-slate-200 text-right font-mono font-extrabold {{ $ouRow['has_data'] ? ($ouRow['accomplishment_pct'] >= 80 ? 'text-emerald-700' : 'text-rose-700') : 'text-slate-400' }}">
                                {{ $ouRow['has_data'] ? number_format((float) $ouRow['accomplishment_pct'], 1).'%' : '—' }}
                            </td>
                            <td class="py-1.5 px-2.5 border-r border-slate-200 text-center font-mono text-emerald-700 font-bold">{{ $ouRow['on_track_count'] }}</td>
                            <td class="py-1.5 px-2.5 text-center font-mono {{ $ouRow['slippage_count'] > 0 ? 'text-rose-700 font-extrabold' : 'text-slate-400' }}">{{ $ouRow['slippage_count'] }}</td>
                        </tr>
                    @empty
                        <tr class="border-t border-slate-200">
                            <td colspan="7" class="py-3 px-2.5 text-center text-slate-400">No operating unit records found for this slice.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- 5. Priority Slippage & COA Root Cause Watchlist -->
        <div class="avoid-break">
            <h2 class="text-[11px] font-black uppercase tracking-wider text-slate-800 mb-1.5">
                Priority Slippage &amp; COA Root Cause Watchlist
            </h2>
            <table class="w-full text-[10.5px] border border-slate-200 border-collapse">
                <thead>
                    <tr class="bg-rose-950 text-white text-[9.5px] uppercase">
                        <th class="py-1.5 px-2 text-left border-r border-rose-900">OU / Fund</th>
                        <th class="py-1.5 px-2 text-left border-r border-rose-900">Month</th>
                        <th class="py-1.5 px-2 text-left border-r border-rose-900">Performance Indicator</th>
                        <th class="py-1.5 px-2 text-right border-r border-rose-900">Act / Tgt</th>
                        <th class="py-1.5 px-2 text-left border-r border-rose-900">Root Cause Analysis</th>
                        <th class="py-1.5 px-2 text-left">Corrective Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($slippageHighlights as $slip)
                        <tr class="border-t border-slate-200 align-top">
                            <td class="py-1.5 px-2 border-r border-slate-200 font-mono font-bold whitespace-nowrap">
                                {{ $slip['ou_code'] }} <span class="text-slate-500">[{{ $slip['fund_code'] }}]</span>
                            </td>
                            <td class="py-1.5 px-2 border-r border-slate-200 font-semibold whitespace-nowrap">{{ $slip['month_short'] }}</td>
                            <td class="py-1.5 px-2 border-r border-slate-200 font-bold text-slate-800">{{ $slip['indicator_name'] }}</td>
                            <td class="py-1.5 px-2 border-r border-slate-200 text-right font-mono whitespace-nowrap text-rose-700 font-bold">
                                {{ number_format((float) $slip['actual'], 1) }} / {{ number_format((float) $slip['target'], 1) }}
                                <span class="block text-[9px] text-rose-600">(-{{ number_format((float) $slip['slippage_rate'], 1) }}%)</span>
                            </td>
                            <td class="py-1.5 px-2 border-r border-slate-200 text-slate-700">
                                {{ $slip['root_cause'] !== '' ? $slip['root_cause'] : 'Pending RCA encoding' }}
                            </td>
                            <td class="py-1.5 px-2 text-slate-700">
                                {{ $slip['preventative_action'] !== '' ? $slip['preventative_action'] : ($slip['immediate_correction'] !== '' ? $slip['immediate_correction'] : '—') }}
                            </td>
                        </tr>
                    @empty
                        <tr class="border-t border-slate-200">
                            <td colspan="6" class="py-3 px-2.5 text-center text-emerald-700 font-bold bg-emerald-50/40">
                                No critical or caution slippages detected in this slice.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- 6. Official ManCom Sign-Off Footer -->
        <div class="pt-4 border-t border-slate-300 grid grid-cols-3 gap-6 text-[10.5px] avoid-break">
            <div>
                <p class="font-bold text-slate-500 uppercase text-[9.5px]">Prepared by:</p>
                <div class="mt-7 border-b border-slate-400"></div>
                <p class="font-extrabold text-slate-900 mt-1">{{ $preparedByUser->name }}</p>
                <p class="text-[9.5px] text-slate-500">Planning and Management Office (PMO)</p>
            </div>
            <div>
                <p class="font-bold text-slate-500 uppercase text-[9.5px]">Noted by:</p>
                <div class="mt-7 border-b border-slate-400"></div>
                <p class="font-extrabold text-slate-900 mt-1">Assistant Director</p>
                <p class="text-[9.5px] text-slate-500">Operations / Research &amp; Regulatory Services</p>
            </div>
            <div>
                <p class="font-bold text-slate-500 uppercase text-[9.5px]">Approved by:</p>
                <div class="mt-7 border-b border-slate-400"></div>
                <p class="font-extrabold text-slate-900 mt-1">Director IV</p>
                <p class="text-[9.5px] text-slate-500">Bureau of Plant Industry (ManCom Chair)</p>
            </div>
        </div>
    </div>
</body>

</html>
