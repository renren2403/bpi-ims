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
                    @if ($isAllOperatingUnits ?? false)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 uppercase tracking-wide border border-slate-200">
                            🌐 All Operating Units
                        </span>
                        @if ($isConsolidatedFundSources ?? false)
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-700 text-white uppercase tracking-wide border border-indigo-700">
                                BUREAU-WIDE CONSOLIDATED
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border uppercase tracking-wider {{ ($consolidatedScopeSummary['evaluated_pairs'] ?? 0) >= max(1, (int) ($consolidatedScopeSummary['total_pairs'] ?? 0)) ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                                {{ $consolidatedScopeSummary['evaluated_pairs'] ?? 0 }}/{{ $consolidatedScopeSummary['total_pairs'] ?? 0 }} Validated
                            </span>
                        @elseif ($selectedFundSource)
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-700 text-white uppercase tracking-wide border border-indigo-700">
                                [{{ $selectedFundSource->code }}] {{ $selectedFundSource->name }} (BANNER CONSOLIDATED)
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border uppercase tracking-wider {{ ($consolidatedScopeSummary['evaluated_pairs'] ?? 0) >= max(1, (int) ($consolidatedScopeSummary['total_pairs'] ?? 0)) ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                                {{ $consolidatedScopeSummary['evaluated_pairs'] ?? 0 }}/{{ $consolidatedScopeSummary['total_pairs'] ?? 0 }} OUs Validated
                            </span>
                        @endif
                    @else
                        @if ($selectedOu)
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 uppercase tracking-wide border border-slate-200">
                                🏛️ {{ $selectedOu->name }} ({{ $selectedOu->code }})
                            </span>
                        @endif
                        @if ($isConsolidatedFundSources ?? false)
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-700 text-white uppercase tracking-wide border border-indigo-700">
                                ALL FUNDING SOURCES (CONSOLIDATED)
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border uppercase tracking-wider {{ ($fundSourceStatusSummary['evaluated'] ?? 0) >= max(1, (int) ($fundSourceStatusSummary['total'] ?? 0)) ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                                {{ $fundSourceStatusSummary['evaluated'] ?? 0 }}/{{ $fundSourceStatusSummary['total'] ?? 0 }} Validated
                            </span>
                        @elseif ($selectedFundSource)
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-100 text-indigo-800 uppercase tracking-wide border border-indigo-200">
                                [{{ $selectedFundSource->code }}] {{ $selectedFundSource->name }}
                            </span>
                        @endif
                        @if ($approvedPlans->isNotEmpty() && ! ($isConsolidatedFundSources ?? false))
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border uppercase tracking-wider {{ $statusMeta[1] }}">
                                {{ $statusMeta[0] }}
                            </span>
                        @endif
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
                @if ($approvedPlans->isNotEmpty() && ($selectedOuId || ($isAllOperatingUnits ?? false)))
                    <div class="inline-flex rounded-xl shadow-2xs border border-slate-200 bg-white overflow-hidden text-xs">
                        <a href="{{ route('monthly-reports.export.print', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $ouQueryParam ?? $selectedOuId, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null])) }}"
                            target="_blank"
                            class="px-3 py-1.5 hover:bg-slate-50 text-slate-700 font-bold transition inline-flex items-center gap-1.5 border-r border-slate-200/80 whitespace-nowrap"
                            title="Print Official Monthly Accomplishment Report">
                            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span>Print</span>
                        </a>
                        <a href="{{ route('monthly-reports.export.csv', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $ouQueryParam ?? $selectedOuId, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null])) }}"
                            class="px-3 py-1.5 hover:bg-slate-50 text-emerald-700 font-bold transition inline-flex items-center gap-1.5 border-r border-slate-200/80 whitespace-nowrap"
                            title="Download CSV">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>CSV</span>
                        </a>
                        <a href="{{ route('monthly-reports.export.xlsx', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $ouQueryParam ?? $selectedOuId, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null])) }}"
                            class="px-3 py-1.5 hover:bg-emerald-50 text-emerald-800 font-extrabold transition inline-flex items-center gap-1 whitespace-nowrap border-r border-slate-200/80"
                            title="Download Formatted Excel (.xlsx)">
                            <span>Excel (.xlsx)</span>
                        </a>
                        <a id="btn-monthly-evidence-pack"
                            href="{{ route('monthly-reports.export.evidence-pack', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $ouQueryParam ?? $selectedOuId, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null])) }}"
                            class="px-3 py-1.5 hover:bg-amber-50 text-amber-800 font-extrabold transition inline-flex items-center gap-1.5 whitespace-nowrap"
                            title="Download all attached MOV files and COA manifest as a .zip archive">
                            <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                            </svg>
                            <span>Evidence Pack (.zip)</span>
                            <span id="monthly-evidence-pack-count" class="px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-black">({{ $evidenceMovCount ?? 0 }})</span>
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

                @if ($isAnyConsolidatedMode ?? false)
                    @php
                        $batchHeadCount = $isHead
                            ? ($consolidatedScopePairs ?? collect())->filter(fn (array $pair): bool => $pair['report']?->status === 'submitted')->count()
                            : 0;
                        $batchPmoCount = $isPmoReviewer
                            ? ($consolidatedScopePairs ?? collect())->filter(fn (array $pair): bool => in_array($pair['report']?->status, ['head_approved', 'submitted'], true))->count()
                            : 0;
                    @endphp
                    @if ($batchHeadCount > 0)
                        <form method="POST" action="{{ route('monthly-reports.batch-head-approve') }}" class="inline"
                            data-confirm="Endorse all {{ $batchHeadCount }} submitted monthly report(s) in this view to PMO?"
                            data-confirm-title="Batch Endorse Monthly Reports"
                            data-confirm-button="Endorse All ({{ $batchHeadCount }})"
                            data-confirm-tone="indigo">
                            @csrf
                            <input type="hidden" name="year" value="{{ $year }}">
                            <input type="hidden" name="month" value="{{ $month }}">
                            <input type="hidden" name="operating_unit_id" value="{{ $ouQueryParam ?? $selectedOuId }}">
                            <input type="hidden" name="fund_source_id" value="{{ $fundSourceQueryParam ?? $selectedFundSourceId }}">
                            <button type="submit"
                                class="px-4 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-xs shadow-xs transition whitespace-nowrap">
                                Batch Endorse All ({{ $batchHeadCount }})
                            </button>
                        </form>
                    @endif
                    @if ($batchPmoCount > 0)
                        <form method="POST" action="{{ route('monthly-reports.batch-evaluate') }}" class="inline"
                            data-confirm="Certify and lock all {{ $batchPmoCount }} pending {{ $monthName }} {{ $year }} monthly report(s) in this view?"
                            data-confirm-title="Batch Certify Monthly Reports"
                            data-confirm-button="Certify All ({{ $batchPmoCount }})"
                            data-confirm-tone="emerald">
                            @csrf
                            <input type="hidden" name="year" value="{{ $year }}">
                            <input type="hidden" name="month" value="{{ $month }}">
                            <input type="hidden" name="operating_unit_id" value="{{ $ouQueryParam ?? $selectedOuId }}">
                            <input type="hidden" name="fund_source_id" value="{{ $fundSourceQueryParam ?? $selectedFundSourceId }}">
                            <button type="submit"
                                class="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-xs transition whitespace-nowrap">
                                Batch Certify All ({{ $batchPmoCount }})
                            </button>
                        </form>
                    @endif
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
                            <a href="{{ route('monthly-reports.index', array_filter(['year' => $y, 'month' => $month, 'operating_unit_id' => $isPmoOrExec ? ($ouQueryParam ?? $selectedOuId) : null, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null])) }}"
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
                                <option value="all" {{ ($isAllOperatingUnits ?? false) ? 'selected' : '' }}>
                                    🌐 All Operating Units (Consolidated)
                                </option>
                                @foreach ($operatingUnits as $ou)
                                    <option value="{{ $ou->id }}" {{ (! ($isAllOperatingUnits ?? false) && (int) $selectedOuId === (int) $ou->id) ? 'selected' : '' }}>
                                        {{ $ou->name }} ({{ $ou->code }})
                                    </option>
                                @endforeach
                            </select>
                        @endif
                        <select name="fund_source_id" onchange="this.form.submit()"
                            class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50/60 text-xs font-bold text-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                            @if (($approvedFundSourceIds ?? collect())->count() > 1 || ($isConsolidatedFundSources ?? false))
                                <option value="all" {{ ($isConsolidatedFundSources ?? false) ? 'selected' : '' }}>
                                    {{ ($isAllOperatingUnits ?? false) ? 'All Funding Sources (Bureau-Wide Consolidated' : 'All Funding Sources (Consolidated' }} &mdash; {{ ($approvedFundSourceIds ?? collect())->count() }})
                                </option>
                            @endif
                            @forelse (($fundSourceStatusItems ?? collect()) as $fsStatus)
                                @php $fs = $fsStatus['fund_source']; @endphp
                                <option value="{{ $fs->id }}" {{ (! ($isConsolidatedFundSources ?? false) && (int) $selectedFundSourceId === (int) $fs->id) ? 'selected' : '' }}>
                                    [{{ $fs->code }}] {{ $fs->name }} &mdash; {{ $fsStatus['label'] }}
                                </option>
                            @empty
                                @foreach ($fundSources as $fs)
                                    <option value="{{ $fs->id }}" {{ (! ($isConsolidatedFundSources ?? false) && (int) $selectedFundSourceId === (int) $fs->id) ? 'selected' : '' }}>
                                        [{{ $fs->code }}] {{ $fs->name }}
                                    </option>
                                @endforeach
                            @endforelse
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

            @if (($selectedOu || ($isAllOperatingUnits ?? false)) && ($approvedFundSourceIds ?? collect())->isNotEmpty() && ($fundSourceStatusItems ?? collect())->isNotEmpty())
                <!-- Fund Source Status Pills -->
                <div id="monthly-fund-source-pills" class="pt-2 border-t border-slate-100 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[10.5px] font-black uppercase tracking-wider text-slate-500">
                            @if ($isAllOperatingUnits ?? false)
                                Banner / Funding Sources Across All OUs ({{ $monthName }} {{ $year }}):
                            @else
                                Fund Sources for {{ $selectedOu->code }} ({{ $monthName }} {{ $year }}):
                            @endif
                        </span>
                        <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-extrabold">
                            <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                {{ $fundSourceStatusSummary['evaluated'] ?? 0 }}/{{ $fundSourceStatusSummary['total'] ?? 0 }} Validated
                            </span>
                            @if (($fundSourceStatusSummary['pending_pmo'] ?? 0) > 0)
                                <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200">
                                    {{ $fundSourceStatusSummary['pending_pmo'] }} For PMO
                                </span>
                            @endif
                            @if (($fundSourceStatusSummary['pending_head'] ?? 0) > 0)
                                <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200">
                                    {{ $fundSourceStatusSummary['pending_head'] }} For Chief
                                </span>
                            @endif
                            @if (($fundSourceStatusSummary['returned'] ?? 0) > 0)
                                <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200">
                                    {{ $fundSourceStatusSummary['returned'] }} Returned
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        @if (($approvedFundSourceIds ?? collect())->count() > 1 || ($isConsolidatedFundSources ?? false))
                            <a href="{{ route('monthly-reports.index', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $isPmoOrExec ? ($ouQueryParam ?? $selectedOuId) : null, 'fund_source_id' => 'all'])) }}"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl border text-[11px] font-extrabold transition {{ ($isConsolidatedFundSources ?? false) ? 'bg-indigo-700 text-white border-indigo-700 shadow-xs' : 'bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border-indigo-200' }}"
                                title="View all approved Funding Sources consolidated into one read-only sheet">
                                <span>{{ ($isAllOperatingUnits ?? false) ? '📊 Bureau-Wide (All OUs & Funds)' : '📊 All Funds (Consolidated)' }}</span>
                                <span class="px-1.5 py-0.5 rounded-md text-[9.5px] font-black {{ ($isConsolidatedFundSources ?? false) ? 'bg-white/20 text-white' : 'bg-white text-indigo-700 border border-indigo-200' }}">
                                    {{ $fundSourceStatusSummary['total'] ?? 0 }}
                                </span>
                            </a>
                        @endif
                        @foreach ($fundSourceStatusItems as $fsItem)
                            @php
                                $fsObj = $fsItem['fund_source'];
                                $isActiveFs = ! ($isConsolidatedFundSources ?? false) && (int) $selectedFundSourceId === (int) $fsObj->id;
                            @endphp
                            <a href="{{ route('monthly-reports.index', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $isPmoOrExec ? ($ouQueryParam ?? $selectedOuId) : null, 'fund_source_id' => $fsObj->id])) }}"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl border text-[11px] font-extrabold transition {{ $isActiveFs ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-white hover:bg-slate-50 text-slate-800 border-slate-200' }}"
                                title="[{{ $fsObj->code }}] {{ $fsObj->name }} ({{ $fsItem['plan_count'] }} indicator(s))">
                                <span class="w-2 h-2 rounded-full shrink-0 {{ $fsItem['dot_class'] }}"></span>
                                <span>{{ $fsObj->code }}</span>
                                <span class="px-1.5 py-0.5 rounded-md text-[9.5px] font-extrabold {{ $isActiveFs ? 'bg-white/15 text-slate-100 border border-white/20' : $fsItem['badge_class'].' border' }}">
                                    {{ $fsItem['label'] }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if (! $isAnyConsolidatedMode && ($activeUnlock ?? null))
                <div id="active-unlock-banner"
                    class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200/80 text-emerald-950 text-xs flex flex-wrap items-center justify-between gap-2.5 shadow-2xs">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <span class="text-base shrink-0">🔓</span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-extrabold text-emerald-900">Active PMO Unlock Override</p>
                                @if ($activeUnlock->expires_at)
                                    <span id="activeUnlockCountdown"
                                        data-expires-at="{{ $activeUnlock->expires_at->toIso8601String() }}"
                                        class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10px] font-black">
                                        {{ $activeUnlock->expires_at->diffForHumans() }}
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-bold">
                                        No expiration set
                                    </span>
                                @endif
                            </div>
                            <p class="font-medium text-emerald-900/90 mt-0.5">
                                @if ($activeUnlock->expires_at)
                                    Expires <strong>{{ $activeUnlock->expires_at->format('M d, Y g:i A') }}</strong> &bull;
                                @endif
                                Approved by <strong>{{ $activeUnlock->reviewedBy?->name ?? 'PMO Reviewer' }}</strong>
                                @if ($activeUnlock->review_remarks)
                                    &mdash; <span class="italic">{{ $activeUnlock->review_remarks }}</span>
                                @endif
                            </p>
                        </div>
                    </div>
                    @if ($isPmoReviewer)
                        <form method="POST" action="{{ route('unlock-requests.revoke', $activeUnlock) }}" class="shrink-0"
                            data-confirm="Revoke this active unlock override early? Editing on this closed monthly sheet will immediately lock."
                            data-confirm-title="Revoke Unlock Override"
                            data-confirm-button="Revoke Early"
                            data-confirm-tone="rose">
                            @csrf
                            <button type="submit"
                                class="px-3 py-1 rounded-lg bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 font-bold text-[11px] whitespace-nowrap transition">
                                Revoke Early
                            </button>
                        </form>
                    @endif
                </div>
            @endif

            <!-- 12-Month Tabs -->
            <div class="grid grid-cols-6 sm:grid-cols-12 gap-1.5">
                @foreach ($months as $mNum => $mLabel)
                    @php
                        $periodForMonth = $reportingPeriodsByMonth->get($mNum);
                        $mOpen = $periodForMonth && $periodForMonth->isCurrentlyOpen();
                        $mSelected = $month === $mNum;
                        $monthStatus = $monthTabStatusByMonth[$mNum] ?? (($yearReportsByMonth ?? collect())->get($mNum)?->status);
                        $monthReportDot = match ($monthStatus) {
                            'evaluated' => ['bg-emerald-500', 'Validated & Locked'],
                            'head_approved' => ['bg-indigo-500', 'Endorsed to PMO'],
                            'submitted' => ['bg-amber-500', 'Submitted to Chief'],
                            'returned' => ['bg-rose-500', 'Returned for Revision'],
                            'draft' => ['bg-sky-500', 'Draft'],
                            default => null,
                        };
                    @endphp
                    <a href="{{ route('monthly-reports.index', array_filter(['year' => $year, 'month' => $mNum, 'operating_unit_id' => $isPmoOrExec ? ($ouQueryParam ?? $selectedOuId) : null, 'fund_source_id' => $fundSourceQueryParam ?? $selectedFundSourceId ?? null])) }}"
                        class="px-2 py-1.5 rounded-xl border text-center transition flex flex-col items-center justify-center gap-0.5 {{ $mSelected ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : ($mOpen ? 'bg-emerald-50/70 text-emerald-900 border-emerald-300 hover:bg-emerald-100/70' : 'bg-slate-50 text-slate-600 border-slate-200/80 hover:bg-slate-100') }}">
                        <span class="inline-flex items-center gap-1 text-[11px] font-extrabold">
                            <span>{{ substr($mLabel, 0, 3) }}</span>
                            @if ($monthReportDot)
                                <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $monthReportDot[0] }}" title="{{ $monthReportDot[1] }}"></span>
                            @endif
                        </span>
                        <span class="text-[9px] font-bold uppercase tracking-wider {{ $mSelected ? ($mOpen ? 'text-emerald-300' : 'text-slate-300') : ($mOpen ? 'text-emerald-700' : 'text-slate-400') }}">
                            {{ $mOpen ? '● Open' : ($periodForMonth ? ucfirst($periodForMonth->status) : 'Closed') }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>

        @if ($isPmoReviewer && (($pmoPendingQueue ?? collect())->isNotEmpty() || ($otherMonthPendingPmoCounts ?? collect())->isNotEmpty()))
            @php
                $readyForPmoCount = $pmoPendingQueue->where('status', 'head_approved')->count();
                $awaitingChiefCount = $pmoPendingQueue->where('status', 'submitted')->count();
            @endphp
            <!-- PMO Validation Queue -->
            <div id="pmo-validation-queue" class="bg-white p-3.5 rounded-xl border border-indigo-200/80 shadow-2xs space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-xs font-black text-slate-900 uppercase tracking-wider">
                            PMO Validation Queue &mdash; {{ $monthName }} {{ $year }}
                        </h3>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            {{ $readyForPmoCount }} Ready for PMO
                        </span>
                        @if ($awaitingChiefCount > 0)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-800 border border-amber-200">
                                {{ $awaitingChiefCount }} Awaiting Chief
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-[11px]">
                        @if ($otherMonthPendingPmoCounts->isNotEmpty())
                            <div class="inline-flex flex-wrap items-center gap-1.5">
                                <span class="text-[10.5px] font-bold text-slate-500">Other months ready:</span>
                                @foreach ($otherMonthPendingPmoCounts as $otherM => $otherCount)
                                    @php $otherMonthShort = substr($months[$otherM] ?? "M{$otherM}", 0, 3); @endphp
                                    <a href="{{ route('monthly-reports.index', ['year' => $year, 'month' => $otherM]) }}"
                                        class="px-2 py-0.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 font-extrabold transition">
                                        {{ $otherMonthShort }} ({{ $otherCount }})
                                    </a>
                                @endforeach
                            </div>
                        @endif

                        @if ($nextPendingPmoReport ?? null)
                            <a href="{{ route('monthly-reports.index', ['year' => $year, 'month' => $month, 'operating_unit_id' => $nextPendingPmoReport->operating_unit_id, 'fund_source_id' => $nextPendingPmoReport->fund_source_id]) }}"
                                class="inline-flex items-center gap-1 px-3 py-1 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-[11px] shadow-xs transition whitespace-nowrap">
                                <span>Next Ready to Validate</span>
                                <span>&rarr;</span>
                            </a>
                        @endif
                    </div>
                </div>

                @if ($pmoPendingQueue->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($pmoPendingQueue as $qReport)
                            @php
                                $qOuCode = $qReport->operatingUnit?->code ?? 'OU';
                                $qFsCode = $qReport->fundSource?->code ?? 'GAA';
                                $isViewing = (int) $qReport->operating_unit_id === (int) $selectedOuId
                                    && (int) $qReport->fund_source_id === (int) $selectedFundSourceId;
                                $isReady = $qReport->status === 'head_approved';
                            @endphp
                            <a href="{{ route('monthly-reports.index', ['year' => $year, 'month' => $month, 'operating_unit_id' => $qReport->operating_unit_id, 'fund_source_id' => $qReport->fund_source_id]) }}"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl border text-[11px] font-bold transition {{ $isViewing ? 'bg-indigo-50 border-indigo-500 ring-2 ring-indigo-500/20 text-indigo-950 shadow-2xs' : 'bg-slate-50/70 hover:bg-slate-100 border-slate-200 text-slate-800' }}">
                                <span class="font-black">{{ $qOuCode }}</span>
                                <span class="px-1.5 py-0.5 rounded-md text-[9.5px] font-black bg-white border border-slate-200 text-slate-700">
                                    [{{ $qFsCode }}]
                                </span>
                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-extrabold border {{ $isReady ? 'bg-indigo-100 text-indigo-800 border-indigo-200' : 'bg-amber-50 text-amber-800 border-amber-200' }}">
                                    {{ $isReady ? 'Ready for PMO' : 'With Chief' }}
                                </span>
                                @if ($isViewing)
                                    <span class="px-1.5 py-0.5 rounded-md text-[9.5px] font-black bg-indigo-600 text-white">
                                        Viewing
                                    </span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <!-- Status & Lock Banners -->
        @if ($approvedPlans->isEmpty())
            <div class="p-6 rounded-2xl bg-white border border-slate-200 text-center space-y-2 shadow-2xs">
                <div class="text-2xl">📋</div>
                <h3 class="text-sm font-extrabold text-slate-900">No Approved FY {{ $year }} BED-2 Baseline Found</h3>
                <p class="text-xs text-slate-500 max-w-lg mx-auto">
                    Monthly accomplishments can only be encoded once {{ ($isAllOperatingUnits ?? false) ? 'covered operating units have' : (($selectedOu?->name ?? 'this operating unit').' has') }} a PMO-approved BED-2 target baseline for FY {{ $year }}.
                </p>
                <div class="pt-1">
                    <a href="{{ route('bed2-plans.index', array_filter(['year' => $year, 'operating_unit_id' => $isPmoOrExec && ! ($isAllOperatingUnits ?? false) ? $selectedOuId : null, 'fund_source_id' => ! ($isConsolidatedFundSources ?? false) ? ($selectedFundSourceId ?? null) : null])) }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                        Go to BED-2 Target Plans &rarr;
                    </a>
                </div>
            </div>
        @else
            @if ($isAllOperatingUnits ?? false)
                <div id="consolidated-bureau-banner"
                    class="p-3.5 rounded-xl bg-indigo-50/90 border border-indigo-200 text-indigo-950 text-xs flex flex-wrap items-center justify-between gap-2 shadow-2xs">
                    <div class="flex items-start gap-2.5">
                        <span class="text-base shrink-0">🌐</span>
                        <div>
                            <p class="font-extrabold">
                                @if ($isConsolidatedFundSources ?? false)
                                    Bureau-Wide Consolidated View &mdash; All Operating Units &amp; All Funding Sources ({{ $monthName }} {{ $year }})
                                @else
                                    Banner Consolidated View &mdash; [{{ $selectedFundSource?->code ?? 'GAA' }}] {{ $selectedFundSource?->name ?? 'Regular / GAA' }} Across All Operating Units ({{ $monthName }} {{ $year }})
                                @endif
                            </p>
                            <p class="font-medium text-indigo-800 mt-0.5">
                                Showing {{ $approvedPlans->count() }} approved indicator(s) across {{ $consolidatedScopeSummary['operating_unit_count'] ?? 0 }} Operating Unit(s) and {{ $consolidatedScopeSummary['fund_source_count'] ?? 0 }} Funding Source(s) ({{ $consolidatedScopeSummary['evaluated_pairs'] ?? 0 }}/{{ $consolidatedScopeSummary['total_pairs'] ?? 0 }} Validated). This cross-unit consolidated IMS view is read-only &mdash; select an Operating Unit sheet below to encode, endorse, or validate.
                            </p>
                        </div>
                    </div>
                </div>
            @elseif ($isConsolidatedFundSources ?? false)
                <div id="consolidated-ou-banner"
                    class="p-3.5 rounded-xl bg-indigo-50/90 border border-indigo-200 text-indigo-950 text-xs flex flex-wrap items-center justify-between gap-2 shadow-2xs">
                    <div class="flex items-start gap-2.5">
                        <span class="text-base shrink-0">📊</span>
                        <div>
                            <p class="font-extrabold">
                                Consolidated View &mdash; All Funding Sources for {{ $selectedOu?->name ?? 'Operating Unit' }} ({{ $monthName }} {{ $year }})
                            </p>
                            <p class="font-medium text-indigo-800 mt-0.5">
                                Showing {{ $approvedPlans->count() }} approved indicator(s) across {{ $fundSourceStatusSummary['total'] ?? 0 }} Funding Source(s) ({{ $fundSourceStatusSummary['evaluated'] ?? 0 }}/{{ $fundSourceStatusSummary['total'] ?? 0 }} Validated). This consolidated sheet is read-only &mdash; select an individual Funding Source pill above to encode, endorse, or validate.
                            </p>
                        </div>
                    </div>
                </div>
            @endif

            @if (! $isAnyConsolidatedMode && ($activeUnlock ?? null))
                <div id="active-unlock-banner"
                    class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200/80 text-emerald-950 text-xs flex flex-wrap items-center justify-between gap-2.5 shadow-2xs">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <span class="text-base shrink-0">🔓</span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-extrabold text-emerald-900">Active PMO Unlock Override</p>
                                @if ($activeUnlock->expires_at)
                                    <span id="activeUnlockCountdown"
                                        data-expires-at="{{ $activeUnlock->expires_at->toIso8601String() }}"
                                        class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10px] font-black">
                                        {{ $activeUnlock->expires_at->diffForHumans() }}
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-bold">
                                        No expiration set
                                    </span>
                                @endif
                            </div>
                            <p class="font-medium text-emerald-900/90 mt-0.5">
                                @if ($activeUnlock->expires_at)
                                    Expires <strong>{{ $activeUnlock->expires_at->format('M d, Y g:i A') }}</strong> &bull;
                                @endif
                                Approved by <strong>{{ $activeUnlock->reviewedBy?->name ?? 'PMO Reviewer' }}</strong>
                                @if ($activeUnlock->review_remarks)
                                    &mdash; <span class="italic">{{ $activeUnlock->review_remarks }}</span>
                                @endif
                            </p>
                        </div>
                    </div>
                    @if ($isPmoReviewer)
                        <form method="POST" action="{{ route('unlock-requests.revoke', $activeUnlock) }}" class="shrink-0"
                            data-confirm="Revoke this active unlock override early? Editing on this closed monthly sheet will immediately lock."
                            data-confirm-title="Revoke Unlock Override"
                            data-confirm-button="Revoke Early"
                            data-confirm-tone="rose">
                            @csrf
                            <button type="submit"
                                class="px-3 py-1 rounded-lg bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 font-bold text-[11px] whitespace-nowrap transition">
                                Revoke Early
                            </button>
                        </form>
                    @endif
                </div>
            @endif

            @if (! $isPeriodOpen && ! $hasActiveUnlock && ! ($isAnyConsolidatedMode ?? false))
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

            @if (! $isAnyConsolidatedMode && ($activeUnlock ?? null))
                <div id="active-unlock-banner"
                    class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200/80 text-emerald-950 text-xs flex flex-wrap items-center justify-between gap-2.5 shadow-2xs">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <span class="text-base shrink-0">🔓</span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-extrabold text-emerald-900">Active PMO Unlock Override</p>
                                @if ($activeUnlock->expires_at)
                                    <span id="activeUnlockCountdown"
                                        data-expires-at="{{ $activeUnlock->expires_at->toIso8601String() }}"
                                        class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10px] font-black">
                                        {{ $activeUnlock->expires_at->diffForHumans() }}
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-bold">
                                        No expiration set
                                    </span>
                                @endif
                            </div>
                            <p class="font-medium text-emerald-900/90 mt-0.5">
                                @if ($activeUnlock->expires_at)
                                    Expires <strong>{{ $activeUnlock->expires_at->format('M d, Y g:i A') }}</strong> &bull;
                                @endif
                                Approved by <strong>{{ $activeUnlock->reviewedBy?->name ?? 'PMO Reviewer' }}</strong>
                                @if ($activeUnlock->review_remarks)
                                    &mdash; <span class="italic">{{ $activeUnlock->review_remarks }}</span>
                                @endif
                            </p>
                        </div>
                    </div>
                    @if ($isPmoReviewer)
                        <form method="POST" action="{{ route('unlock-requests.revoke', $activeUnlock) }}" class="shrink-0"
                            data-confirm="Revoke this active unlock override early? Editing on this closed monthly sheet will immediately lock."
                            data-confirm-title="Revoke Unlock Override"
                            data-confirm-button="Revoke Early"
                            data-confirm-tone="rose">
                            @csrf
                            <button type="submit"
                                class="px-3 py-1 rounded-lg bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 font-bold text-[11px] whitespace-nowrap transition">
                                Revoke Early
                            </button>
                        </form>
                    @endif
                </div>
            @endif

            @if ($monthlyReport && $monthlyReport->status === 'returned' && ($latestReturnEntry || $monthlyReport->remarks))
                <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200/80 text-rose-900 text-xs flex items-start gap-2.5 shadow-2xs">
                    <span class="text-base shrink-0">📝</span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-extrabold">Returned for Revision</p>
                            @if ($latestReturnEntry)
                                <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-200 text-[10px] font-bold">
                                    {{ $latestReturnEntry['stage'] }} &bull; {{ $latestReturnEntry['actor'] }}@if (! empty($latestReturnEntry['timestamp_formatted'])) &bull; {{ $latestReturnEntry['timestamp_formatted'] }}@endif
                                </span>
                            @endif
                        </div>
                        <p class="font-medium mt-1 whitespace-pre-line">{{ $latestReturnEntry['remarks'] ?? $monthlyReport->remarks }}</p>
                    </div>
                </div>
            @endif

            @if (! $isAnyConsolidatedMode && ($activeUnlock ?? null))
                <div id="active-unlock-banner"
                    class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200/80 text-emerald-950 text-xs flex flex-wrap items-center justify-between gap-2.5 shadow-2xs">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <span class="text-base shrink-0">🔓</span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-extrabold text-emerald-900">Active PMO Unlock Override</p>
                                @if ($activeUnlock->expires_at)
                                    <span id="activeUnlockCountdown"
                                        data-expires-at="{{ $activeUnlock->expires_at->toIso8601String() }}"
                                        class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10px] font-black">
                                        {{ $activeUnlock->expires_at->diffForHumans() }}
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-bold">
                                        No expiration set
                                    </span>
                                @endif
                            </div>
                            <p class="font-medium text-emerald-900/90 mt-0.5">
                                @if ($activeUnlock->expires_at)
                                    Expires <strong>{{ $activeUnlock->expires_at->format('M d, Y g:i A') }}</strong> &bull;
                                @endif
                                Approved by <strong>{{ $activeUnlock->reviewedBy?->name ?? 'PMO Reviewer' }}</strong>
                                @if ($activeUnlock->review_remarks)
                                    &mdash; <span class="italic">{{ $activeUnlock->review_remarks }}</span>
                                @endif
                            </p>
                        </div>
                    </div>
                    @if ($isPmoReviewer)
                        <form method="POST" action="{{ route('unlock-requests.revoke', $activeUnlock) }}" class="shrink-0"
                            data-confirm="Revoke this active unlock override early? Editing on this closed monthly sheet will immediately lock."
                            data-confirm-title="Revoke Unlock Override"
                            data-confirm-button="Revoke Early"
                            data-confirm-tone="rose">
                            @csrf
                            <button type="submit"
                                class="px-3 py-1 rounded-lg bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 font-bold text-[11px] whitespace-nowrap transition">
                                Revoke Early
                            </button>
                        </form>
                    @endif
                </div>
            @endif

            @if (! $isAnyConsolidatedMode && $monthlyReport && $reportTimeline->isNotEmpty())
                @php
                    $latestTimelineEvent = $reportTimeline->first();
                @endphp
                <details id="monthly-report-timeline"
                    @if ($monthlyReport->status === 'returned' || $latestReturnEntry !== null) open @endif
                    class="group bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden">
                    <summary class="px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 cursor-pointer select-none hover:bg-slate-50/70 transition text-xs list-none">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-slate-400 transition-transform group-open:rotate-90 text-[10px]">&#9654;</span>
                            <span class="font-extrabold text-slate-800">Submission &amp; Return Timeline</span>
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-bold">
                                {{ $reportTimeline->count() }} {{ \Illuminate\Support\Str::plural('event', $reportTimeline->count()) }}
                            </span>
                            @if ($latestReturnEntry && $monthlyReport->status !== 'returned')
                                <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold">
                                    Returned Previously
                                </span>
                            @endif
                        </div>
                        <div class="flex items-center gap-2 text-[11px] text-slate-500">
                            <span class="font-semibold text-slate-700">{{ $latestTimelineEvent['label'] }}</span>
                            @if (! empty($latestTimelineEvent['timestamp_formatted']))
                                <span>&bull; {{ $latestTimelineEvent['timestamp_formatted'] }}</span>
                            @endif
                        </div>
                    </summary>
                    <div class="px-4 pb-3.5 pt-2.5 border-t border-slate-100 space-y-2.5 bg-slate-50/40">
                        @foreach ($reportTimeline as $entry)
                            @php
                                $toneStyles = match ($entry['tone'] ?? 'slate') {
                                    'rose' => ['dot' => 'bg-rose-500 ring-rose-100', 'badge' => 'bg-rose-50 text-rose-800 border-rose-200'],
                                    'emerald' => ['dot' => 'bg-emerald-500 ring-emerald-100', 'badge' => 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                                    'indigo' => ['dot' => 'bg-indigo-500 ring-indigo-100', 'badge' => 'bg-indigo-50 text-indigo-800 border-indigo-200'],
                                    'amber' => ['dot' => 'bg-amber-500 ring-amber-100', 'badge' => 'bg-amber-50 text-amber-800 border-amber-200'],
                                    default => ['dot' => 'bg-slate-400 ring-slate-100', 'badge' => 'bg-slate-100 text-slate-700 border-slate-200'],
                                };
                            @endphp
                            <div class="relative pl-5 pb-2 last:pb-0 border-l-2 border-slate-200 ml-1.5">
                                <span class="absolute -left-[6px] top-1 w-2.5 h-2.5 rounded-full ring-4 {{ $toneStyles['dot'] }}"></span>
                                <div class="flex flex-wrap items-center justify-between gap-1.5 text-[11px]">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-md border text-[10px] font-extrabold {{ $toneStyles['badge'] }}">
                                            {{ $entry['label'] }}
                                        </span>
                                        <span class="font-semibold text-slate-700">by {{ $entry['actor'] }}</span>
                                    </div>
                                    <span class="text-[10.5px] text-slate-500">
                                        {{ $entry['timestamp_formatted'] }}@if (! empty($entry['timestamp_human'])) ({{ $entry['timestamp_human'] }})@endif
                                    </span>
                                </div>
                                @if (! empty($entry['remarks']))
                                    <div class="mt-1.5 p-2.5 rounded-lg bg-rose-50/90 border border-rose-200/80 text-[11px] text-rose-900 whitespace-pre-line">
                                        <span class="font-bold">Return Remarks:</span> {{ $entry['remarks'] }}
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif

            @if (session('mov_warning'))
                <div id="monthly-mov-flash-warning"
                    class="p-3.5 rounded-xl bg-amber-50 border border-amber-300/80 text-amber-950 text-xs flex items-center gap-2.5 shadow-2xs">
                    <span class="text-sm shrink-0">📎</span>
                    <p class="font-semibold">{{ session('mov_warning') }}</p>
                </div>
            @endif

            <!-- Missing RCA Summary Alert Banner -->
            <div id="monthly-rca-warning-banner"
                class="hidden p-3.5 rounded-xl bg-rose-50 border border-rose-200/80 text-rose-900 text-xs flex items-center gap-2.5 shadow-2xs">
                <span class="text-sm shrink-0">⚠️</span>
                <p id="monthly-rca-warning-text" class="font-semibold"></p>
            </div>

            <!-- COA Missing-MOV Governance Banner -->
            @php
                $hasMissingMovOnLoad = ($movGateMode ?? 'warn') !== 'off' && (($missingMovSummary['count'] ?? 0) > 0);
            @endphp
            <div id="monthly-mov-warning-banner"
                class="{{ $hasMissingMovOnLoad ? '' : 'hidden ' }}p-3.5 rounded-xl {{ ($movGateMode ?? 'warn') === 'strict' ? 'bg-rose-50 border-rose-200/80 text-rose-900' : 'bg-amber-50 border-amber-200/80 text-amber-900' }} border text-xs flex items-center gap-2.5 shadow-2xs">
                <span class="text-sm shrink-0">📎</span>
                <p id="monthly-mov-warning-text" class="font-semibold">
                    @if ($hasMissingMovOnLoad)
                        @if (($movGateMode ?? 'warn') === 'strict')
                            <strong>COA Evidence Required (Strict Mode):</strong> {{ $missingMovSummary['count'] }} indicator row(s) reported accomplishments &gt; 0 with no attached MOV file. Attach at least 1 MOV per row before submitting.
                        @else
                            <strong>COA Evidence Notice:</strong> {{ $missingMovSummary['count'] }} indicator row(s) reported accomplishments &gt; 0 without an attached MOV file. Attach supporting proofs (PDF, image, document) to maintain COA audit readiness.
                        @endif
                    @endif
                </p>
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
                                    $currentFundSourceId = null;
                                    $currentOuId = null;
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

                                    {{-- Funding Source Header (Consolidated Mode) --}}
                                    @if (($isConsolidatedFundSources ?? false) && $currentFundSourceId !== $plan->fund_source_id)
                                        @php
                                            $currentFundSourceId = $plan->fund_source_id;
                                            $currentOuId = null;
                                            $currentCategory = null;
                                            $currentActivity = null;
                                            $currentSubProgram = null;
                                            $currentSubGroup = null;
                                            $sectionFs = $plan->fundSource;
                                            $sectionReport = ($consolidatedReportsByFundSource ?? collect())->get($plan->fund_source_id);
                                            [$fsBadgeLabel, $fsBadgeClasses] = match ($sectionReport?->status) {
                                                'evaluated' => ['Validated', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                                                'head_approved' => ['For PMO', 'bg-indigo-50 text-indigo-700 border-indigo-200'],
                                                'submitted' => ['For Chief', 'bg-amber-50 text-amber-800 border-amber-200'],
                                                'returned' => ['Returned', 'bg-rose-50 text-rose-700 border-rose-200'],
                                                'draft' => ['Draft', 'bg-sky-50 text-sky-700 border-sky-200'],
                                                default => ['Not Started', 'bg-slate-100 text-slate-600 border-slate-200'],
                                            };
                                        @endphp
                                        <tr class="bg-indigo-50 border-t-2 border-b border-indigo-200 select-none">
                                            <td colspan="14" class="py-2 px-3 border-l-4 border-l-indigo-700">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <div class="flex items-center gap-2">
                                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-black bg-indigo-700 text-white uppercase tracking-wider">
                                                            [{{ $sectionFs?->code ?? 'GAA' }}]
                                                        </span>
                                                        <span class="font-black text-indigo-950 text-xs">
                                                            {{ $sectionFs?->name ?? 'Regular / GAA' }}
                                                        </span>
                                                        @if (! ($isAllOperatingUnits ?? false))
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ $fsBadgeClasses }}">
                                                                {{ $fsBadgeLabel }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                    @if ($isAllOperatingUnits ?? false)
                                                        <a href="{{ route('monthly-reports.index', ['year' => $year, 'month' => $month, 'operating_unit_id' => 'all', 'fund_source_id' => $plan->fund_source_id]) }}"
                                                            class="text-[11px] font-extrabold text-indigo-700 hover:text-indigo-900 hover:underline whitespace-nowrap">
                                                            Banner View &rarr;
                                                        </a>
                                                    @else
                                                        <a href="{{ route('monthly-reports.index', array_filter(['year' => $year, 'month' => $month, 'operating_unit_id' => $isPmoOrExec ? $selectedOuId : null, 'fund_source_id' => $plan->fund_source_id])) }}"
                                                            class="text-[11px] font-extrabold text-indigo-700 hover:text-indigo-900 hover:underline whitespace-nowrap">
                                                            Open Sheet &rarr;
                                                        </a>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endif

                                    {{-- Operating Unit Header (All-OU Consolidated Mode) --}}
                                    @if (($isAllOperatingUnits ?? false) && $currentOuId !== $plan->operating_unit_id)
                                        @php
                                            $currentOuId = $plan->operating_unit_id;
                                            $currentCategory = null;
                                            $currentActivity = null;
                                            $currentSubProgram = null;
                                            $currentSubGroup = null;
                                            $sectionOu = $plan->operatingUnit;
                                            $ouSectionReport = ($consolidatedReportsByKey ?? collect())->get("{$plan->operating_unit_id}:{$plan->fund_source_id}");
                                            [$ouBadgeLabel, $ouBadgeClasses] = match ($ouSectionReport?->status) {
                                                'evaluated' => ['Validated', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                                                'head_approved' => ['For PMO', 'bg-indigo-50 text-indigo-700 border-indigo-200'],
                                                'submitted' => ['For Chief', 'bg-amber-50 text-amber-800 border-amber-200'],
                                                'returned' => ['Returned', 'bg-rose-50 text-rose-700 border-rose-200'],
                                                'draft' => ['Draft', 'bg-sky-50 text-sky-700 border-sky-200'],
                                                default => ['Not Started', 'bg-slate-100 text-slate-600 border-slate-200'],
                                            };
                                        @endphp
                                        <tr class="bg-emerald-50 border-t-2 border-b border-emerald-200 select-none">
                                            <td colspan="14" class="py-1.5 px-3 border-l-4 border-l-emerald-700">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <div class="flex items-center gap-2">
                                                        <span class="font-black text-emerald-950 text-xs">
                                                            🏛️ {{ $sectionOu?->name ?? 'Operating Unit' }} ({{ $sectionOu?->code ?? 'OU' }})
                                                        </span>
                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ $ouBadgeClasses }}">
                                                            {{ $ouBadgeLabel }}
                                                        </span>
                                                    </div>
                                                    <a href="{{ route('monthly-reports.index', ['year' => $year, 'month' => $month, 'operating_unit_id' => $plan->operating_unit_id, 'fund_source_id' => $plan->fund_source_id]) }}"
                                                        class="text-[11px] font-extrabold text-emerald-800 hover:text-emerald-950 hover:underline whitespace-nowrap">
                                                        Open OU Sheet &rarr;
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    @endif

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
                                        @php
                                            $rowMovCount = (int) ($savedItem?->meansOfVerification?->count() ?? 0);
                                            $rowMissingMov = ($movGateMode ?? 'warn') !== 'off' && $savedItem !== null && (float) $savedItem->actual > 0.0 && $rowMovCount === 0;
                                        @endphp
                                        <td class="py-1.5 px-2 align-middle bg-slate-50/40" data-mov-cell="{{ $plan->id }}">
                                            <div data-missing-mov-badge
                                                class="{{ $rowMissingMov ? '' : 'hidden ' }}mb-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100 text-amber-900 border border-amber-300/80 text-[10px] font-extrabold">
                                                <span>⚠</span>
                                                <span>Missing MOV</span>
                                            </div>
                                            <div class="space-y-1" data-mov-list>
                                                @foreach (($savedItem?->meansOfVerification ?? collect()) as $mov)
                                                    @php
                                                        $movPreviewKind = $mov->previewKind();
                                                    @endphp
                                                    <div class="flex items-center justify-between gap-1 px-2 py-1 rounded-lg bg-white border border-slate-200 text-[10.5px]" data-mov-item="{{ $mov->id }}">
                                                        @if ($movPreviewKind !== null)
                                                            <button type="button"
                                                                onclick="openMovPreviewFromEl(this)"
                                                                data-preview-url="{{ route('monthly-reports.mov.preview', $mov) }}"
                                                                data-download-url="{{ route('monthly-reports.mov.download', $mov) }}"
                                                                data-file-name="{{ $mov->file_name }}"
                                                                data-preview-kind="{{ $movPreviewKind }}"
                                                                class="truncate max-w-[115px] text-left font-semibold text-emerald-700 hover:text-emerald-900 hover:underline cursor-pointer"
                                                                title="Preview {{ $mov->file_name }}">
                                                                {{ $movPreviewKind === 'pdf' ? '📄' : '🖼️' }} {{ $mov->file_name }}
                                                            </button>
                                                            <div class="flex items-center gap-1 shrink-0">
                                                                <a href="{{ route('monthly-reports.mov.download', $mov) }}"
                                                                    class="text-slate-400 hover:text-emerald-700 font-bold leading-none"
                                                                    title="Download {{ $mov->file_name }}">&#8681;</a>
                                                                @if ($allowDeleteMovBtn)
                                                                    <button type="button"
                                                                        onclick="deleteMovFile('{{ route('monthly-reports.mov.destroy', $mov) }}', this)"
                                                                        class="text-slate-400 hover:text-rose-600 font-bold leading-none shrink-0"
                                                                        title="Remove file">&times;</button>
                                                                @endif
                                                            </div>
                                                        @else
                                                            <a href="{{ route('monthly-reports.mov.download', $mov) }}"
                                                                class="truncate max-w-[120px] font-semibold text-emerald-700 hover:underline"
                                                                title="Download {{ $mov->file_name }}">
                                                                📎 {{ $mov->file_name }}
                                                            </a>
                                                            @if ($allowDeleteMovBtn)
                                                                <button type="button"
                                                                    onclick="deleteMovFile('{{ route('monthly-reports.mov.destroy', $mov) }}', this)"
                                                                    class="text-slate-400 hover:text-rose-600 font-bold leading-none shrink-0"
                                                                    title="Remove file">&times;</button>
                                                            @endif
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

    <!-- Inline MOV Preview Modal -->
    <div id="movPreviewModal"
        onclick="if (event.target === this) closeMovPreviewModal()"
        class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-5xl w-full h-[85vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between gap-3 bg-white shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <span id="movPreviewKindBadge"
                        class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-extrabold uppercase shrink-0">
                        FILE
                    </span>
                    <h3 id="movPreviewTitle" class="text-xs sm:text-sm font-extrabold text-slate-900 truncate">MOV Preview</h3>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a id="movPreviewNewTabLink" href="#" target="_blank" rel="noopener noreferrer"
                        class="px-2.5 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-[11px] transition">
                        Open in New Tab
                    </a>
                    <a id="movPreviewDownloadLink" href="#"
                        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] transition">
                        Download
                    </a>
                    <button type="button" onclick="closeMovPreviewModal()"
                        class="ml-1 text-slate-400 hover:text-slate-700 text-xl font-bold leading-none px-1"
                        title="Close preview">&times;</button>
                </div>
            </div>
            <div class="flex-1 bg-slate-100 overflow-auto flex items-center justify-center relative">
                <div id="movPreviewLoading" class="text-xs font-semibold text-slate-500">Loading preview&hellip;</div>
                <iframe id="movPreviewPdfFrame" class="hidden w-full h-full border-0 bg-white" title="MOV PDF Preview"></iframe>
                <img id="movPreviewImage" class="hidden max-w-full max-h-full object-contain p-3" alt="MOV Image Preview">
            </div>
        </div>
    </div>

    <script>
        const movGateMode = @json($movGateMode ?? 'warn');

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
            if (!row) return { needsRca: false, missingRca: false, missingActual: false, missingMov: false };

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

            const movCell = row.querySelector('[data-mov-cell]');
            const movCount = movCell ? movCell.querySelectorAll('[data-mov-item]').length : 0;
            const missingMov = movGateMode !== 'off' && hasEnteredActual && monthlyActual > 0 && movCount === 0;
            const missingMovBadge = movCell?.querySelector('[data-missing-mov-badge]');
            if (missingMovBadge) {
                missingMovBadge.classList.toggle('hidden', !missingMov);
            }

            return {
                needsRca,
                missingRca,
                missingActual: actualInput ? !hasEnteredActual : false,
                missingMov,
            };
        }

        function refreshAllMonthlyRows() {
            const rows = document.querySelectorAll('.monthly-item-row');
            let missingRcaRows = 0;
            let missingMovRows = 0;

            rows.forEach(row => {
                const state = recalculateMonthlyRow(row);
                if (state.missingRca) missingRcaRows++;
                if (state.missingMov) missingMovRows++;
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

            const movBanner = document.getElementById('monthly-mov-warning-banner');
            const movBannerText = document.getElementById('monthly-mov-warning-text');
            if (movBanner && movBannerText) {
                if (movGateMode !== 'off' && missingMovRows > 0) {
                    if (movGateMode === 'strict') {
                        movBannerText.innerHTML = `<strong>COA Evidence Required (Strict Mode):</strong> ${missingMovRows} indicator row(s) reported accomplishments &gt; 0 with no attached MOV file. Attach at least 1 MOV per row before submitting.`;
                    } else {
                        movBannerText.innerHTML = `<strong>COA Evidence Notice:</strong> ${missingMovRows} indicator row(s) reported accomplishments &gt; 0 without an attached MOV file. Attach supporting proofs (PDF, image, document) to maintain COA audit readiness.`;
                    }
                    movBanner.classList.remove('hidden');
                } else {
                    movBanner.classList.add('hidden');
                }
            }

            return missingRcaRows;
        }

        function updateMonthlyEvidencePackCount(delta) {
            const countEl = document.getElementById('monthly-evidence-pack-count');
            if (!countEl) return;
            const current = parseInt((countEl.textContent || '0').replace(/[^\d]/g, ''), 10) || 0;
            const next = Math.max(0, current + delta);
            countEl.textContent = `(${next})`;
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

                const missingMovRows = rows.filter(r => recalculateMonthlyRow(r).missingMov);
                if (movGateMode === 'strict' && missingMovRows.length > 0) {
                    const label = missingMovRows[0].dataset.indicatorLabel || 'an indicator';
                    missingMovRows[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (typeof window.appAlert === 'function') {
                        window.appAlert(
                            `COA Evidence is required in strict mode. Please attach at least one MOV file for "${label}" (${missingMovRows.length} indicator(s) missing proof).`,
                            'MOV Evidence Required',
                            'rose'
                        );
                    }
                    return;
                }

                if (movGateMode === 'warn' && missingMovRows.length > 0 && typeof window.appConfirm === 'function') {
                    const previewLabels = missingMovRows
                        .slice(0, 3)
                        .map(r => r.dataset.indicatorLabel || 'Indicator')
                        .join(', ');
                    const extra = missingMovRows.length > 3 ? ` and ${missingMovRows.length - 3} more` : '';
                    const proceedWithoutMov = await window.appConfirm({
                        title: 'Submit Without Full MOV Evidence?',
                        message: `${missingMovRows.length} indicator(s) reported accomplishments > 0 without an attached MOV file (${previewLabels}${extra}). Submit to Division Chief anyway?`,
                        confirmLabel: 'Submit Anyway',
                        tone: 'amber',
                    });
                    if (!proceedWithoutMov) return;
                } else if (typeof window.appConfirm === 'function') {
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

        function openMovPreviewFromEl(el) {
            if (!el) return;
            openMovPreviewModal(
                el.dataset.previewUrl || '',
                el.dataset.downloadUrl || '#',
                el.dataset.fileName || 'MOV File',
                el.dataset.previewKind || 'pdf'
            );
        }

        function openMovPreviewModal(previewUrl, downloadUrl, fileName, kind) {
            const modal = document.getElementById('movPreviewModal');
            const title = document.getElementById('movPreviewTitle');
            const badge = document.getElementById('movPreviewKindBadge');
            const newTabLink = document.getElementById('movPreviewNewTabLink');
            const downloadLink = document.getElementById('movPreviewDownloadLink');
            const loading = document.getElementById('movPreviewLoading');
            const pdfFrame = document.getElementById('movPreviewPdfFrame');
            const imgEl = document.getElementById('movPreviewImage');
            if (!modal || !previewUrl) return;

            title.textContent = fileName || 'MOV Preview';
            badge.textContent = kind === 'image' ? 'IMAGE' : 'PDF';
            newTabLink.href = previewUrl;
            downloadLink.href = downloadUrl || previewUrl;

            pdfFrame.onload = null;
            imgEl.onload = null;
            pdfFrame.classList.add('hidden');
            imgEl.classList.add('hidden');
            loading.classList.remove('hidden');

            if (kind === 'image') {
                pdfFrame.src = 'about:blank';
                imgEl.onload = () => {
                    loading.classList.add('hidden');
                    imgEl.classList.remove('hidden');
                };
                imgEl.src = previewUrl;
            } else {
                imgEl.removeAttribute('src');
                pdfFrame.onload = () => {
                    loading.classList.add('hidden');
                    pdfFrame.classList.remove('hidden');
                };
                pdfFrame.src = previewUrl;
            }

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeMovPreviewModal() {
            const modal = document.getElementById('movPreviewModal');
            const pdfFrame = document.getElementById('movPreviewPdfFrame');
            const imgEl = document.getElementById('movPreviewImage');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            if (pdfFrame) {
                pdfFrame.onload = null;
                pdfFrame.src = 'about:blank';
            }
            if (imgEl) {
                imgEl.onload = null;
                imgEl.removeAttribute('src');
            }
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeMovPreviewModal();
                closeMonthlyReturnModal();
            }
        });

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

                    const delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'text-slate-400 hover:text-rose-600 font-bold leading-none shrink-0';
                    delBtn.title = 'Remove file';
                    delBtn.textContent = '×';
                    delBtn.onclick = () => deleteMovFile(data.mov.delete_url, delBtn);

                    if (data.mov.is_previewable && data.mov.preview_url) {
                        const previewBtn = document.createElement('button');
                        previewBtn.type = 'button';
                        previewBtn.className = 'truncate max-w-[115px] text-left font-semibold text-emerald-700 hover:text-emerald-900 hover:underline cursor-pointer';
                        previewBtn.title = `Preview ${data.mov.file_name}`;
                        const icon = data.mov.preview_kind === 'pdf' ? '📄' : '🖼️';
                        previewBtn.textContent = `${icon} ${data.mov.file_name}`;
                        previewBtn.onclick = () => openMovPreviewModal(
                            data.mov.preview_url,
                            data.mov.download_url,
                            data.mov.file_name,
                            data.mov.preview_kind
                        );

                        const actions = document.createElement('div');
                        actions.className = 'flex items-center gap-1 shrink-0';

                        const dlLink = document.createElement('a');
                        dlLink.href = data.mov.download_url;
                        dlLink.className = 'text-slate-400 hover:text-emerald-700 font-bold leading-none';
                        dlLink.title = `Download ${data.mov.file_name}`;
                        dlLink.innerHTML = '&#8681;';

                        actions.appendChild(dlLink);
                        actions.appendChild(delBtn);
                        row.appendChild(previewBtn);
                        row.appendChild(actions);
                    } else {
                        const link = document.createElement('a');
                        link.href = data.mov.download_url;
                        link.className = 'truncate max-w-[120px] font-semibold text-emerald-700 hover:underline';
                        link.title = `Download ${data.mov.file_name}`;
                        link.textContent = `📎 ${data.mov.file_name}`;

                        row.appendChild(link);
                        row.appendChild(delBtn);
                    }

                    list.appendChild(row);
                    updateMonthlyEvidencePackCount(1);
                    refreshAllMonthlyRows();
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
                updateMonthlyEvidencePackCount(-1);
                refreshAllMonthlyRows();
            } catch (err) {
                if (typeof window.appAlert === 'function') {
                    window.appAlert(err.message || 'Could not remove MOV file.', 'Error', 'rose');
                }
            }
        }

        function refreshUnlockCountdown() {
            const el = document.getElementById('activeUnlockCountdown');
            if (!el || !el.dataset.expiresAt) return;
            const expiresMs = Date.parse(el.dataset.expiresAt);
            if (Number.isNaN(expiresMs)) return;
            const diffSec = Math.floor((expiresMs - Date.now()) / 1000);
            if (diffSec <= 0) {
                el.textContent = 'Expired — reload to lock';
                el.className = 'px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-300 text-[10px] font-black';
                return;
            }
            const days = Math.floor(diffSec / 86400);
            const hours = Math.floor((diffSec % 86400) / 3600);
            const mins = Math.floor((diffSec % 3600) / 60);
            const parts = [];
            if (days > 0) parts.push(`${days}d`);
            if (hours > 0 || days > 0) parts.push(`${hours}h`);
            parts.push(`${mins}m left`);
            el.textContent = parts.join(' ');
        }

        document.addEventListener('DOMContentLoaded', () => {
            refreshAllMonthlyRows();
            refreshUnlockCountdown();
            setInterval(refreshUnlockCountdown, 60000);
        });
        document.addEventListener('input', function(e) {
            if (e.target.closest('.monthly-item-row')) {
                refreshAllMonthlyRows();
            }
        });
    </script>
@endsection
