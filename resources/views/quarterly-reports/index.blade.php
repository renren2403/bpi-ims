@extends('layouts.app')
@section('title', 'Quarterly DBM BAR No. 1 Physical Accomplishment Report')

@section('content')
    @php
        $quarterTitle = $selectedQuarter ? "Q{$selectedQuarter}" : 'Full Year (Q1-Q4)';
        $exportParams = array_filter([
            'year' => $year,
            'quarter' => $quarterQueryParam,
            'operating_unit_id' => $isPmoOrExec ? ($ouQueryParam ?? $selectedOuId) : null,
            'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null,
            'validated_only' => $validatedOnly ? 1 : null,
        ], fn (mixed $v): bool => $v !== null && $v !== '');
    @endphp

    <div class="space-y-3.5">
        <!-- 1. Header & Exports -->
        <div class="flex flex-col xl:flex-row justify-between xl:items-center gap-3.5">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl font-black text-slate-900 tracking-tight">Quarterly DBM BAR No. 1 Report</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 uppercase tracking-wide border border-emerald-200/70">
                        FY {{ $year }} &bull; {{ $quarterTitle }}
                    </span>
                    @if ($isAllOperatingUnits)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 uppercase tracking-wide border border-slate-200">
                            🌐 All Operating Units
                        </span>
                    @elseif ($selectedOu)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 uppercase tracking-wide border border-slate-200">
                            🏛️ {{ $selectedOu->name }} ({{ $selectedOu->code }})
                        </span>
                    @endif
                    @if ($isConsolidatedFundSources)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-700 text-white uppercase tracking-wide border border-indigo-700">
                            {{ $isAllOperatingUnits ? 'BUREAU-WIDE CONSOLIDATED' : 'ALL FUNDING SOURCES (CONSOLIDATED)' }}
                        </span>
                    @elseif ($selectedFundSource)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-100 text-indigo-800 uppercase tracking-wide border border-indigo-200">
                            [{{ $selectedFundSource->code }}] {{ $selectedFundSource->name }}{{ $isAllOperatingUnits ? ' (BANNER CONSOLIDATED)' : '' }}
                        </span>
                    @endif
                    @if ($validatedOnly)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200 uppercase tracking-wider">
                            PMO Validated Only
                        </span>
                    @endif
                </div>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Quarterly physical targets vs. actual accomplishments rolled up from monthly reports against PMO-approved BED-2 baselines.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0 self-start xl:self-auto">
                @if ($bar1Rows->isNotEmpty())
                    <div class="inline-flex rounded-xl shadow-2xs border border-slate-200 bg-white overflow-hidden text-xs">
                        <a href="{{ route('quarterly-reports.export.print', $exportParams) }}"
                            target="_blank"
                            class="px-3.5 py-1.5 hover:bg-slate-50 text-slate-700 font-bold transition inline-flex items-center gap-1.5 border-r border-slate-200/80 whitespace-nowrap"
                            title="Print Official DBM BAR Form No. 1">
                            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span>Print BAR-1</span>
                        </a>
                        <a href="{{ route('quarterly-reports.export.csv', $exportParams) }}"
                            class="px-3.5 py-1.5 hover:bg-slate-50 text-emerald-700 font-bold transition inline-flex items-center gap-1.5 border-r border-slate-200/80 whitespace-nowrap"
                            title="Download DBM BAR-1 CSV">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>CSV</span>
                        </a>
                        <a href="{{ route('quarterly-reports.export.xlsx', $exportParams) }}"
                            class="px-3.5 py-1.5 hover:bg-emerald-50 text-emerald-800 font-extrabold transition inline-flex items-center gap-1 whitespace-nowrap border-r border-slate-200/80"
                            title="Download Formatted DBM BAR-1 Excel (.xlsx)">
                            <span>Excel (.xlsx)</span>
                        </a>
                        <a id="btn-quarterly-evidence-pack"
                            href="{{ route('quarterly-reports.export.evidence-pack', $exportParams) }}"
                            class="px-3.5 py-1.5 hover:bg-amber-50 text-amber-800 font-extrabold transition inline-flex items-center gap-1.5 whitespace-nowrap"
                            title="Download all attached MOV proofs for this quarterly/YTD scope as a .zip archive">
                            <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                            </svg>
                            <span>Evidence Pack (.zip)</span>
                            <span class="px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-black">({{ $evidenceMovCount ?? 0 }})</span>
                        </a>
                    </div>
                @endif
            </div>
        </div>

        <!-- 2. Filter Bar -->
        <div class="bg-white p-3 rounded-xl border border-slate-200/80 shadow-2xs space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Fiscal Year Tabs -->
                    <div class="inline-flex items-center p-0.5 rounded-xl bg-slate-100 border border-slate-200/80">
                        <span class="px-2.5 text-[9.5px] font-black text-slate-400 uppercase tracking-wider">FY:</span>
                        @foreach ($availableYears as $y)
                            <a href="{{ route('quarterly-reports.index', array_filter(['year' => $y, 'quarter' => $quarterQueryParam, 'operating_unit_id' => $isPmoOrExec ? ($ouQueryParam ?? $selectedOuId) : null, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null, 'validated_only' => $validatedOnly ? 1 : null], fn (mixed $v): bool => $v !== null && $v !== '')) }}"
                                class="px-2.5 py-1 rounded-lg text-xs font-extrabold transition {{ $year === $y ? 'bg-white text-emerald-800 shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                                {{ $y }}
                            </a>
                        @endforeach
                    </div>

                    <!-- Quarter Switcher -->
                    <div class="inline-flex items-center p-0.5 rounded-xl bg-slate-100 border border-slate-200/80">
                        @foreach (['all' => 'Full Year (Q1-Q4)', '1' => 'Q1', '2' => 'Q2', '3' => 'Q3', '4' => 'Q4'] as $qKey => $qLabel)
                            <a href="{{ route('quarterly-reports.index', array_filter(['year' => $year, 'quarter' => $qKey, 'operating_unit_id' => $isPmoOrExec ? ($ouQueryParam ?? $selectedOuId) : null, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null, 'validated_only' => $validatedOnly ? 1 : null], fn (mixed $v): bool => $v !== null && $v !== '')) }}"
                                class="px-2.5 py-1 rounded-lg text-xs font-extrabold transition {{ $quarterQueryParam === $qKey ? 'bg-slate-900 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                                {{ $qLabel }}
                            </a>
                        @endforeach
                    </div>
                </div>

                <!-- OU, Fund Source & Validated-Only Controls -->
                <form method="GET" action="{{ route('quarterly-reports.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="year" value="{{ $year }}">
                    <input type="hidden" name="quarter" value="{{ $quarterQueryParam }}">

                    @if ($isPmoOrExec)
                        <select name="operating_unit_id" onchange="this.form.submit()"
                            class="px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50/70 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
                            <option value="all" {{ $isAllOperatingUnits ? 'selected' : '' }}>
                                🌐 All Operating Units (Consolidated)
                            </option>
                            @foreach ($operatingUnits as $ou)
                                <option value="{{ $ou->id }}" {{ (! $isAllOperatingUnits && (int) $selectedOuId === (int) $ou->id) ? 'selected' : '' }}>
                                    {{ $ou->name }} ({{ $ou->code }})
                                </option>
                            @endforeach
                        </select>
                    @endif

                    <select name="fund_source_id" onchange="this.form.submit()"
                        class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50/60 text-xs font-bold text-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                        @if ($approvedFundSourceIds->count() > 1 || $isConsolidatedFundSources)
                            <option value="all" {{ $isConsolidatedFundSources ? 'selected' : '' }}>
                                {{ $isAllOperatingUnits ? 'All Funding Sources (Bureau-Wide Consolidated' : 'All Funding Sources (Consolidated' }} &mdash; {{ $approvedFundSourceIds->count() }})
                            </option>
                        @endif
                        @foreach ($fundSources as $fs)
                            <option value="{{ $fs->id }}" {{ (! $isConsolidatedFundSources && (int) $selectedFundSourceId === (int) $fs->id) ? 'selected' : '' }}>
                                [{{ $fs->code }}] {{ $fs->name }}
                            </option>
                        @endforeach
                    </select>

                    <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50/70 text-xs font-bold text-slate-700 cursor-pointer hover:bg-slate-100 transition">
                        <input type="checkbox" name="validated_only" value="1" onchange="this.form.submit()"
                            {{ $validatedOnly ? 'checked' : '' }}
                            class="rounded text-emerald-600 focus:ring-emerald-500">
                        <span>PMO Validated Only</span>
                    </label>
                </form>
            </div>
        </div>

        <!-- 3. KPI Summary Strip -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Indicators Tracked</p>
                <p class="text-xl font-black text-slate-900 font-mono mt-1">{{ $bar1Summary['total_indicators'] }}</p>
                <p class="text-[10.5px] text-slate-500 mt-0.5">
                    Across {{ $bar1Summary['operating_unit_count'] }} OU(s) &bull; {{ $bar1Summary['fund_source_count'] }} Fund Source(s)
                </p>
            </div>
            <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Avg. Accomplishment</p>
                <p class="text-xl font-black text-emerald-700 font-mono mt-1">
                    {{ $bar1Summary['avg_accomplishment_pct'] !== null ? number_format($bar1Summary['avg_accomplishment_pct'], 1).'%' : 'N/A' }}
                </p>
                <p class="text-[10.5px] text-slate-500 mt-0.5">
                    {{ $selectedQuarter ? "Q{$selectedQuarter} target rate" : 'Full-year target rate' }}
                </p>
            </div>
            <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">On Track vs. Slippage</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="text-xl font-black text-emerald-700 font-mono">{{ $bar1Summary['on_track_count'] }}</span>
                    <span class="text-xs font-bold text-slate-400">/</span>
                    <span class="text-xl font-black {{ $bar1Summary['slippage_count'] > 0 ? 'text-rose-600' : 'text-slate-400' }} font-mono">
                        {{ $bar1Summary['slippage_count'] }}
                    </span>
                </div>
                <p class="text-[10.5px] text-slate-500 mt-0.5">On Track / Below Target</p>
            </div>
            <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">PMO Validated Reports</p>
                <p class="text-xl font-black text-indigo-700 font-mono mt-1">
                    {{ $bar1Summary['validated_monthly_reports'] }} / {{ $bar1Summary['total_monthly_reports'] }}
                </p>
                <p class="text-[10.5px] text-slate-500 mt-0.5">
                    {{ $validatedOnly ? 'Excluding unvalidated drafts/submissions' : 'Including saved & endorsed monthly sheets' }}
                </p>
            </div>
        </div>

        <!-- 4. Matrix Table -->
        @if ($bar1Rows->isEmpty())
            <div class="p-6 rounded-2xl bg-white border border-slate-200 text-center space-y-2 shadow-2xs">
                <div class="text-2xl">📊</div>
                <h3 class="text-sm font-extrabold text-slate-900">No Approved FY {{ $year }} BED-2 Baseline Found</h3>
                <p class="text-xs text-slate-500 max-w-lg mx-auto">
                    Quarterly BAR-1 reporting requires PMO-approved BED-2 baselines for the selected Operating Unit and Funding Source.
                </p>
            </div>
        @else
            <div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto sheet-scroll-container">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead class="select-none">
                            @if ($selectedQuarter === null)
                                <tr class="text-[10px] font-black uppercase tracking-wider border-b border-slate-300 text-white">
                                    <th rowspan="2" class="py-2.5 px-3 bg-emerald-950 border-r border-emerald-900 min-w-[280px] align-middle">
                                        Program / Activity / Key Indicator
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-2.5 text-right bg-emerald-950 border-r border-emerald-900 min-w-[92px] align-middle">
                                        Annual Target
                                    </th>
                                    <th colspan="3" class="py-1.5 px-2 text-center bg-sky-800 border-r border-sky-700">Q1 (Jan-Mar)</th>
                                    <th colspan="3" class="py-1.5 px-2 text-center bg-indigo-800 border-r border-indigo-700">Q2 (Apr-Jun)</th>
                                    <th colspan="3" class="py-1.5 px-2 text-center bg-amber-700 border-r border-amber-600">Q3 (Jul-Sep)</th>
                                    <th colspan="3" class="py-1.5 px-2 text-center bg-purple-800 border-r border-purple-700">Q4 (Oct-Dec)</th>
                                    <th colspan="3" class="py-1.5 px-2 text-center bg-emerald-900 border-r border-emerald-800">Full Year Total</th>
                                    <th rowspan="2" class="py-2.5 px-3 text-left bg-slate-900 min-w-[200px] align-middle">
                                        Remarks / Slippage RCA
                                    </th>
                                </tr>
                                <tr class="text-[9.5px] font-black uppercase tracking-wider border-b border-slate-300 text-white">
                                    @foreach ([1 => 'bg-sky-700', 2 => 'bg-indigo-700', 3 => 'bg-amber-600', 4 => 'bg-purple-700'] as $qNum => $bgCls)
                                        <th class="py-1.5 px-2 text-right {{ $bgCls }} border-r border-white/15 min-w-[68px]">Tgt</th>
                                        <th class="py-1.5 px-2 text-right {{ $bgCls }} border-r border-white/15 min-w-[68px]">Act</th>
                                        <th class="py-1.5 px-2 text-center {{ $bgCls }} border-r border-white/25 min-w-[58px]">%</th>
                                    @endforeach
                                    <th class="py-1.5 px-2 text-right bg-emerald-800 border-r border-white/15 min-w-[80px]">Actual</th>
                                    <th class="py-1.5 px-2 text-center bg-emerald-800 border-r border-white/15 min-w-[68px]">%</th>
                                    <th class="py-1.5 px-2 text-right bg-emerald-800 border-r border-white/25 min-w-[78px]">Variance</th>
                                </tr>
                            @else
                                <tr class="text-[10px] font-black uppercase tracking-wider border-b border-slate-300 text-white">
                                    <th rowspan="2" class="py-2.5 px-3 bg-emerald-950 border-r border-emerald-900 min-w-[280px] align-middle">
                                        Program / Activity / Key Indicator
                                    </th>
                                    <th colspan="3" class="py-1.5 px-2 text-center bg-blue-800 border-r border-blue-700">
                                        Q{{ $selectedQuarter }} Monthly Actuals
                                    </th>
                                    <th colspan="4" class="py-1.5 px-2 text-center bg-indigo-800 border-r border-indigo-700">
                                        Q{{ $selectedQuarter }} Physical Accomplishment
                                    </th>
                                    <th colspan="2" class="py-1.5 px-2 text-center bg-emerald-900 border-r border-emerald-800">
                                        YTD Through Q{{ $selectedQuarter }}
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-3 text-left bg-slate-900 min-w-[220px] align-middle">
                                        Q{{ $selectedQuarter }} Remarks / RCA
                                    </th>
                                </tr>
                                <tr class="text-[9.5px] font-black uppercase tracking-wider border-b border-slate-300 text-white">
                                    @foreach ($focusMonths as $fm)
                                        <th class="py-1.5 px-2 text-right bg-blue-700 border-r border-white/15 min-w-[74px]">
                                            {{ $monthShorts[$fm] ?? "M{$fm}" }}
                                        </th>
                                    @endforeach
                                    <th class="py-1.5 px-2 text-right bg-indigo-700 border-r border-white/15 min-w-[80px]">Q{{ $selectedQuarter }} Target</th>
                                    <th class="py-1.5 px-2 text-right bg-indigo-700 border-r border-white/15 min-w-[80px]">Q{{ $selectedQuarter }} Actual</th>
                                    <th class="py-1.5 px-2 text-center bg-indigo-700 border-r border-white/15 min-w-[66px]">Q{{ $selectedQuarter }} %</th>
                                    <th class="py-1.5 px-2 text-right bg-indigo-700 border-r border-white/25 min-w-[80px]">Variance</th>
                                    <th class="py-1.5 px-2 text-right bg-emerald-800 border-r border-white/15 min-w-[85px]">YTD Actual</th>
                                    <th class="py-1.5 px-2 text-center bg-emerald-800 border-r border-white/25 min-w-[68px]">YTD %</th>
                                </tr>
                            @endif
                        </thead>

                        <tbody class="divide-y divide-slate-100">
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
                                    <tr class="bg-indigo-50 border-t-2 border-b border-indigo-200 select-none">
                                        <td colspan="{{ $colspan }}" class="py-2 px-3 border-l-4 border-l-indigo-700 font-black text-indigo-950 text-xs">
                                            [{{ $sectionFs?->code ?? 'GAA' }}] {{ $sectionFs?->name ?? 'Regular / GAA' }}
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
                                    <tr class="bg-emerald-50 border-t-2 border-b border-emerald-200 select-none">
                                        <td colspan="{{ $colspan }}" class="py-1.5 px-3 border-l-4 border-l-emerald-700 font-black text-emerald-950 text-xs">
                                            🏛️ {{ $sectionOu?->name ?? 'Operating Unit' }} ({{ $sectionOu?->code ?? 'OU' }})
                                        </td>
                                    </tr>
                                @endif

                                @if ($currentCategory !== $categoryTitle)
                                    @php
                                        $currentCategory = $categoryTitle;
                                        $currentActivity = null;
                                    @endphp
                                    <tr class="bg-amber-700/15 border-t border-b border-amber-300/70 select-none">
                                        <td colspan="{{ $colspan }}" class="py-1.5 px-3 border-l-[3px] border-l-purple-600 font-black text-slate-900 text-xs uppercase tracking-wide">
                                            {{ $categoryTitle }}
                                        </td>
                                    </tr>
                                @endif

                                @if ($activity !== '' && $currentActivity !== $activity)
                                    @php $currentActivity = $activity; @endphp
                                    <tr class="bg-indigo-50/40 border-b border-indigo-100 select-none">
                                        <td colspan="{{ $colspan }}" class="py-1 px-3 pl-5 border-l-[3px] border-l-indigo-500 font-extrabold text-slate-900 text-[11px]">
                                            {{ $activity }}
                                        </td>
                                    </tr>
                                @endif

                                <tr class="hover:bg-slate-50/80 transition border-b border-slate-200 align-middle">
                                    <td class="py-2 px-3 pl-6 border-r border-slate-200">
                                        @if ($subActivity !== '')
                                            <p class="font-bold text-slate-900 text-xs">{{ $subActivity }}</p>
                                            <p class="text-[11px] text-slate-600 mt-0.5">{{ $indicatorName }}</p>
                                        @else
                                            <p class="font-bold text-slate-900 text-xs">{{ $indicatorName }}</p>
                                        @endif
                                        <div class="flex items-center gap-1.5 mt-0.5">
                                            @if ($plan->performanceIndicator?->code)
                                                <span class="font-mono text-[9.5px] text-slate-400">{{ $plan->performanceIndicator->code }}</span>
                                            @endif
                                            @if ($row['is_maintained'])
                                                <span class="px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase tracking-wider bg-teal-100 text-teal-800 border border-teal-200">
                                                    &infin; Recurring
                                                </span>
                                            @endif
                                        </div>
                                    </td>

                                    @if ($selectedQuarter === null)
                                        <td class="py-2 px-2.5 text-right font-mono font-bold text-slate-900 border-r border-slate-200 whitespace-nowrap">
                                            {{ number_format((float) $plan->annual_target, 2) }}
                                        </td>

                                        @foreach ([1, 2, 3, 4] as $qNum)
                                            @php
                                                $qData = $row['quarters'][$qNum];
                                                $qPct = $qData['pct'];
                                            @endphp
                                            <td class="py-2 px-2 text-right font-mono text-slate-600 border-r border-slate-100 whitespace-nowrap">
                                                {{ number_format((float) $qData['target'], 2) }}
                                            </td>
                                            <td class="py-2 px-2 text-right font-mono font-bold text-slate-900 border-r border-slate-100 whitespace-nowrap">
                                                {{ number_format((float) $qData['actual'], 2) }}
                                            </td>
                                            <td class="py-2 px-2 text-center border-r border-slate-200 whitespace-nowrap">
                                                @if ($qPct === null)
                                                    <span class="text-[10px] font-bold text-slate-400">N/A</span>
                                                @else
                                                    <span class="px-1.5 py-0.5 rounded font-mono font-extrabold text-[10px] {{ $qPct >= 100 ? 'bg-emerald-100 text-emerald-800' : ($qData['has_data'] ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-500') }}">
                                                        {{ number_format($qPct, 1) }}%
                                                    </span>
                                                @endif
                                            </td>
                                        @endforeach

                                        <td class="py-2 px-2.5 text-right font-mono font-black text-slate-950 bg-emerald-50/30 border-r border-slate-200 whitespace-nowrap">
                                            {{ number_format((float) $row['ytd_actual'], 2) }}
                                        </td>
                                        <td class="py-2 px-2 text-center border-r border-slate-200 whitespace-nowrap">
                                            @if ($row['ytd_pct'] === null)
                                                <span class="text-[10px] font-bold text-slate-400">N/A</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded font-mono font-extrabold text-[10.5px] {{ $row['ytd_pct'] >= 100 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                                    {{ number_format((float) $row['ytd_pct'], 1) }}%
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-2 px-2.5 text-right font-mono font-bold border-r border-slate-200 whitespace-nowrap {{ $row['ytd_variance'] >= -0.0001 ? 'text-emerald-700' : 'text-rose-600' }}">
                                            {{ ($row['ytd_variance'] > 0 ? '+' : '').number_format((float) $row['ytd_variance'], 2) }}
                                        </td>
                                    @else
                                        @foreach ($focusMonths as $fm)
                                            @php $mVal = $row['monthly_actuals'][$fm] ?? null; @endphp
                                            <td class="py-2 px-2 text-right font-mono font-bold text-slate-800 border-r border-slate-100 whitespace-nowrap">
                                                {{ $mVal !== null ? number_format($mVal, 2) : '—' }}
                                            </td>
                                        @endforeach

                                        <td class="py-2 px-2 text-right font-mono font-bold text-slate-900 border-r border-slate-100 whitespace-nowrap">
                                            {{ number_format((float) $row['focus_target'], 2) }}
                                        </td>
                                        <td class="py-2 px-2 text-right font-mono font-black text-slate-950 border-r border-slate-100 whitespace-nowrap">
                                            {{ number_format((float) $row['focus_actual'], 2) }}
                                        </td>
                                        <td class="py-2 px-2 text-center border-r border-slate-100 whitespace-nowrap">
                                            @if ($row['focus_pct'] === null)
                                                <span class="text-[10px] font-bold text-slate-400">N/A</span>
                                            @else
                                                <span class="px-1.5 py-0.5 rounded font-mono font-extrabold text-[10px] {{ $row['focus_pct'] >= 100 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                                    {{ number_format((float) $row['focus_pct'], 1) }}%
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-2 px-2 text-right font-mono font-bold border-r border-slate-200 whitespace-nowrap {{ $row['focus_variance'] >= -0.0001 ? 'text-emerald-700' : 'text-rose-600' }}">
                                            {{ ($row['focus_variance'] > 0 ? '+' : '').number_format((float) $row['focus_variance'], 2) }}
                                        </td>
                                        <td class="py-2 px-2 text-right font-mono font-black text-slate-950 bg-emerald-50/30 border-r border-slate-100 whitespace-nowrap">
                                            {{ number_format((float) $row['ytd_actual'], 2) }}
                                        </td>
                                        <td class="py-2 px-2 text-center border-r border-slate-200 whitespace-nowrap">
                                            @if ($row['ytd_pct'] === null)
                                                <span class="text-[10px] font-bold text-slate-400">N/A</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded font-mono font-extrabold text-[10.5px] {{ $row['ytd_pct'] >= 100 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                                    {{ number_format((float) $row['ytd_pct'], 1) }}%
                                                </span>
                                            @endif
                                        </td>
                                    @endif

                                    <td class="py-2 px-3 text-[11px] text-slate-700">
                                        @if ($row['remarks_summary'] !== '')
                                            <span>{{ $row['remarks_summary'] }}</span>
                                        @elseif (! $row['has_slippage'])
                                            <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-extrabold text-[10px] border border-emerald-200">
                                                ON TRACK
                                            </span>
                                        @else
                                            <span class="text-slate-400 italic">No RCA remarks recorded</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endsection
