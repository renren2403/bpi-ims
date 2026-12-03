@extends('layouts.app')
@section('title', 'Monthly Physical Accomplishment Reports')

@section('content')
    @php
        $monthName = $months[$month] ?? "Month {$month}";
        $monthShort = strtoupper(substr($monthName, 0, 3));
        $statusMeta = match ($reportStatus) {
            'submitted' => ['Submitted to Chief', 'bg-amber-50 text-amber-800 border-amber-200'],
            'head_approved' => ['Endorsed to PMO', 'bg-indigo-50 text-indigo-800 border-indigo-200'],
            'evaluated' => ['Validated & Locked', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
            'returned' => ['Returned for Revision', 'bg-rose-50 text-rose-800 border-rose-200'],
            default => ['Draft / Not Submitted', 'bg-slate-100 text-slate-700 border-slate-200'],
        };
        $canHeadAct = $isHead && $monthlyReport && $monthlyReport->status === 'submitted';
        $canPmoAct = $isPmoReviewer && $monthlyReport && in_array($monthlyReport->status, ['head_approved', 'submitted'], true);
        $canReturnAction = ($canReturnReport ?? false) && $monthlyReport && in_array($monthlyReport->status, ['submitted', 'head_approved'], true);
        $canHeadReturnAct = $canReturnAction && ! $isPmoOrExec && $monthlyReport->status === 'submitted';
        $canPmoReturnAct = $canReturnAction && $isPmoOrExec;
        $allowSaveDraftBtn = $canSaveDraft ?? $canEncode;
        $allowSubmitBtn = $canSubmitToChief ?? $canEncode;
        $allowUploadMovBtn = $canUploadMov ?? $canEncode;
        $allowDeleteMovBtn = $canDeleteMov ?? $canEncode;
    @endphp

    <div class="space-y-3.5">
        <!-- 1. Header & Workflow Action Bar -->
        <div class="flex flex-col xl:flex-row justify-between xl:items-center gap-3.5">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl font-black text-slate-900 tracking-tight">Monthly Physical Accomplishment Report</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 uppercase tracking-wide border border-emerald-200/70">
                        {{ $monthName }} {{ $year }}
                    </span>
                    @if ($selectedOu)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 uppercase tracking-wide border border-slate-200">
                            🏛️ {{ $selectedOu->name }} ({{ $selectedOu->code }})
                        </span>
                    @endif
                    @if ($selectedFundSource)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-100 text-indigo-800 uppercase tracking-wide border border-indigo-200">
                            [{{ $selectedFundSource->code }}] {{ $selectedFundSource->name }}
                        </span>
                    @endif
                    @if ($approvedPlans->isNotEmpty())
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border uppercase tracking-wider {{ $statusMeta[1] }}">
                            {{ $statusMeta[0] }}
                        </span>
                    @endif
                    @if ($isPeriodOpen)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            Reporting Period Open
                        </span>
                    @elseif ($hasActiveUnlock)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-800 border border-amber-200">
                            🔓 Unlocked via Request
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-100 text-slate-500 border border-slate-200">
                            🔒 Period Closed
                        </span>
                    @endif
                </div>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Encode actual monthly accomplishments against PMO-approved BED-2 baselines. Rows below 100% (unless monthly target is 0 or annual target is already completed) require all three Root Cause Analysis entries.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0 self-start xl:self-auto">
                @if ($approvedPlans->isNotEmpty() && $selectedOuId)
                    <div class="inline-flex rounded-xl shadow-2xs border border-slate-200 bg-white overflow-hidden text-xs">
                        <a href="{{ route('monthly-reports.export.print', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $selectedOuId, 'fund_source_id' => $selectedFundSourceId ?? null])) }}"
                            target="_blank"
                            class="px-3 py-1.5 hover:bg-slate-50 text-slate-700 font-bold transition inline-flex items-center gap-1.5 border-r border-slate-200/80 whitespace-nowrap"
                            title="Print Official Monthly Accomplishment Report">
                            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span>Print</span>
                        </a>
                        <a href="{{ route('monthly-reports.export.csv', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $selectedOuId, 'fund_source_id' => $selectedFundSourceId ?? null])) }}"
                            class="px-3 py-1.5 hover:bg-slate-50 text-emerald-700 font-bold transition inline-flex items-center gap-1.5 whitespace-nowrap"
                            title="Download CSV / Excel">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>CSV</span>
                        </a>
                    </div>
                @endif

                @if ($allowSaveDraftBtn)
                    <button type="button" id="btn-monthly-save-draft" onclick="submitMonthlyReport('draft')"
                        class="px-3.5 py-1.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-extrabold text-xs shadow-2xs transition inline-flex items-center gap-1.5 whitespace-nowrap">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" />
                        </svg>
                        <span>Save Draft</span>
                    </button>
                @endif

                @if ($allowSubmitBtn)
                    <button type="button" id="btn-monthly-submit" onclick="submitMonthlyReport('submit')"
                        class="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-xs shadow-emerald-600/20 transition inline-flex items-center gap-1.5 whitespace-nowrap">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                        </svg>
                        <span>Submit to Chief</span>
                    </button>
                @endif

                @if ($canHeadReturnAct)
                    <button type="button" onclick="openMonthlyReturnModal()"
                        class="px-3.5 py-1.5 rounded-xl bg-white border border-rose-200 text-rose-700 hover:bg-rose-50 font-bold text-xs shadow-2xs transition inline-flex items-center gap-1.5 whitespace-nowrap">
                        <span>Return to Encoder</span>
                    </button>
                @endif

                @if ($canHeadAct)
                    <form method="POST" action="{{ route('monthly-reports.head-approve') }}" class="inline"
                        data-confirm="Endorse the {{ $monthName }} {{ $year }} Monthly Accomplishment Report to PMO?"
                        data-confirm-title="Endorse Monthly Report"
                        data-confirm-button="Endorse to PMO"
                        data-confirm-tone="indigo">
                        @csrf
                        <input type="hidden" name="monthly_report_id" value="{{ $monthlyReport->id }}">
                        <button type="submit"
                            class="px-4 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-xs shadow-xs transition whitespace-nowrap">
                            Endorse to PMO
                        </button>
                    </form>
                @endif

                @if ($canPmoReturnAct)
                    <button type="button" onclick="openMonthlyReturnModal()"
                        class="px-3.5 py-1.5 rounded-xl bg-white border border-rose-200 text-rose-700 hover:bg-rose-50 font-bold text-xs shadow-2xs transition inline-flex items-center gap-1.5 whitespace-nowrap">
                        <span>Return</span>
                    </button>
                @endif

                @if ($canPmoAct)
                    <form method="POST" action="{{ route('monthly-reports.evaluate') }}" class="inline"
                        data-confirm="Validate and lock the {{ $monthName }} {{ $year }} Monthly Accomplishment Report?"
                        data-confirm-title="Validate & Lock Report"
                        data-confirm-button="Validate & Lock"
                        data-confirm-tone="emerald">
                        @csrf
                        <input type="hidden" name="monthly_report_id" value="{{ $monthlyReport->id }}">
                        <button type="submit"
                            class="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-xs transition whitespace-nowrap">
                            Validate &amp; Lock
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <!-- 2. Fiscal Year, Unit Selector & Month Reporting Period Switcher -->
        <div class="bg-white p-3 rounded-xl border border-slate-200/80 shadow-2xs space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex items-center p-0.5 rounded-xl bg-slate-100 border border-slate-200/80">
                        <span class="px-2.5 text-[9.5px] font-black text-slate-400 uppercase tracking-wider">FY:</span>
                        @foreach ($availableYears as $y)
                            <a href="{{ route('monthly-reports.index', array_filter(['year' => $y, 'month' => $month, 'operating_unit_id' => $isPmoOrExec ? $selectedOuId : null, 'fund_source_id' => $selectedFundSourceId ?? null])) }}"
                                class="px-2.5 py-1 rounded-lg text-xs font-extrabold transition {{ $year === $y ? 'bg-white text-emerald-800 shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                                {{ $y }}
                            </a>
                        @endforeach
                    </div>

                    <form method="GET" action="{{ route('monthly-reports.index') }}" class="inline-flex flex-wrap items-center gap-2">
                        <input type="hidden" name="year" value="{{ $year }}">
                        <input type="hidden" name="month" value="{{ $month }}">
                        @if ($isPmoOrExec)
                            <select name="operating_unit_id" onchange="this.form.submit()"
                                class="px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50/70 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
                                @foreach ($operatingUnits as $ou)
                                    <option value="{{ $ou->id }}" {{ (int) $selectedOuId === (int) $ou->id ? 'selected' : '' }}>
                                        {{ $ou->name }} ({{ $ou->code }})
                                    </option>
                                @endforeach
                            </select>
                        @endif
                        <select name="fund_source_id" onchange="this.form.submit()"
                            class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50/60 text-xs font-bold text-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                            @foreach ($fundSources as $fs)
                                <option value="{{ $fs->id }}" {{ (int) $selectedFundSourceId === (int) $fs->id ? 'selected' : '' }}>
                                    [{{ $fs->code }}] {{ $fs->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                </div>

                @if ($isPmoReviewer)
                    <a href="{{ route('admin.reporting-periods.index', ['year' => $year]) }}"
                        class="text-xs font-bold text-emerald-700 hover:text-emerald-800 hover:underline">
                        Manage Reporting Cycle Rules &rarr;
                    </a>
                @endif
            </div>

            <!-- 12-Month Tabs -->
            <div class="grid grid-cols-6 sm:grid-cols-12 gap-1.5">
                @foreach ($months as $mNum => $mLabel)
                    @php
                        $periodForMonth = $reportingPeriodsByMonth->get($mNum);
                        $mOpen = $periodForMonth && $periodForMonth->isCurrentlyOpen();
                        $mSelected = $month === $mNum;
                    @endphp
                    <a href="{{ route('monthly-reports.index', array_filter(['year' => $year, 'month' => $mNum, 'operating_unit_id' => $isPmoOrExec ? $selectedOuId : null, 'fund_source_id' => $selectedFundSourceId ?? null])) }}"
                        class="px-2 py-1.5 rounded-xl border text-center transition flex flex-col items-center justify-center gap-0.5 {{ $mSelected ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : ($mOpen ? 'bg-emerald-50/70 text-emerald-900 border-emerald-300 hover:bg-emerald-100/70' : 'bg-slate-50 text-slate-600 border-slate-200/80 hover:bg-slate-100') }}">
                        <span class="text-[11px] font-extrabold">{{ substr($mLabel, 0, 3) }}</span>
                        <span class="text-[9px] font-bold uppercase tracking-wider {{ $mSelected ? ($mOpen ? 'text-emerald-300' : 'text-slate-300') : ($mOpen ? 'text-emerald-700' : 'text-slate-400') }}">
                            {{ $mOpen ? '● Open' : ($periodForMonth ? ucfirst($periodForMonth->status) : 'Closed') }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>

        <!-- Status & Lock Banners -->
        @if ($approvedPlans->isEmpty())
            <div class="p-6 rounded-2xl bg-white border border-slate-200 text-center space-y-2 shadow-2xs">
                <div class="text-2xl">📋</div>
                <h3 class="text-sm font-extrabold text-slate-900">No Approved FY {{ $year }} BED-2 Baseline Found</h3>
                <p class="text-xs text-slate-500 max-w-lg mx-auto">
                    Monthly accomplishments can only be encoded once {{ $selectedOu?->name ?? 'this operating unit' }} has a PMO-approved BED-2 target baseline for FY {{ $year }}.
                </p>
                <div class="pt-1">
                    <a href="{{ route('bed2-plans.index', array_filter(['year' => $year, 'operating_unit_id' => $isPmoOrExec ? $selectedOuId : null, 'fund_source_id' => $selectedFundSourceId ?? null])) }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                        Go to BED-2 Target Plans &rarr;
                    </a>
                </div>
            </div>
        @else
            @if (! $isPeriodOpen && ! $hasActiveUnlock)
                <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200/80 text-amber-900 text-xs flex flex-wrap items-center justify-between gap-2 shadow-2xs">
                    <div class="flex items-center gap-2.5">
                        <span class="text-base shrink-0">🔒</span>
                        <p class="font-semibold">
                            <strong>Reporting Period Locked:</strong> <strong>{{ $monthName }} {{ $year }}</strong> is currently
                            <strong>{{ $reportingPeriod ? strtoupper($reportingPeriod->status) : 'NOT OPEN' }}</strong>.
                            @if ($reportingPeriod?->window_start && now()->lt($reportingPeriod->window_start))
                                Scheduled window opens <strong>{{ $reportingPeriod->window_start->format('M d, Y g:i A') }}</strong>
                                @if ($reportingPeriod->window_end)
                                    until <strong>{{ $reportingPeriod->window_end->format('M d, Y g:i A') }}</strong>.
                                @endif
                            @elseif ($reportingPeriod?->window_end && now()->gt($reportingPeriod->window_end))
                                Submission window ended on <strong>{{ $reportingPeriod->window_end->format('M d, Y g:i A') }}</strong>.
                            @else
                                Encoders can only input accomplishments when PMO opens this reporting period within its scheduled window (or approves an Unlock Request).
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if (! auth()->user()->hasRole('higher-up'))
                            <a href="{{ route('unlock-requests.index', ['year' => $year, 'month' => $month, 'fund_source_id' => $selectedFundSourceId ?? null]) }}"
                                class="px-3 py-1 rounded-lg bg-white border border-amber-300 hover:bg-amber-100 text-amber-900 font-bold text-[11px] whitespace-nowrap transition">
                                Request Unlock &rarr;
                            </a>
                        @endif
                        @if ($isPmoReviewer)
                            <a href="{{ route('admin.reporting-periods.index', ['year' => $year]) }}"
                                class="px-3 py-1 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-[11px] whitespace-nowrap transition">
                                Open Period &rarr;
                            </a>
                        @endif
                    </div>
                </div>
            @endif

            @if ($monthlyReport && $monthlyReport->status === 'returned' && $monthlyReport->remarks)
                <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200/80 text-rose-900 text-xs flex items-start gap-2.5 shadow-2xs">
                    <span class="text-base shrink-0">📝</span>
                    <div>
                        <p class="font-extrabold">Returned for Revision</p>
                        <p class="font-medium mt-0.5">{{ $monthlyReport->remarks }}</p>
                    </div>
                </div>
            @endif

            <!-- Missing RCA Summary Alert Banner -->
            <div id="monthly-rca-warning-banner"
                class="hidden p-3.5 rounded-xl bg-rose-50 border border-rose-200/80 text-rose-900 text-xs flex items-center gap-2.5 shadow-2xs">
                <span class="text-sm shrink-0">⚠️</span>
                <p id="monthly-rca-warning-text" class="font-semibold"></p>
            </div>

            <!-- 3. Monthly Physical Accomplishment Matrix Table -->
            <form id="monthlyReportForm" method="POST" action="{{ route('monthly-reports.save') }}">
                @csrf
                <input type="hidden" name="operating_unit_id" value="{{ $selectedOuId }}">
                <input type="hidden" name="fund_source_id" value="{{ $selectedFundSourceId ?? '' }}">
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="action" id="monthlyFormAction" value="draft">

                <div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden">
                    <div class="overflow-x-auto sheet-scroll-container">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead class="select-none">
                                <!-- Top Group Header Row -->
                                <tr class="text-[10px] font-black uppercase tracking-wider border-b border-slate-300">
                                    <th rowspan="2" class="py-2.5 px-3 bg-emerald-950 text-white border-r border-emerald-900 min-w-[290px] align-middle">
                                        Program / Projects / Activities
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-3 bg-emerald-950 text-white border-r border-emerald-900 min-w-[220px] align-middle">
                                        Unit of Measure / Key Indicator
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-2.5 text-right bg-emerald-950 text-white border-r border-emerald-900 min-w-[95px] align-middle">
                                        Annual Target
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-2.5 text-right bg-emerald-900 text-white border-r border-emerald-800 min-w-[105px] align-middle">
                                        Annual Accomp
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-2.5 text-center bg-emerald-800 text-white border-r border-emerald-700 min-w-[88px] align-middle">
                                        % Accomp
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-2.5 text-right bg-emerald-950 text-white border-r-2 border-slate-400 min-w-[95px] align-middle">
                                        Annual Variance
                                    </th>
                                    <th colspan="4" class="py-1.5 px-2 text-center bg-blue-700 text-white border-r border-blue-600">
                                        {{ $monthShort }} ({{ $monthName }} {{ $year }})
                                    </th>
                                    <th colspan="3" class="py-1.5 px-2 text-center bg-blue-800 text-white border-r border-blue-700">
                                        Root Cause Analysis
                                    </th>
                                    <th rowspan="2" class="py-2.5 px-2.5 text-left bg-slate-900 text-white min-w-[175px] align-middle">
                                        MOV / Evidence
                                    </th>
                                </tr>
                                <!-- Second Column Header Row -->
                                <tr class="text-[10px] font-black uppercase tracking-wider border-b border-slate-300 text-white">
                                    <th class="py-1.5 px-2 text-right bg-blue-600 border-r border-blue-500 min-w-[82px]">Target</th>
                                    <th class="py-1.5 px-2 text-center bg-blue-500 border-r border-blue-400 min-w-[105px]">Accomp</th>
                                    <th class="py-1.5 px-2 text-center bg-blue-600 border-r border-blue-500 min-w-[82px]">% Accomp</th>
                                    <th class="py-1.5 px-2 text-right bg-blue-600 border-r-2 border-slate-400 min-w-[85px]">Variance</th>
                                    <th class="py-1.5 px-2.5 text-left bg-blue-700 border-r border-blue-600 min-w-[180px]">Root Cause</th>
                                    <th class="py-1.5 px-2.5 text-left bg-blue-700 border-r border-blue-600 min-w-[180px]">Correction</th>
                                    <th class="py-1.5 px-2.5 text-left bg-blue-700 border-r border-blue-600 min-w-[180px]">Corrective Action</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-slate-100">
                                @php
                                    $currentCategory = null;
                                    $currentActivity = null;
                                    $currentSubProgram = null;
                                    $currentSubGroup = null;
                                @endphp

                                @foreach ($approvedPlans as $rowIdx => $plan)
                                    @php
                                        $pap = $plan->pap;
                                        $categoryTitle = ! empty(trim($pap?->category ?? ''))
                                            ? strtoupper(trim($pap->category))
                                            : (! empty(trim($pap?->name ?? '')) ? strtoupper(trim($pap->name)) : 'OPERATIONS');

                                        $activity = trim($plan->performanceIndicator?->activity ?? '');
                                        $subProgram = trim($plan->performanceIndicator?->sub_program ?? '');
                                        $subGroup = trim($plan->performanceIndicator?->sub_group ?? '');
                                        $subActivity = trim($plan->performanceIndicator?->sub_activity ?? '');
                                        $indicatorName = $plan->performanceIndicator?->name ?? 'Indicator';

                                        $savedItem = $reportItemsByPlan->get($plan->id);
                                        $monthlyTarget = (float) $plan->{"m{$month}_target"};
                                        $annualTarget = (float) $plan->annual_target;
                                        $isMaintained = $plan->isMaintainedTarget();
                                        $otherActual = (float) ($otherMonthsActuals[$plan->id] ?? 0.0);

                                        $rawActual = old("items.{$rowIdx}.actual", $savedItem ? (string) $savedItem->actual : '');
                                        $actualNumeric = ($rawActual !== null && $rawActual !== '') ? (float) $rawActual : 0.0;
                                        $annualActual = $isMaintained ? $actualNumeric : ($otherActual + $actualNumeric);

                                        $oldRootCause = old("items.{$rowIdx}.root_cause", $savedItem?->root_cause ?? '');
                                        $oldCorrection = old("items.{$rowIdx}.immediate_correction", $savedItem?->immediate_correction ?? '');
                                        $oldPreventative = old("items.{$rowIdx}.preventative_action", $savedItem?->preventative_action ?? '');
                                    @endphp

                                    {{-- Program Header --}}
                                    @if ($currentCategory !== $categoryTitle)
                                        @php
                                            $currentCategory = $categoryTitle;
                                            $currentActivity = null;
                                            $currentSubProgram = null;
                                            $currentSubGroup = null;
                                        @endphp
                                        <tr class="bg-amber-700/15 border-t-2 border-b border-amber-300/70 select-none">
                                            <td colspan="14" class="py-1.5 px-3 border-l-[3px] border-l-purple-600 font-black text-slate-900 text-xs uppercase tracking-wide">
                                                {{ $categoryTitle }}
                                            </td>
                                        </tr>
                                    @endif

                                    {{-- Activity Header --}}
                                    @if ($activity !== '' && $currentActivity !== $activity)
                                        @php
                                            $currentActivity = $activity;
                                            $currentSubProgram = null;
                                            $currentSubGroup = null;
                                        @endphp
                                        <tr class="bg-indigo-50/40 border-b border-indigo-100 select-none">
                                            <td colspan="14" class="py-1.5 px-3 pl-5 border-l-[3px] border-l-indigo-500 font-extrabold text-slate-900 text-[11px]">
                                                {{ $activity }}
                                            </td>
                                        </tr>
                                    @endif

                                    {{-- Sub-Activity Header --}}
                                    @if ($subProgram !== '' && $currentSubProgram !== $subProgram)
                                        @php
                                            $currentSubProgram = $subProgram;
                                            $currentSubGroup = null;
                                        @endphp
                                        <tr class="bg-amber-50/40 border-b border-amber-100 select-none">
                                            <td colspan="14" class="py-1 px-3 pl-7 border-l-[3px] border-l-amber-500 font-bold text-slate-800 text-[11px]">
                                                {{ $subProgram }}
                                            </td>
                                        </tr>
                                    @endif

                                    {{-- Sub-Group Header --}}
                                    @if ($subGroup !== '' && $currentSubGroup !== $subGroup)
                                        @php
                                            $currentSubGroup = $subGroup;
                                        @endphp
                                        <tr class="bg-teal-50/40 border-b border-teal-100 select-none">
                                            <td colspan="14" class="py-1 px-3 pl-9 border-l-[3px] border-l-teal-500 font-bold text-teal-950 text-[11px]">
                                                {{ $subGroup }}
                                            </td>
                                        </tr>
                                    @elseif ($subGroup === '')
                                        @php $currentSubGroup = null; @endphp
                                    @endif

                                    {{-- Indicator Accomplishment Row --}}
                                    <tr class="monthly-item-row hover:bg-slate-50/80 transition border-b border-slate-200 align-middle"
                                        data-row-idx="{{ $rowIdx }}"
                                        data-indicator-label="{{ e($subActivity ? "{$subActivity} — {$indicatorName}" : $indicatorName) }}"
                                        data-monthly-target="{{ $monthlyTarget }}"
                                        data-annual-target="{{ $annualTarget }}"
                                        data-other-actual="{{ $otherActual }}"
                                        data-is-maintained="{{ $isMaintained ? '1' : '0' }}">
                                        <input type="hidden" name="items[{{ $rowIdx }}][bed2_plan_id]" value="{{ $plan->id }}">

                                        <!-- Col 1: Task / Sub-activity -->
                                        <td class="py-2 px-3 {{ $subGroup !== '' ? 'pl-11' : ($subProgram !== '' ? 'pl-9' : 'pl-6') }} border-r border-slate-200 font-bold text-slate-900 text-xs">
                                            {{ $subActivity !== '' ? $subActivity : ($plan->performanceIndicator?->code ?? 'Indicator') }}
                                        </td>

                                        <!-- Col 2: Unit of Measure / Indicator -->
                                        <td class="py-2 px-3 border-r border-slate-200 text-slate-700 text-xs">
                                            <p class="font-medium leading-snug">{{ $indicatorName }}</p>
                                            <div class="flex items-center gap-1.5 mt-0.5">
                                                @if ($plan->performanceIndicator?->code)
                                                    <span class="font-mono text-[9.5px] text-slate-400">{{ $plan->performanceIndicator->code }}</span>
                                                @endif
                                                <span class="px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase tracking-wider {{ $plan->performanceIndicator?->type === 'outcome' ? 'bg-purple-100 text-purple-800' : 'bg-sky-100 text-sky-800' }}">
                                                    {{ $plan->performanceIndicator?->type ?? 'output' }}
                                                </span>
                                                @if ($isMaintained)
                                                    <span class="px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase tracking-wider bg-teal-100 text-teal-800 border border-teal-200">
                                                        &infin; Recurring
                                                    </span>
                                                @endif
                                            </div>
                                        </td>

                                        <!-- Col 3: Annual Target -->
                                        <td class="py-2 px-2.5 text-right font-mono font-bold text-slate-900 border-r border-slate-200 whitespace-nowrap">
                                            {{ number_format($annualTarget, 2) }}
                                        </td>

                                        <!-- Col 4: Annual Accomp (YTD) -->
                                        <td class="py-2 px-2.5 text-right font-mono font-extrabold text-slate-900 border-r border-slate-200 whitespace-nowrap bg-emerald-50/20"
                                            data-annual-actual-cell>
                                            {{ number_format($annualActual, 2) }}
                                        </td>

                                        <!-- Col 5: Annual % Accomp -->
                                        <td class="py-2 px-2 text-center border-r border-slate-200 whitespace-nowrap" data-annual-pct-cell>
                                            <span class="inline-block px-2 py-0.5 rounded-md font-mono font-extrabold text-[11px]" data-annual-pct-badge>--</span>
                                        </td>

                                        <!-- Col 6: Annual Variance -->
                                        <td class="py-2 px-2.5 text-right font-mono font-bold border-r-2 border-slate-300 whitespace-nowrap" data-annual-variance-cell>
                                            0.00
                                        </td>

                                        <!-- Col 7: Month Target -->
                                        <td class="py-2 px-2.5 text-right font-mono font-bold text-slate-900 border-r border-slate-200 bg-blue-50/20 whitespace-nowrap">
                                            {{ number_format($monthlyTarget, 2) }}
                                        </td>

                                        <!-- Col 8: Month Accomp Input -->
                                        <td class="py-1.5 px-2 border-r border-slate-200 bg-blue-50/30">
                                            @if ($canEncode)
                                                <input type="number"
                                                    step="0.01"
                                                    min="0"
                                                    name="items[{{ $rowIdx }}][actual]"
                                                    value="{{ $rawActual }}"
                                                    placeholder="0.00"
                                                    oninput="recalculateMonthlyRow(this.closest('tr'))"
                                                    class="monthly-actual-input w-full px-2 py-1.5 text-right font-mono font-extrabold text-xs text-slate-900 bg-white border border-blue-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500 transition">
                                            @else
                                                <div class="text-right font-mono font-extrabold text-slate-900 px-1.5 py-1">
                                                    {{ $rawActual !== '' ? number_format((float) $rawActual, 2) : '—' }}
                                                </div>
                                            @endif
                                        </td>

                                        <!-- Col 9: Month % Accomp -->
                                        <td class="py-2 px-2 text-center border-r border-slate-200 whitespace-nowrap">
                                            <span class="inline-block px-2 py-0.5 rounded-md font-mono font-extrabold text-[11px]" data-monthly-pct-badge>--</span>
                                        </td>

                                        <!-- Col 10: Month Variance -->
                                        <td class="py-2 px-2.5 text-right font-mono font-bold border-r-2 border-slate-300 whitespace-nowrap" data-monthly-variance-cell>
                                            0.00
                                        </td>

                                        <!-- Cols 11-13: Root Cause Analysis (3 cells) -->
                                        @php
                                            $rcaFields = [
                                                ['key' => 'root_cause', 'label' => 'Root Cause', 'value' => $oldRootCause, 'placeholder' => 'Why target was not met...'],
                                                ['key' => 'immediate_correction', 'label' => 'Correction', 'value' => $oldCorrection, 'placeholder' => 'Immediate fix taken...'],
                                                ['key' => 'preventative_action', 'label' => 'Corrective Action', 'value' => $oldPreventative, 'placeholder' => 'Action to prevent recurrence...'],
                                            ];
                                        @endphp
                                        @foreach ($rcaFields as $rca)
                                            <td class="py-1.5 px-2 border-r border-slate-200 align-middle" data-rca-cell="{{ $rca['key'] }}">
                                                <div data-rca-good-pill class="hidden px-2.5 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 font-extrabold text-[10.5px] text-center tracking-wide uppercase">
                                                    GOOD
                                                </div>
                                                <div data-rca-input-wrap>
                                                    @if ($canEncode)
                                                        <textarea rows="2"
                                                            name="items[{{ $rowIdx }}][{{ $rca['key'] }}]"
                                                            data-rca-input="{{ $rca['key'] }}"
                                                            placeholder="{{ $rca['placeholder'] }}"
                                                            oninput="recalculateMonthlyRow(this.closest('tr'))"
                                                            class="w-full px-2 py-1.5 text-[11px] rounded-lg border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-400 transition resize-y">{{ $rca['value'] }}</textarea>
                                                    @else
                                                        <p class="text-[11px] text-slate-700 whitespace-pre-line">
                                                            {{ trim((string) $rca['value']) !== '' ? $rca['value'] : '—' }}
                                                        </p>
                                                    @endif
                                                </div>
                                            </td>
                                        @endforeach

                                        <!-- Col 14: Means of Verification (MOV) -->
                                        <td class="py-1.5 px-2 align-middle bg-slate-50/40" data-mov-cell="{{ $plan->id }}">
                                            <div class="space-y-1" data-mov-list>
                                                @foreach (($savedItem?->meansOfVerification ?? collect()) as $mov)
                                                    <div class="flex items-center justify-between gap-1 px-2 py-1 rounded-lg bg-white border border-slate-200 text-[10.5px]" data-mov-item="{{ $mov->id }}">
                                                        <a href="{{ route('monthly-reports.mov.download', $mov) }}"
                                                            class="truncate max-w-[120px] font-semibold text-emerald-700 hover:underline"
                                                            title="{{ $mov->file_name }}">
                                                            📎 {{ $mov->file_name }}
                                                        </a>
                                                        @if ($allowDeleteMovBtn)
                                                            <button type="button"
                                                                onclick="deleteMovFile('{{ route('monthly-reports.mov.destroy', $mov) }}', this)"
                                                                class="text-slate-400 hover:text-rose-600 font-bold leading-none shrink-0"
                                                                title="Remove file">&times;</button>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                            @if ($allowUploadMovBtn)
                                                <label class="mt-1 inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-white hover:bg-emerald-50 border border-dashed border-slate-300 hover:border-emerald-400 text-[10.5px] font-bold text-slate-600 hover:text-emerald-800 cursor-pointer transition">
                                                    <input type="file" class="hidden" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.csv"
                                                        onchange="uploadMovFile(this, {{ $plan->id }}, {{ $year }}, {{ $month }})">
                                                    <span>+ Attach MOV</span>
                                                </label>
                                            @elseif (($savedItem?->meansOfVerification?->count() ?? 0) === 0)
                                                <span class="text-[10.5px] text-slate-400 italic">No file attached</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
        @endif
    </div>

    @if ($monthlyReport && ($canHeadReturnAct || $canPmoReturnAct))
        <!-- Return Monthly Report Modal -->
        <div id="monthlyReturnModal"
            class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-sm font-extrabold text-slate-900">Return Monthly Report for Revision</h3>
                    <button type="button" onclick="closeMonthlyReturnModal()"
                        class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
                </div>
                <form method="POST" action="{{ route('monthly-reports.return') }}" class="p-5 space-y-3 text-xs">
                    @csrf
                    <input type="hidden" name="monthly_report_id" value="{{ $monthlyReport->id }}">
                    <div>
                        <label for="monthlyReturnRemarks" class="block font-bold text-slate-700 mb-1">
                            Revision Instructions <span class="text-rose-500">*</span>
                        </label>
                        <textarea id="monthlyReturnRemarks" name="remarks" required rows="3"
                            placeholder="Specify corrections needed in accomplishments or root cause analysis..."
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" onclick="closeMonthlyReturnModal()"
                            class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition text-xs">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-4 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-extrabold transition text-xs">
                            Return Report
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <script>
        function formatNumber(value) {
            return Number(value || 0).toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            });
        }

        function formatSigned(value) {
            const num = Number(value || 0);
            const prefix = num > 0 ? '+' : '';
            return prefix + formatNumber(num);
        }

        function requiresRootCauseAnalysis(monthlyTarget, monthlyActual, annualTarget, annualActual, isMaintained = false) {
            if (monthlyTarget <= 0) return false;
            if (!isMaintained && annualTarget > 0 && (annualActual + 0.0001) >= annualTarget) return false;
            return (monthlyActual + 0.0001) < monthlyTarget;
        }

        function recalculateMonthlyRow(row) {
            if (!row) return { needsRca: false, missingRca: false, missingActual: false };

            const monthlyTarget = parseFloat(row.dataset.monthlyTarget || '0') || 0;
            const annualTarget = parseFloat(row.dataset.annualTarget || '0') || 0;
            const otherActual = parseFloat(row.dataset.otherActual || '0') || 0;
            const isMaintained = row.dataset.isMaintained === '1';

            const actualInput = row.querySelector('.monthly-actual-input');
            const rawActual = actualInput ? actualInput.value.trim() : null;
            const hasEnteredActual = actualInput ? rawActual !== '' : true;
            const monthlyActual = actualInput
                ? (rawActual !== '' ? (parseFloat(rawActual) || 0) : 0)
                : (isMaintained
                    ? (parseFloat(row.querySelector('[data-annual-actual-cell]')?.textContent.replace(/,/g, '') || '0'))
                    : (parseFloat(row.querySelector('[data-annual-actual-cell]')?.textContent.replace(/,/g, '') || '0') - otherActual));

            const annualActual = isMaintained ? monthlyActual : (otherActual + monthlyActual);
            const annualVariance = annualActual - annualTarget;
            const monthlyVariance = monthlyActual - monthlyTarget;

            const annualActualCell = row.querySelector('[data-annual-actual-cell]');
            const annualPctBadge = row.querySelector('[data-annual-pct-badge]');
            const annualVarCell = row.querySelector('[data-annual-variance-cell]');
            const monthlyPctBadge = row.querySelector('[data-monthly-pct-badge]');
            const monthlyVarCell = row.querySelector('[data-monthly-variance-cell]');

            if (annualActualCell) annualActualCell.textContent = formatNumber(annualActual);
            if (annualVarCell) {
                annualVarCell.textContent = formatSigned(annualVariance);
                annualVarCell.className = 'py-2 px-2.5 text-right font-mono font-bold border-r-2 border-slate-300 whitespace-nowrap ' +
                    (annualVariance >= -0.0001 ? 'text-emerald-700' : 'text-rose-600');
            }
            if (annualPctBadge) {
                const aPct = annualTarget > 0 ? Math.round((annualActual / annualTarget) * 1000) / 10 : 100;
                annualPctBadge.textContent = annualTarget > 0 ? `${aPct}%` : 'GOOD';
                annualPctBadge.className = 'inline-block px-2 py-0.5 rounded-md font-mono font-extrabold text-[11px] ' +
                    (aPct >= 100 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800');
            }

            if (monthlyVarCell) {
                monthlyVarCell.textContent = formatSigned(monthlyVariance);
                monthlyVarCell.className = 'py-2 px-2.5 text-right font-mono font-bold border-r-2 border-slate-300 whitespace-nowrap ' +
                    (monthlyVariance >= -0.0001 ? 'text-emerald-700' : 'text-rose-600');
            }

            const needsRca = requiresRootCauseAnalysis(monthlyTarget, monthlyActual, annualTarget, annualActual, isMaintained);
            const annualMetDespiteShortMonth = !isMaintained && monthlyTarget > 0 && annualTarget > 0 && (annualActual + 0.0001) >= annualTarget && (monthlyActual + 0.0001) < monthlyTarget;

            if (monthlyPctBadge) {
                if (monthlyTarget <= 0) {
                    monthlyPctBadge.textContent = 'N/A (0)';
                    monthlyPctBadge.className = 'inline-block px-2 py-0.5 rounded-md font-mono font-extrabold text-[11px] bg-slate-100 text-slate-600';
                } else {
                    const mPct = Math.round((monthlyActual / monthlyTarget) * 1000) / 10;
                    monthlyPctBadge.textContent = `${mPct}%`;
                    if (!needsRca) {
                        monthlyPctBadge.className = 'inline-block px-2 py-0.5 rounded-md font-mono font-extrabold text-[11px] bg-emerald-100 text-emerald-800';
                    } else {
                        monthlyPctBadge.className = 'inline-block px-2 py-0.5 rounded-md font-mono font-extrabold text-[11px] bg-rose-600 text-white';
                    }
                }
            }

            let missingRca = false;
            row.querySelectorAll('[data-rca-cell]').forEach(cell => {
                const goodPill = cell.querySelector('[data-rca-good-pill]');
                const inputWrap = cell.querySelector('[data-rca-input-wrap]');
                const textarea = cell.querySelector('[data-rca-input]');
                const textVal = textarea ? textarea.value.trim() : (inputWrap?.textContent.trim() || '');
                const hasSavedText = textVal !== '' && textVal !== '—';

                if (!needsRca && !hasSavedText) {
                    if (goodPill) {
                        goodPill.textContent = annualMetDespiteShortMonth ? 'GOOD • ANNUAL MET' : 'GOOD';
                        goodPill.classList.remove('hidden');
                    }
                    if (inputWrap) inputWrap.classList.add('hidden');
                    cell.classList.remove('bg-rose-50/60');
                } else {
                    if (goodPill) goodPill.classList.add('hidden');
                    if (inputWrap) inputWrap.classList.remove('hidden');

                    if (needsRca && textVal === '') {
                        missingRca = true;
                        cell.classList.add('bg-rose-50/50');
                        if (textarea) {
                            textarea.classList.add('border-rose-400', 'ring-1', 'ring-rose-200');
                            textarea.classList.remove('border-emerald-300');
                        }
                    } else {
                        cell.classList.remove('bg-rose-50/50');
                        if (textarea) {
                            textarea.classList.remove('border-rose-400', 'ring-1', 'ring-rose-200');
                            textarea.classList.toggle('border-emerald-300', needsRca && textVal !== '');
                        }
                    }
                }
            });

            return {
                needsRca,
                missingRca,
                missingActual: actualInput ? !hasEnteredActual : false,
            };
        }

        function refreshAllMonthlyRows() {
            const rows = document.querySelectorAll('.monthly-item-row');
            let missingRcaRows = 0;

            rows.forEach(row => {
                const state = recalculateMonthlyRow(row);
                if (state.missingRca) missingRcaRows++;
            });

            const banner = document.getElementById('monthly-rca-warning-banner');
            const bannerText = document.getElementById('monthly-rca-warning-text');
            if (banner && bannerText) {
                if (missingRcaRows > 0) {
                    bannerText.innerHTML = `<strong>Root Cause Analysis Required:</strong> ${missingRcaRows} indicator row(s) are currently below 100% of this month's target (and have not yet met the annual target). Fill in <strong>Root Cause</strong>, <strong>Correction</strong>, and <strong>Corrective Action</strong> before submitting.`;
                    banner.classList.remove('hidden');
                } else {
                    banner.classList.add('hidden');
                }
            }

            return missingRcaRows;
        }

        async function submitMonthlyReport(actionType) {
            const form = document.getElementById('monthlyReportForm');
            const actionInput = document.getElementById('monthlyFormAction');
            if (!form || !actionInput) return;

            if (actionType === 'submit') {
                const rows = Array.from(document.querySelectorAll('.monthly-item-row'));
                const missingActualRow = rows.find(r => recalculateMonthlyRow(r).missingActual);
                if (missingActualRow) {
                    const label = missingActualRow.dataset.indicatorLabel || 'an indicator';
                    missingActualRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (typeof window.appAlert === 'function') {
                        window.appAlert(`Please enter the monthly accomplishment for "${label}" before submitting.`, 'Accomplishment Required', 'rose');
                    }
                    return;
                }

                const missingRcaRow = rows.find(r => recalculateMonthlyRow(r).missingRca);
                if (missingRcaRow) {
                    const label = missingRcaRow.dataset.indicatorLabel || 'an indicator';
                    missingRcaRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (typeof window.appAlert === 'function') {
                        window.appAlert(
                            `Indicator "${label}" has less than 100% monthly accomplishment (and annual target is not yet met). Please fill all 3 Root Cause Analysis cells (Root Cause, Correction, and Corrective Action).`,
                            'Root Cause Analysis Required',
                            'rose'
                        );
                    }
                    return;
                }

                if (typeof window.appConfirm === 'function') {
                    const ok = await window.appConfirm({
                        title: 'Submit Monthly Report',
                        message: 'Submit this {{ $monthName }} {{ $year }} Monthly Accomplishment Report to the Division Chief for review?',
                        confirmLabel: 'Submit Report',
                        tone: 'emerald',
                    });
                    if (!ok) return;
                }
            }

            actionInput.value = actionType;
            form.submit();
        }

        function openMonthlyReturnModal() {
            const modal = document.getElementById('monthlyReturnModal');
            if (!modal) return;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeMonthlyReturnModal() {
            const modal = document.getElementById('monthlyReturnModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        async function uploadMovFile(input, bed2PlanId, year, month) {
            const file = input.files?.[0];
            if (!file) return;

            const cell = input.closest('[data-mov-cell]');
            const list = cell?.querySelector('[data-mov-list]');
            const formData = new FormData();
            formData.append('bed2_plan_id', String(bed2PlanId));
            formData.append('year', String(year));
            formData.append('month', String(month));
            formData.append('file', file);

            try {
                const res = await fetch(`{{ route('monthly-reports.mov.store') }}`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: formData,
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Upload failed.');
                }

                if (list && data.mov) {
                    const row = document.createElement('div');
                    row.className = 'flex items-center justify-between gap-1 px-2 py-1 rounded-lg bg-white border border-slate-200 text-[10.5px]';
                    row.dataset.movItem = data.mov.id;

                    const link = document.createElement('a');
                    link.href = data.mov.download_url;
                    link.className = 'truncate max-w-[120px] font-semibold text-emerald-700 hover:underline';
                    link.title = data.mov.file_name;
                    link.textContent = `📎 ${data.mov.file_name}`;

                    const delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'text-slate-400 hover:text-rose-600 font-bold leading-none shrink-0';
                    delBtn.title = 'Remove file';
                    delBtn.textContent = '×';
                    delBtn.onclick = () => deleteMovFile(data.mov.delete_url, delBtn);

                    row.appendChild(link);
                    row.appendChild(delBtn);
                    list.appendChild(row);
                }
            } catch (err) {
                if (typeof window.appAlert === 'function') {
                    window.appAlert(err.message || 'Could not upload MOV file.', 'Upload Error', 'rose');
                }
            } finally {
                input.value = '';
            }
        }

        async function deleteMovFile(deleteUrl, btn) {
            try {
                const res = await fetch(deleteUrl, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Could not delete MOV file.');
                }
                btn.closest('[data-mov-item]')?.remove();
            } catch (err) {
                if (typeof window.appAlert === 'function') {
                    window.appAlert(err.message || 'Could not remove MOV file.', 'Error', 'rose');
                }
            }
        }

        document.addEventListener('DOMContentLoaded', refreshAllMonthlyRows);
        document.addEventListener('input', function(e) {
            if (e.target.closest('.monthly-item-row')) {
                refreshAllMonthlyRows();
            }
        });
    </script>
@endsection
