@php
    $routeName = $routeName ?? 'executive.dashboard';
    $barTitle = $barTitle ?? 'Executive Data Control Bar';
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
    $exportLabel = $af['period_type'] === 'month'
        ? 'Export '.($af['month_names'][$af['month']] ?? 'Month').' .xlsx'
        : ($af['period_type'] === 'quarter' ? "Export Q{$af['quarter']} BAR-1 .xlsx" : 'Export Full-Year BAR-1 .xlsx');
@endphp

<div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm space-y-3">
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-[10.5px] font-black uppercase tracking-wider text-slate-400 pr-1">{{ $barTitle }}</span>

            <!-- Timeframe Mode Pills -->
            <div class="inline-flex items-center p-0.5 rounded-xl bg-slate-100 border border-slate-200/80">
                @foreach (['year' => 'Full Year', 'quarter' => 'Quarterly', 'month' => 'Monthly'] as $pKey => $pLabel)
                    <a href="{{ route($routeName, array_filter([
                        'year' => $currentYear,
                        'period_type' => $pKey,
                        'quarter' => $pKey === 'quarter' ? $af['quarter'] : null,
                        'month' => $pKey === 'month' ? $af['month'] : null,
                        'operating_unit_id' => $af['operating_unit_id'] !== 'all' ? $af['operating_unit_id'] : null,
                        'fund_source_id' => $af['fund_source_id'] !== 'all' ? $af['fund_source_id'] : null,
                        'validated_only' => $af['validated_only'] ? 1 : null,
                    ])) }}"
                        class="px-3 py-1 rounded-lg text-xs font-extrabold transition {{ $af['period_type'] === $pKey ? 'bg-slate-900 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                        {{ $pLabel }}
                    </a>
                @endforeach
            </div>

            @if ($af['period_type'] === 'quarter')
                <div class="inline-flex items-center p-0.5 rounded-xl bg-indigo-50 border border-indigo-200/80">
                    @for ($qNum = 1; $qNum <= 4; $qNum++)
                        <a href="{{ route($routeName, array_filter([
                            'year' => $currentYear,
                            'period_type' => 'quarter',
                            'quarter' => $qNum,
                            'operating_unit_id' => $af['operating_unit_id'] !== 'all' ? $af['operating_unit_id'] : null,
                            'fund_source_id' => $af['fund_source_id'] !== 'all' ? $af['fund_source_id'] : null,
                            'validated_only' => $af['validated_only'] ? 1 : null,
                        ])) }}"
                            class="px-2.5 py-1 rounded-lg text-xs font-extrabold transition {{ (int) $af['quarter'] === $qNum ? 'bg-indigo-700 text-white shadow-2xs' : 'text-indigo-700 hover:bg-indigo-100' }}">
                            Q{{ $qNum }}
                        </a>
                    @endfor
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('executive.briefing.print', $sharedSliceParams) }}" target="_blank"
                class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-extrabold transition shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span>Print ManCom Briefing</span>
            </a>
            <a href="{{ $exportXlsxUrl }}"
                class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold transition shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap">
                <span>{{ $exportLabel }}</span>
            </a>
            @if ($af['has_active_filters'])
                <a href="{{ route($routeName, ['year' => $currentYear]) }}"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 text-xs font-bold transition whitespace-nowrap">
                    Reset Filters
                </a>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route($routeName) }}" class="flex flex-wrap items-center gap-2.5 pt-2 border-t border-slate-100">
        <input type="hidden" name="period_type" value="{{ $af['period_type'] }}">
        @if ($af['period_type'] === 'quarter')
            <input type="hidden" name="quarter" value="{{ $af['quarter'] }}">
        @endif

        @if ($af['period_type'] === 'month')
            <select name="month" onchange="this.form.submit()"
                class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50/70 text-xs font-bold text-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                @foreach ($af['month_names'] as $mNum => $mLabel)
                    <option value="{{ $mNum }}" {{ (int) $af['month'] === (int) $mNum ? 'selected' : '' }}>
                        {{ $mLabel }} {{ $currentYear }}
                    </option>
                @endforeach
            </select>
        @endif

        <select name="operating_unit_id" onchange="this.form.submit()"
            class="px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50/70 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
            <option value="all" {{ $af['operating_unit_id'] === 'all' ? 'selected' : '' }}>
                All Operating Units (Bureau-Wide)
            </option>
            @foreach ($operatingUnits as $ou)
                <option value="{{ $ou->id }}" {{ (string) $af['operating_unit_id'] === (string) $ou->id ? 'selected' : '' }}>
                    {{ $ou->name }} ({{ $ou->code }})
                </option>
            @endforeach
        </select>

        <select name="fund_source_id" onchange="this.form.submit()"
            class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50/60 text-xs font-bold text-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
            <option value="all" {{ $af['fund_source_id'] === 'all' ? 'selected' : '' }}>
                All Funding Sources (Consolidated)
            </option>
            @foreach ($fundSources ?? [] as $fs)
                <option value="{{ $fs->id }}" {{ (string) $af['fund_source_id'] === (string) $fs->id ? 'selected' : '' }}>
                    [{{ $fs->code }}] {{ $fs->name }}
                </option>
            @endforeach
        </select>

        <select name="year" onchange="this.form.submit()"
            class="px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50/70 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
            @foreach ($availableYears ?? [$currentYear] as $yOpt)
                <option value="{{ $yOpt }}" {{ (int) $currentYear === (int) $yOpt ? 'selected' : '' }}>
                    FY {{ $yOpt }}
                </option>
            @endforeach
        </select>

        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50/70 text-xs font-bold text-slate-700 cursor-pointer hover:bg-slate-100 transition">
            <input type="checkbox" name="validated_only" value="1" onchange="this.form.submit()"
                {{ $af['validated_only'] ? 'checked' : '' }}
                class="rounded text-emerald-600 focus:ring-emerald-500">
            <span>PMO Validated Only</span>
        </label>

        <span class="ml-auto text-[11px] font-semibold text-slate-500">
            Viewing: <strong class="text-slate-800">{{ $af['scope_label'] }}</strong>
        </span>
    </form>
</div>
