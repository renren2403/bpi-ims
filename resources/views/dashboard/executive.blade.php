@extends('layouts.app')
@section('title', 'Executive Briefing')

@section('content')
    @php
        $af = $analyticsFilters ?? [
            'year' => $currentYear,
            'period_type' => 'year',
            'quarter' => 1,
            'month' => 1,
            'operating_unit_id' => 'all',
            'fund_source_id' => 'all',
            'validated_only' => false,
            'period_label' => "FY {$currentYear} (Full Year)",
            'scope_label' => "FY {$currentYear} (Full Year) • All Operating Units • All Funds",
            'has_active_filters' => false,
            'month_names' => [
                1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
                5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
                9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
            ],
        ];
        $ba = $bureauAnalytics ?? [];
        $quarterlySummary = $ba['quarterly_summary'] ?? [];
        $topPerformers = $ba['top_performers'] ?? [];
        $watchlistUnits = $ba['watchlist_units'] ?? [];
        $indicatorSpotlight = $ba['indicator_spotlight'] ?? collect();
        $sliceAccPct = (float) ($ba['accomplishment_pct'] ?? 0);
        $sliceTotalItems = (int) ($ba['on_track_count'] ?? 0) + (int) ($ba['caution_count'] ?? 0) + (int) ($ba['critical_slippage_count'] ?? 0);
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
        $exportLabel = $af['period_type'] === 'month'
            ? 'Export '.($af['month_names'][$af['month']] ?? 'Month').' .xlsx'
            : ($af['period_type'] === 'quarter' ? "Export Q{$af['quarter']} BAR-1 .xlsx" : 'Export Full-Year BAR-1 .xlsx');
    @endphp

    <div class="space-y-5">

        <!-- Hero Briefing Bar -->
        <div
            class="bg-gradient-to-r from-slate-900 via-botanic-950 to-slate-900 p-6 rounded-2xl text-white shadow-lg relative overflow-hidden flex flex-col justify-between gap-5">
            <div class="absolute -right-8 -bottom-8 w-64 h-64 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none">
            </div>

            <div class="flex items-center justify-between flex-wrap gap-3 relative z-10">
                <div
                    class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-500/20 text-emerald-300 text-[11px] font-bold">
                    <span>📊</span> Executive Leadership Briefing &bull; Bureau of Plant Industry
                </div>
                <div
                    class="flex items-center gap-3 bg-white/10 backdrop-blur-md px-3.5 py-1.5 rounded-xl border border-white/10 text-xs">
                    <span class="text-slate-300">Active View:</span>
                    <span class="font-bold text-white">{{ $af['period_label'] }}</span>
                    <span class="text-slate-400">&bull;</span>
                    <span class="text-emerald-400 font-semibold">{{ $complianceRate }}% Baseline Coverage</span>
                </div>
            </div>

            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 relative z-10 pt-1">
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight">Bureau Physical Performance Summary</h2>
                    <p class="text-xs text-slate-300 mt-1 max-w-2xl">
                        Strategic oversight of bureau physical commitments, division accomplishment benchmarks, and COA
                        audit defense readiness for {{ $af['period_label'] }}.
                    </p>
                </div>

                <div class="flex items-center gap-3 shrink-0">
                    <div class="text-right">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Slice Delivery Rate</p>
                        <p class="text-base font-extrabold text-emerald-400">{{ number_format($sliceAccPct, 1) }}%</p>
                    </div>
                    <div class="w-px h-8 bg-white/20"></div>
                    <div class="text-right">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Total Committed Target</p>
                        <p class="text-base font-extrabold text-white">{{ number_format($totalBureauTarget, 2) }} Units</p>
                    </div>
                    <div class="w-px h-8 bg-white/20"></div>
                    <div class="text-right">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Division Compliance</p>
                        <p class="text-base font-extrabold text-white">{{ $ousWithApprovedBed2 }} / {{ $totalOUs }} OUs</p>
                    </div>
                </div>
            </div>
        </div>

        @include('dashboard.partials._analytics-control-bar', [
            'routeName' => 'executive.dashboard',
            'barTitle' => 'Executive Data Control Bar',
        ])

        <!-- Clickable Quarterly Pulse Strip (Q1-Q4) -->
        @if (! empty($quarterlySummary))
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                @foreach ($quarterlySummary as $qCard)
                    @php
                        $isThisQuarter = $af['period_type'] === 'quarter' && (int) $af['quarter'] === (int) $qCard['quarter'];
                        $qPct = $qCard['accomplishment_pct'];
                        $qHref = route('executive.dashboard', array_filter([
                            'year' => $currentYear,
                            'period_type' => $isThisQuarter ? 'year' : 'quarter',
                            'quarter' => $isThisQuarter ? null : $qCard['quarter'],
                            'operating_unit_id' => $af['operating_unit_id'] !== 'all' ? $af['operating_unit_id'] : null,
                            'fund_source_id' => $af['fund_source_id'] !== 'all' ? $af['fund_source_id'] : null,
                            'validated_only' => $af['validated_only'] ? 1 : null,
                        ]));
                    @endphp
                    <a href="{{ $qHref }}"
                        class="p-4 rounded-2xl border transition flex flex-col justify-between {{ $isThisQuarter ? 'bg-indigo-50/70 border-indigo-400 ring-2 ring-indigo-500/20 shadow-sm' : 'bg-white border-slate-200/80 hover:border-emerald-300 shadow-2xs' }}">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-black {{ $isThisQuarter ? 'text-indigo-800' : 'text-slate-800' }}">
                                {{ $qCard['label'] }} ({{ $qCard['months_label'] }})
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $qPct === null ? 'bg-slate-100 text-slate-500' : ($qPct >= 100 ? 'bg-emerald-100 text-emerald-800' : ($qPct >= 80 ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800')) }}">
                                {{ $qPct !== null ? number_format($qPct, 1).'%' : 'No Data' }}
                            </span>
                        </div>
                        <div class="mt-2 flex items-baseline justify-between text-[11px] text-slate-500">
                            <span class="font-mono font-bold text-slate-700">
                                {{ number_format((float) $qCard['actual_sum'], 1) }} / {{ number_format((float) $qCard['target_sum'], 1) }}
                            </span>
                            @if ($qCard['slippage_count'] > 0)
                                <span class="font-bold text-rose-600">{{ $qCard['slippage_count'] }} slippage</span>
                            @else
                                <span class="text-slate-400">{{ $isThisQuarter ? 'Click for Full Year' : 'Click to Focus' }}</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        @endif

        <!-- ROW 1: 4 EXECUTIVE METRIC TILES -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Bureau Baseline Coverage</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-emerald-50 border border-emerald-200/60 flex items-center justify-center text-emerald-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ $complianceRate }}%</h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded-lg">{{ $ousWithApprovedBed2 }} OUs Approved</span>
                        <span class="text-slate-400 font-medium">Goal: 100%</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Certified Divisions</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-blue-50 border border-blue-200/60 flex items-center justify-center text-blue-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ $ousWithApprovedBed2 }} <span
                            class="text-lg font-semibold text-slate-400">/ {{ $totalOUs }}</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-blue-700 font-bold bg-blue-50 px-2 py-0.5 rounded-lg">{{ $complianceRate }}% Complete</span>
                        <span class="text-slate-400 font-medium">{{ max(0, $totalOUs - $ousWithApprovedBed2) }} In Process</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Pending Validations</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-amber-50 border border-amber-200/60 flex items-center justify-center text-amber-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-amber-600 tracking-tight">{{ $pendingApprovalCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-amber-700 font-bold bg-amber-50 px-2 py-0.5 rounded-lg">Under Review</span>
                        <span class="text-slate-400 font-medium">PMO &amp; Chief</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Tracked Indicators</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-emerald-50 border border-emerald-200/60 flex items-center justify-center text-emerald-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ $totalIndicatorsTracked }} <span
                            class="text-sm font-semibold text-slate-400">PAPs</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded-lg">Active Bureau-wide</span>
                        <span class="text-slate-400 font-medium">DBM Aligned</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top-Brass Leadership Brief: Top Performers vs. Watchlist -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-black text-slate-900">Top Performing Units</h3>
                        <p class="text-[11px] text-slate-500">Divisions meeting or exceeding benchmarks in {{ $af['period_label'] }}</p>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200">
                        {{ count($topPerformers) }} On-Target
                    </span>
                </div>
                @forelse ($topPerformers as $topOu)
                    <a href="{{ route('executive.dashboard', array_filter([
                        'year' => $currentYear,
                        'period_type' => $af['period_type'],
                        'quarter' => $af['period_type'] === 'quarter' ? $af['quarter'] : null,
                        'month' => $af['period_type'] === 'month' ? $af['month'] : null,
                        'operating_unit_id' => $topOu['ou_id'],
                        'fund_source_id' => $af['fund_source_id'] !== 'all' ? $af['fund_source_id'] : null,
                        'validated_only' => $af['validated_only'] ? 1 : null,
                    ])) }}"
                        class="flex items-center justify-between p-3 rounded-xl border border-emerald-200/70 bg-emerald-50/40 hover:bg-emerald-50 transition">
                        <div>
                            <p class="text-xs font-extrabold text-slate-900">{{ $topOu['name'] }} ({{ $topOu['code'] }})</p>
                            <p class="text-[11px] text-slate-500">
                                {{ number_format((float) $topOu['actual_sum'], 1) }} / {{ number_format((float) $topOu['target_sum'], 1) }} &bull; {{ $topOu['on_track_count'] }} on-track KPI(s)
                            </p>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-mono text-xs font-black">
                            {{ number_format((float) $topOu['accomplishment_pct'], 1) }}%
                        </span>
                    </a>
                @empty
                    <p class="text-xs text-slate-400 py-4 text-center">No on-target unit accomplishments recorded for this slice yet.</p>
                @endforelse
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-black text-slate-900">Watchlist &amp; Intervention Needed</h3>
                        <p class="text-[11px] text-slate-500">Units with slippage indicators or below 80% in {{ $af['period_label'] }}</p>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black {{ count($watchlistUnits) > 0 ? 'bg-rose-100 text-rose-800 border border-rose-200' : 'bg-emerald-100 text-emerald-800 border border-emerald-200' }}">
                        {{ count($watchlistUnits) > 0 ? count($watchlistUnits).' Flagged' : 'All Clear' }}
                    </span>
                </div>
                @forelse ($watchlistUnits as $watchOu)
                    <a href="{{ route('executive.dashboard', array_filter([
                        'year' => $currentYear,
                        'period_type' => $af['period_type'],
                        'quarter' => $af['period_type'] === 'quarter' ? $af['quarter'] : null,
                        'month' => $af['period_type'] === 'month' ? $af['month'] : null,
                        'operating_unit_id' => $watchOu['ou_id'],
                        'fund_source_id' => $af['fund_source_id'] !== 'all' ? $af['fund_source_id'] : null,
                        'validated_only' => $af['validated_only'] ? 1 : null,
                    ])) }}"
                        class="flex items-center justify-between p-3 rounded-xl border border-rose-200/80 bg-rose-50/40 hover:bg-rose-50 transition">
                        <div>
                            <p class="text-xs font-extrabold text-slate-900">{{ $watchOu['name'] }} ({{ $watchOu['code'] }})</p>
                            <p class="text-[11px] text-rose-700 font-semibold">
                                {{ $watchOu['slippage_count'] }} slippage KPI(s) &bull; {{ number_format((float) $watchOu['actual_sum'], 1) }} / {{ number_format((float) $watchOu['target_sum'], 1) }}
                            </p>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg bg-rose-600 text-white font-mono text-xs font-black">
                            {{ number_format((float) $watchOu['accomplishment_pct'], 1) }}%
                        </span>
                    </a>
                @empty
                    <p class="text-xs text-slate-400 py-4 text-center">Zero watchlist flags in this slice. All reported units are performing smoothly.</p>
                @endforelse
            </div>
        </div>

        <!-- Executive & Evaluator Visual Analytics Charts -->
        @include('dashboard.partials._analytics-charts')

        <!-- Executive KPI Spotlight Table (Concrete Drill-Down) -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row justify-between sm:items-center gap-3">
                <div>
                    <h3 class="font-extrabold text-base text-slate-900">Key Indicator Delivery &amp; Slippage Spotlight</h3>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Concrete KPI targets, actuals, variances, and Root Cause narratives for <strong>{{ $af['scope_label'] }}</strong>.
                    </p>
                </div>
                <span class="px-3 py-1 rounded-xl bg-slate-100 text-slate-700 font-bold text-xs">
                    {{ $sliceTotalItems }} KPI record(s) in slice
                </span>
            </div>

            @if ($indicatorSpotlight->isEmpty())
                <div class="p-8 text-center text-xs text-slate-400">
                    No monthly accomplishment records found for the selected filter slice yet.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 font-black border-b border-slate-200/80">
                            <tr>
                                <th class="px-4 py-2.5 text-left">OU / Fund / Period</th>
                                <th class="px-4 py-2.5 text-left">Key Performance Indicator</th>
                                <th class="px-4 py-2.5 text-right">Target</th>
                                <th class="px-4 py-2.5 text-right">Actual</th>
                                <th class="px-4 py-2.5 text-center">% Accomp</th>
                                <th class="px-4 py-2.5 text-left">Root Cause / Action Plan</th>
                                <th class="px-4 py-2.5 text-right">Inspect</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($indicatorSpotlight as $spot)
                                @php
                                    $spotBadge = match ($spot['status']) {
                                        'critical_slippage' => 'bg-rose-100 text-rose-800 border-rose-200',
                                        'caution' => 'bg-amber-100 text-amber-800 border-amber-200',
                                        default => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-2.5 whitespace-nowrap">
                                        <span class="font-extrabold text-slate-900">{{ $spot['ou_code'] }}</span>
                                        <span class="text-slate-400">&bull;</span>
                                        <span class="font-bold text-indigo-700">{{ $spot['fund_code'] }}</span>
                                        <span class="block text-[10px] text-slate-400">{{ $spot['month_short'] }} {{ $currentYear }}</span>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <p class="font-bold text-slate-800">{{ $spot['indicator_name'] }}</p>
                                        @if (! empty($spot['pap_name']))
                                            <p class="text-[10.5px] text-slate-400">{{ $spot['pap_name'] }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-right font-mono text-slate-600">{{ number_format((float) $spot['target'], 2) }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-bold text-slate-900">{{ number_format((float) $spot['actual'], 2) }}</td>
                                    <td class="px-4 py-2.5 text-center">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black border {{ $spotBadge }}">
                                            {{ $spot['pct'] !== null ? number_format((float) $spot['pct'], 1).'%' : 'N/A' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 max-w-xs">
                                        @if ($spot['root_cause'] !== '')
                                            <p class="text-slate-700 font-medium line-clamp-2">{{ $spot['root_cause'] }}</p>
                                            @if ($spot['preventative_action'] !== '')
                                                <p class="text-[10.5px] text-emerald-700 mt-0.5 line-clamp-1">Action: {{ $spot['preventative_action'] }}</p>
                                            @endif
                                        @else
                                            <span class="text-[11px] font-bold text-emerald-700">On Track / No RCA Required</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                        <a href="{{ $spot['sheet_url'] }}"
                                            class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-100 text-slate-700 hover:text-emerald-800 font-bold transition">
                                            Sheet &rarr;
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <!-- Bureau-Wide Monthly Physical Rollup & RCA Summary -->
        @include('dashboard.partials._bureau-monthly-rollup')

        <!-- 14-OU x 12-Month Compliance Grid -->
        @include('dashboard.partials._ou-compliance-grid')

        <!-- Division Performance & BED-2 Progress -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex justify-between items-center">
                <div>
                    <h3 class="font-extrabold text-base text-slate-900">Operating Unit Target Baseline Readiness</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Physical commitment baselines across all {{ $totalOUs }} operating divisions.</p>
                </div>
                <span class="px-3 py-1 bg-slate-100 text-slate-600 font-bold text-xs rounded-xl">FY {{ $currentYear }} Consolidated</span>
            </div>

            <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
                @forelse ($operatingUnits as $unit)
                    @php
                        $pct = $unit->total_plans_count > 0 ? min(100, round(($unit->approved_plans_count / $unit->total_plans_count) * 100)) : 0;
                        $colorClass = $pct === 100 && $unit->total_plans_count > 0 ? 'bg-emerald-500' : ($unit->pending_pmo_count > 0 ? 'bg-amber-500' : 'bg-slate-300');
                        $badgeColor = $pct === 100 && $unit->total_plans_count > 0 ? 'bg-emerald-100 text-emerald-800' : ($unit->total_plans_count > 0 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600');
                    @endphp
                    <div class="p-4 rounded-xl border border-slate-200/80 bg-slate-50/50 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="text-xs font-extrabold text-slate-900 line-clamp-1" title="{{ $unit->name }}">{{ $unit->name }}</span>
                                <span class="text-[10px] text-slate-400 font-bold">{{ $unit->code }}</span>
                            </div>
                            <span class="text-xs font-extrabold px-2 py-0.5 rounded-lg {{ $badgeColor }}">
                                {{ $pct }}%
                            </span>
                        </div>
                        <div class="w-full bg-slate-200 h-2 rounded-full overflow-hidden">
                            <div class="{{ $colorClass }} h-full rounded-full" style="width: {{ $pct }}%"></div>
                        </div>
                        <p class="text-[11px] text-slate-500 flex items-center justify-between">
                            <span>{{ $unit->approved_plans_count }} / {{ $unit->total_plans_count }} Approved</span>
                            <a href="{{ route('bed2-plans.index', ['operating_unit_id' => $unit->id]) }}" class="text-emerald-700 font-bold hover:underline">Inspect &rarr;</a>
                        </p>
                    </div>
                @empty
                    <div class="col-span-3 text-center py-8 text-slate-400 text-xs">
                        No active operating units found.
                    </div>
                @endforelse
            </div>
        </div>

    </div>
@endsection
