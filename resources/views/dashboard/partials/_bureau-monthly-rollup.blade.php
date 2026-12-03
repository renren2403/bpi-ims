@php
    $ba = $bureauAnalytics ?? [];
    $accPct = (float) ($ba['accomplishment_pct'] ?? 0);
    $onTrack = (int) ($ba['on_track_count'] ?? 0);
    $caution = (int) ($ba['caution_count'] ?? 0);
    $critical = (int) ($ba['critical_slippage_count'] ?? 0);
    $rcaReq = (int) ($ba['rca_required_count'] ?? 0);
    $rcaDone = (int) ($ba['rca_completed_count'] ?? 0);
    $rcaCoverage = $rcaReq > 0 ? round(($rcaDone / $rcaReq) * 100) : 100;
    $monthlyTrend = $ba['monthly_trend'] ?? [];
    $slippageHighlights = $ba['slippage_highlights'] ?? collect();
@endphp

<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
    <!-- Header -->
    <div class="p-5 border-b border-slate-100 flex flex-col lg:flex-row justify-between lg:items-center gap-3 bg-gradient-to-r from-emerald-50/60 via-white to-slate-50/40">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="font-extrabold text-base text-slate-900">Bureau-Wide Monthly Physical Rollup &amp; RCA Summary</h3>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200">
                    FY {{ $currentYear }}
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">
                Consolidated monthly accomplishment %, slippage distribution, and Root Cause Analysis (RCA) compliance across all submitted units.
            </p>
        </div>
        <a href="{{ route('monthly-reports.index', ['year' => $currentYear]) }}"
            class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-2xs transition self-start lg:self-auto whitespace-nowrap">
            Open Monthly Sheets &rarr;
        </a>
    </div>

    <!-- Summary Strip -->
    <div class="p-5 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5 border-b border-slate-100 bg-slate-50/40">
        <div class="p-4 rounded-xl bg-white border border-slate-200/80">
            <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Bureau Accomplishment Rate</p>
            <div class="flex items-baseline justify-between mt-1">
                <span class="text-2xl font-black {{ $accPct >= 100 ? 'text-emerald-600' : ($accPct >= 80 ? 'text-amber-600' : 'text-slate-900') }}">
                    {{ number_format($accPct, 1) }}%
                </span>
                <span class="text-[11px] font-bold text-slate-500 font-mono">
                    {{ number_format((float) ($ba['reported_actual_sum'] ?? 0), 1) }} / {{ number_format((float) ($ba['reported_target_sum'] ?? 0), 1) }}
                </span>
            </div>
            <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden mt-2">
                <div class="{{ $accPct >= 100 ? 'bg-emerald-500' : ($accPct >= 80 ? 'bg-amber-500' : 'bg-rose-500') }} h-full rounded-full"
                    style="width: {{ min(100, max(0, $accPct)) }}%"></div>
            </div>
        </div>

        <div class="p-4 rounded-xl bg-white border border-slate-200/80">
            <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Monthly Reports Progress</p>
            <div class="flex items-baseline justify-between mt-1">
                <span class="text-2xl font-black text-emerald-700">{{ $ba['reports_evaluated'] ?? 0 }}</span>
                <span class="text-[11px] font-semibold text-slate-500">
                    of {{ $ba['reports_total'] ?? 0 }} reports evaluated
                </span>
            </div>
            <p class="text-[11px] text-slate-500 mt-2 flex items-center gap-2">
                <span class="font-bold text-indigo-700">{{ $ba['reports_in_review'] ?? 0 }} in review</span>
                <span>&bull;</span>
                <span class="font-bold text-rose-700">{{ $ba['reports_returned'] ?? 0 }} returned</span>
            </p>
        </div>

        <div class="p-4 rounded-xl bg-white border border-slate-200/80">
            <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Indicator Delivery Status</p>
            <div class="flex items-baseline justify-between mt-1">
                <span class="text-2xl font-black text-slate-900">{{ $onTrack }}</span>
                <span class="text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md">On Track (&ge;100%)</span>
            </div>
            <p class="text-[11px] text-slate-500 mt-2 flex items-center gap-2">
                <span class="font-bold text-amber-700">{{ $caution }} Caution (80–99%)</span>
                <span>&bull;</span>
                <span class="font-bold text-rose-700">{{ $critical }} Critical (&lt;80%)</span>
            </p>
        </div>

        <div class="p-4 rounded-xl bg-white border border-slate-200/80">
            <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">RCA Audit Readiness</p>
            <div class="flex items-baseline justify-between mt-1">
                <span class="text-2xl font-black {{ $rcaCoverage === 100 ? 'text-emerald-600' : 'text-amber-600' }}">
                    {{ $rcaReq > 0 ? "{$rcaDone}/{$rcaReq}" : 'Clean' }}
                </span>
                <span class="text-[11px] font-bold {{ $rcaCoverage === 100 ? 'text-emerald-700 bg-emerald-50' : 'text-amber-800 bg-amber-50' }} px-2 py-0.5 rounded-md">
                    {{ $rcaCoverage }}% Complete
                </span>
            </div>
            <p class="text-[11px] text-slate-400 mt-2">
                {{ $rcaReq === 0 ? 'No slippage indicators require RCA.' : '3-part RCA verified on slippage items.' }}
            </p>
        </div>
    </div>

    <!-- 12-Month Breakdown & Slippage Highlights -->
    <div class="p-5 grid grid-cols-1 xl:grid-cols-12 gap-5">
        <!-- Left 7 Cols: Monthly Jan-Dec Rollup Bars -->
        <div class="xl:col-span-7 space-y-3">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Monthly Accomplishment Trajectory (Jan&ndash;Dec {{ $currentYear }})</h4>
                <span class="text-[11px] text-slate-400">Actual vs Target</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
                @foreach ($monthlyTrend as $mRow)
                    @php
                        $mPct = $mRow['accomplishment_pct'];
                        $mBarColor = $mPct === null
                            ? 'bg-slate-200'
                            : ($mPct >= 100 ? 'bg-emerald-500' : ($mPct >= 80 ? 'bg-amber-500' : 'bg-rose-500'));
                        $mTextColor = $mPct === null
                            ? 'text-slate-400'
                            : ($mPct >= 100 ? 'text-emerald-700' : ($mPct >= 80 ? 'text-amber-700' : 'text-rose-700'));
                    @endphp
                    <a href="{{ route('monthly-reports.index', ['year' => $currentYear, 'month' => $mRow['month']]) }}"
                        class="p-3 rounded-xl border {{ $mRow['period_status'] === 'open' ? 'border-emerald-300 bg-emerald-50/40' : 'border-slate-200/80 bg-slate-50/40' }} hover:border-emerald-400 hover:bg-white transition block">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-extrabold text-slate-900">{{ $mRow['short'] }}</span>
                            <span class="text-xs font-black font-mono {{ $mTextColor }}">
                                {{ $mPct !== null ? number_format($mPct, 0).'%' : '—' }}
                            </span>
                        </div>
                        <div class="w-full bg-slate-200/80 h-1.5 rounded-full overflow-hidden my-1.5">
                            <div class="{{ $mBarColor }} h-full rounded-full"
                                style="width: {{ $mPct !== null ? min(100, max(4, $mPct)) : 0 }}%"></div>
                        </div>
                        <div class="flex items-center justify-between text-[10px] text-slate-500 font-medium">
                            <span>{{ $mRow['evaluated_count'] }} eval</span>
                            @if ($mRow['slippage_count'] > 0)
                                <span class="text-rose-600 font-bold">{{ $mRow['slippage_count'] }} slip</span>
                            @elseif ($mRow['period_status'] === 'open')
                                <span class="text-emerald-700 font-bold">Open</span>
                            @else
                                <span>T: {{ number_format($mRow['target_sum'], 0) }}</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        </div>

        <!-- Right 5 Cols: Top Slippage & RCA Watchlist -->
        <div class="xl:col-span-5 space-y-3">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Top Slippage &amp; RCA Watchlist</h4>
                <span class="text-[11px] font-bold text-rose-600">{{ $caution + $critical }} Flagged</span>
            </div>

            <div class="space-y-2.5">
                @forelse ($slippageHighlights as $item)
                    <a href="{{ route('monthly-reports.index', array_filter(['year' => $currentYear, 'month' => $item['month'], 'operating_unit_id' => $item['ou_id'], 'fund_source_id' => $item['fund_source_id']])) }}"
                        class="block p-3 rounded-xl border {{ $item['status'] === 'critical_slippage' ? 'border-rose-200 bg-rose-50/40' : 'border-amber-200 bg-amber-50/40' }} hover:shadow-xs transition">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-black bg-slate-900 text-white">{{ $item['ou_code'] }}</span>
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-indigo-100 text-indigo-800">{{ $item['fund_code'] }}</span>
                                <span class="text-[10.5px] font-bold text-slate-500">{{ $item['month_short'] }}</span>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $item['status'] === 'critical_slippage' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                -{{ number_format($item['slippage_rate'], 1) }}% ({{ number_format($item['actual'], 1) }}/{{ number_format($item['target'], 1) }})
                            </span>
                        </div>
                        <p class="text-xs font-bold text-slate-900 mt-1 line-clamp-1">{{ $item['indicator_name'] }}</p>
                        <p class="text-[11px] text-slate-600 mt-0.5 line-clamp-1">
                            <span class="font-bold">{{ $item['has_full_rca'] ? '✓ RCA:' : '⚠️ Missing RCA:' }}</span>
                            {{ $item['root_cause'] !== '' ? $item['root_cause'] : 'Root cause explanation pending.' }}
                        </p>
                    </a>
                @empty
                    <div class="p-6 rounded-xl border border-dashed border-emerald-200 bg-emerald-50/30 text-center">
                        <p class="text-xs font-extrabold text-emerald-800">Zero Slippage Hotspots</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">All reported indicators for FY {{ $currentYear }} are currently meeting targets.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>
