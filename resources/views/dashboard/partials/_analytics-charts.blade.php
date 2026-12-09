@php
    $ba = $bureauAnalytics ?? [];
    $af = $analyticsFilters ?? [
        'period_type' => 'year',
        'period_label' => 'FY '.($currentYear ?? date('Y')).' (Full Year)',
        'scope_label' => 'FY '.($currentYear ?? date('Y')).' (Full Year) • All Operating Units • All Funds',
    ];
    $chartPayload = [
        'year' => (int) ($currentYear ?? date('Y')),
        'accomplishment_pct' => (float) ($ba['accomplishment_pct'] ?? 0),
        'monthly_trend' => array_map(fn (array $row): array => [
            'short' => $row['short'],
            'target_sum' => round((float) ($row['target_sum'] ?? 0), 2),
            'actual_sum' => round((float) ($row['actual_sum'] ?? 0), 2),
            'accomplishment_pct' => $row['accomplishment_pct'],
        ], $ba['monthly_trend'] ?? []),
        'status_distribution' => [
            'on_track' => (int) ($ba['on_track_count'] ?? 0),
            'caution' => (int) ($ba['caution_count'] ?? 0),
            'critical' => (int) ($ba['critical_slippage_count'] ?? 0),
        ],
        'fund_source_breakdown' => $ba['fund_source_breakdown'] ?? [],
        'ou_performance' => $ba['ou_performance'] ?? [],
    ];
    $yearOptions = $availableYears ?? [(int) ($currentYear ?? date('Y'))];
    $trendTitle = match ($af['period_type'] ?? 'year') {
        'quarter' => 'Target vs. Actual & % Rate ('.($af['period_label'] ?? 'Quarter').')',
        'month' => 'Target vs. Actual & % Rate ('.($af['period_label'] ?? 'Month').')',
        default => 'Monthly Target vs. Actual & % Rate (Jan–Dec)',
    };
@endphp

<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-100 flex flex-col lg:flex-row justify-between lg:items-center gap-3 bg-gradient-to-r from-slate-50 via-white to-emerald-50/40">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="font-extrabold text-base text-slate-900">Executive &amp; Evaluator Visual Analytics</h3>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200">
                    {{ $af['scope_label'] ?? 'FY '.$currentYear }}
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">
                Interactive target-vs-actual trajectories, indicator status distribution, funding source breakdown, and operating unit rankings.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex items-center p-0.5 rounded-xl bg-slate-100 border border-slate-200/80">
                <span class="px-2 text-[10px] font-black uppercase tracking-wider text-slate-400">FY:</span>
                @foreach ($yearOptions as $yOption)
                    <a href="{{ request()->fullUrlWithQuery(['year' => $yOption]) }}"
                        class="px-2.5 py-1 rounded-lg text-xs font-extrabold transition {{ (int) $currentYear === (int) $yOption ? 'bg-white text-emerald-800 shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                        {{ $yOption }}
                    </a>
                @endforeach
            </div>

            <a href="{{ route('quarterly-reports.index', array_filter([
                'year' => $currentYear,
                'quarter' => ($af['period_type'] ?? 'year') === 'quarter' ? ($af['quarter'] ?? null) : null,
                'operating_unit_id' => ($af['operating_unit_id'] ?? 'all') !== 'all' ? $af['operating_unit_id'] : 'all',
                'fund_source_id' => ($af['fund_source_id'] ?? 'all') !== 'all' ? $af['fund_source_id'] : null,
                'validated_only' => ! empty($af['validated_only']) ? 1 : null,
            ])) }}"
                class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold transition shadow-2xs whitespace-nowrap">
                BAR-1 Matrix &rarr;
            </a>
        </div>
    </div>

    <div class="p-5 grid grid-cols-1 xl:grid-cols-12 gap-5">
        <!-- Chart 1: Monthly Physical Trajectory -->
        <div class="xl:col-span-8 p-4 rounded-xl border border-slate-200/80 bg-slate-50/30 space-y-2.5">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-600">{{ $trendTitle }}</h4>
                <span class="text-[11px] font-semibold text-slate-400">Bar: Volume &bull; Line: %</span>
            </div>
            <div class="h-64 relative">
                <canvas id="bpiMonthlyTrajectoryChart"></canvas>
            </div>
        </div>

        <!-- Chart 2: Delivery Status Donut -->
        <div class="xl:col-span-4 p-4 rounded-xl border border-slate-200/80 bg-slate-50/30 flex flex-col justify-between space-y-2.5">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-600">Delivery Status Mix</h4>
                <span class="text-[11px] font-bold text-emerald-700">{{ number_format((float) ($ba['accomplishment_pct'] ?? 0), 1) }}% Bureau Avg</span>
            </div>
            <div class="h-52 relative flex items-center justify-center">
                <canvas id="bpiStatusDonutChart"></canvas>
            </div>
            <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-200/70 text-center text-[11px]">
                <div class="p-1.5 rounded-lg bg-emerald-50 text-emerald-800 font-bold">
                    {{ $chartPayload['status_distribution']['on_track'] }} On Track
                </div>
                <div class="p-1.5 rounded-lg bg-amber-50 text-amber-800 font-bold">
                    {{ $chartPayload['status_distribution']['caution'] }} Caution
                </div>
                <div class="p-1.5 rounded-lg bg-rose-50 text-rose-800 font-bold">
                    {{ $chartPayload['status_distribution']['critical'] }} Critical
                </div>
            </div>
        </div>

        <!-- Chart 3: Funding Source / Banner Accomplishment -->
        <div class="xl:col-span-6 p-4 rounded-xl border border-slate-200/80 bg-slate-50/30 space-y-2.5">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-600">Funding Source / Banner Accomplishment (%)</h4>
                <span class="text-[11px] text-slate-400">{{ count($chartPayload['fund_source_breakdown']) }} fund source(s)</span>
            </div>
            <div class="h-56 relative">
                <canvas id="bpiFundSourceChart"></canvas>
            </div>
        </div>

        <!-- Chart 4: Operating Unit Ranking -->
        <div class="xl:col-span-6 p-4 rounded-xl border border-slate-200/80 bg-slate-50/30 space-y-2.5">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-600">Operating Unit Accomplishment Ranking (%)</h4>
                <span class="text-[11px] text-slate-400">{{ count($chartPayload['ou_performance']) }} active unit(s)</span>
            </div>
            <div class="h-56 relative">
                <canvas id="bpiOuRankingChart"></canvas>
            </div>
            @if (! empty($chartPayload['ou_performance']))
                <div class="flex flex-wrap gap-1.5 pt-1">
                    @foreach (array_slice($chartPayload['ou_performance'], 0, 7) as $ouPerf)
                        <a href="{{ $ouPerf['bar1_url'] }}"
                            class="px-2 py-0.5 rounded-lg text-[10px] font-bold border border-slate-200 bg-white hover:border-emerald-400 hover:text-emerald-700 transition">
                            {{ $ouPerf['code'] }} ({{ number_format((float) $ouPerf['accomplishment_pct'], 0) }}%)
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

<script type="application/json" id="bpiAnalyticsChartData">@json($chartPayload)</script>
<script>
    (function() {
        function initBpiAnalyticsCharts() {
            const dataEl = document.getElementById('bpiAnalyticsChartData');
            if (!dataEl || dataEl.dataset.initialized === '1' || typeof window.Chart === 'undefined') return;
            dataEl.dataset.initialized = '1';
            const Chart = window.Chart;
            const payload = JSON.parse(dataEl.textContent || '{}');

        const trendCanvas = document.getElementById('bpiMonthlyTrajectoryChart');
        if (trendCanvas && Array.isArray(payload.monthly_trend)) {
            new Chart(trendCanvas, {
                type: 'bar',
                data: {
                    labels: payload.monthly_trend.map((m) => m.short),
                    datasets: [
                        {
                            label: 'Target',
                            data: payload.monthly_trend.map((m) => m.target_sum),
                            backgroundColor: 'rgba(148, 163, 184, 0.45)',
                            borderRadius: 4,
                            yAxisID: 'y',
                        },
                        {
                            label: 'Actual',
                            data: payload.monthly_trend.map((m) => m.actual_sum),
                            backgroundColor: 'rgba(5, 150, 105, 0.85)',
                            borderRadius: 4,
                            yAxisID: 'y',
                        },
                        {
                            type: 'line',
                            label: '% Accomp',
                            data: payload.monthly_trend.map((m) => m.accomplishment_pct ?? 0),
                            borderColor: '#4338ca',
                            backgroundColor: '#4338ca',
                            tension: 0.3,
                            borderWidth: 2,
                            pointRadius: 3,
                            yAxisID: 'y1',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                    scales: {
                        y: { beginAtZero: true, grid: { color: 'rgba(226, 232, 240, 0.6)' } },
                        y1: { beginAtZero: true, suggestedMax: 120, position: 'right', grid: { drawOnChartArea: false }, ticks: { callback: (v) => v + '%' } },
                    },
                },
            });
        }

        const donutCanvas = document.getElementById('bpiStatusDonutChart');
        if (donutCanvas && payload.status_distribution) {
            const dist = payload.status_distribution;
            const total = dist.on_track + dist.caution + dist.critical;
            new Chart(donutCanvas, {
                type: 'doughnut',
                data: {
                    labels: ['On Track', 'Caution', 'Critical'],
                    datasets: [{
                        data: total > 0 ? [dist.on_track, dist.caution, dist.critical] : [1, 0, 0],
                        backgroundColor: total > 0 ? ['#10b981', '#f59e0b', '#f43f5e'] : ['#e2e8f0', '#f59e0b', '#f43f5e'],
                        borderWidth: 0,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '68%',
                    plugins: { legend: { display: false } },
                },
            });
        }

        const barColor = (pct) => pct >= 100 ? '#10b981' : (pct >= 80 ? '#f59e0b' : '#f43f5e');

        const fsCanvas = document.getElementById('bpiFundSourceChart');
        if (fsCanvas && Array.isArray(payload.fund_source_breakdown)) {
            const rows = payload.fund_source_breakdown;
            new Chart(fsCanvas, {
                type: 'bar',
                data: {
                    labels: rows.map((r) => r.code),
                    datasets: [{
                        label: '% Accomp',
                        data: rows.map((r) => r.accomplishment_pct),
                        backgroundColor: rows.map((r) => barColor(r.accomplishment_pct)),
                        borderRadius: 6,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: { x: { beginAtZero: true, suggestedMax: 120, ticks: { callback: (v) => v + '%' } } },
                },
            });
        }

        const ouCanvas = document.getElementById('bpiOuRankingChart');
        if (ouCanvas && Array.isArray(payload.ou_performance)) {
            const topOus = payload.ou_performance.slice(0, 10);
            new Chart(ouCanvas, {
                type: 'bar',
                data: {
                    labels: topOus.map((r) => r.code),
                    datasets: [{
                        label: '% Accomp',
                        data: topOus.map((r) => r.accomplishment_pct),
                        backgroundColor: topOus.map((r) => barColor(r.accomplishment_pct)),
                        borderRadius: 6,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: { x: { beginAtZero: true, suggestedMax: 120, ticks: { callback: (v) => v + '%' } } },
                },
            });
        }
        }

        if (typeof window.Chart !== 'undefined') {
            initBpiAnalyticsCharts();
        } else {
            window.addEventListener('bpi:charts-ready', initBpiAnalyticsCharts, { once: true });
            document.addEventListener('DOMContentLoaded', initBpiAnalyticsCharts);
        }
    })();
</script>
