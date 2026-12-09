@php
    $da = $divisionAnalytics ?? [];
    $divPayload = [
        'year' => (int) ($currentYear ?? date('Y')),
        'ou_code' => $operatingUnit?->code ?? 'OU',
        'accomplishment_pct' => (float) ($da['accomplishment_pct'] ?? 0),
        'monthly_trend' => $da['monthly_trend'] ?? [],
        'status_distribution' => [
            'on_track' => (int) ($da['on_track_count'] ?? 0),
            'caution' => (int) ($da['caution_count'] ?? 0),
            'critical' => (int) ($da['critical_slippage_count'] ?? 0),
        ],
        'fund_sources' => $da['fund_sources'] ?? [],
    ];
    $yearOptions = $availableYears ?? [(int) ($currentYear ?? date('Y'))];
@endphp

<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row justify-between sm:items-center gap-3 bg-gradient-to-r from-slate-50 via-white to-emerald-50/40">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="font-extrabold text-base text-slate-900">Division Performance Visuals</h3>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200">
                    {{ $operatingUnit?->code ?? 'OU' }} &bull; FY {{ $currentYear }}
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">
                Monthly target-vs-actual physical delivery trajectory and status mix for your Operating Unit.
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

            <a href="{{ route('quarterly-reports.index', ['year' => $currentYear]) }}"
                class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition whitespace-nowrap">
                Quarterly BAR-1 &rarr;
            </a>
        </div>
    </div>

    <div class="p-5 grid grid-cols-1 xl:grid-cols-12 gap-5">
        <div class="xl:col-span-8 p-4 rounded-xl border border-slate-200/80 bg-slate-50/30 space-y-2">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-600">Jan&ndash;Dec Target vs. Actual &amp; % Rate</h4>
                <span class="text-[11px] text-slate-400">{{ number_format($divPayload['accomplishment_pct'], 1) }}% YTD</span>
            </div>
            <div class="h-60 relative">
                <canvas id="bpiDivisionTrendChart"></canvas>
            </div>
        </div>

        <div class="xl:col-span-4 p-4 rounded-xl border border-slate-200/80 bg-slate-50/30 flex flex-col justify-between space-y-3">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-600">Indicator Status Mix</h4>
                <span class="text-[11px] font-bold text-emerald-700">{{ number_format($divPayload['accomplishment_pct'], 1) }}% Avg</span>
            </div>
            <div class="h-44 relative flex items-center justify-center">
                <canvas id="bpiDivisionStatusChart"></canvas>
            </div>
            @if (! empty($divPayload['fund_sources']))
                <div class="flex flex-wrap gap-1.5 pt-2 border-t border-slate-200/70">
                    @foreach ($divPayload['fund_sources'] as $fsRow)
                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-white border border-slate-200 text-slate-700">
                            [{{ $fsRow['code'] }}] {{ number_format((float) $fsRow['accomplishment_pct'], 0) }}%
                        </span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

<script type="application/json" id="bpiDivisionChartData">@json($divPayload)</script>
<script>
    (function() {
        function initBpiDivisionCharts() {
            const el = document.getElementById('bpiDivisionChartData');
            if (!el || el.dataset.initialized === '1' || typeof window.Chart === 'undefined') return;
            el.dataset.initialized = '1';
            const Chart = window.Chart;
            const data = JSON.parse(el.textContent || '{}');

        const trendCanvas = document.getElementById('bpiDivisionTrendChart');
        if (trendCanvas && Array.isArray(data.monthly_trend)) {
            new Chart(trendCanvas, {
                type: 'bar',
                data: {
                    labels: data.monthly_trend.map((m) => m.short),
                    datasets: [
                        { label: 'Target', data: data.monthly_trend.map((m) => m.target_sum), backgroundColor: 'rgba(148,163,184,0.45)', borderRadius: 4, yAxisID: 'y' },
                        { label: 'Actual', data: data.monthly_trend.map((m) => m.actual_sum), backgroundColor: 'rgba(5,150,105,0.85)', borderRadius: 4, yAxisID: 'y' },
                        { type: 'line', label: '% Accomp', data: data.monthly_trend.map((m) => m.accomplishment_pct ?? 0), borderColor: '#4338ca', tension: 0.3, borderWidth: 2, pointRadius: 3, yAxisID: 'y1' },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                    scales: {
                        y: { beginAtZero: true },
                        y1: { beginAtZero: true, suggestedMax: 120, position: 'right', grid: { drawOnChartArea: false }, ticks: { callback: (v) => v + '%' } },
                    },
                },
            });
        }

        const donutCanvas = document.getElementById('bpiDivisionStatusChart');
        if (donutCanvas && data.status_distribution) {
            const d = data.status_distribution;
            const total = d.on_track + d.caution + d.critical;
            new Chart(donutCanvas, {
                type: 'doughnut',
                data: {
                    labels: ['On Track', 'Caution', 'Critical'],
                    datasets: [{
                        data: total > 0 ? [d.on_track, d.caution, d.critical] : [1, 0, 0],
                        backgroundColor: total > 0 ? ['#10b981', '#f59e0b', '#f43f5e'] : ['#e2e8f0', '#f59e0b', '#f43f5e'],
                        borderWidth: 0,
                    }],
                },
                options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } } } },
            });
        }
        }

        if (typeof window.Chart !== 'undefined') {
            initBpiDivisionCharts();
        } else {
            window.addEventListener('bpi:charts-ready', initBpiDivisionCharts, { once: true });
            document.addEventListener('DOMContentLoaded', initBpiDivisionCharts);
        }
    })();
</script>
