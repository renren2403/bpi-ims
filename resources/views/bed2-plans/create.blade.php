<!--create.blade.php BED-2 Target Plan (Spreadsheet Editor with Dedicated Hierarchy Rows)-->
@extends('layouts.app')
@section('title', 'BED-2 Physical Plan Spreadsheet Editor')

@section('content')
    <style>
        /* Prevent browser number input spinners from taking width and cutting off decimals on zoom */
        .sheet-number-input::-webkit-outer-spin-button,
        .sheet-number-input::-webkit-inner-spin-button,
        input[type="number"]::-webkit-outer-spin-button,
        input[type="number"]::-webkit-inner-spin-button {
            -webkit-appearance: none !important;
            margin: 0 !important;
        }

        .sheet-number-input,
        input[type="number"] {
            -moz-appearance: textfield !important;
        }

        /* High-visibility, prominent vertical and horizontal scrollbars for BED-2 Smart Sheet */
        .sheet-scroll-container::-webkit-scrollbar {
            height: 12px;
            width: 12px;
        }

        .sheet-scroll-container::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 6px;
        }

        .sheet-scroll-container::-webkit-scrollbar-thumb {
            background: #94a3b8;
            border-radius: 6px;
            border: 3px solid #f1f5f9;
        }

        .sheet-scroll-container::-webkit-scrollbar-thumb:hover {
            background: #059669;
        }

        .sheet-scroll-container {
            scrollbar-width: thin;
            scrollbar-color: #94a3b8 #f1f5f9;
        }

        /* True Spreadsheet Cell Focus & In-Cell Input Styling */
        .sheet-cell-input {
            border: 0 !important;
            outline: none !important;
            background: transparent !important;
            width: 100% !important;
            box-shadow: none !important;
            border-radius: 0 !important;
        }

        input.sheet-cell-input {
            height: 100% !important;
        }

        .sheet-cell-input:focus {
            background: rgba(16, 185, 129, 0.08) !important;
            box-shadow: inset 0 0 0 1.5px #10b981 !important;
        }

        .sheet-cell-input-amber:focus {
            background: rgba(245, 158, 11, 0.1) !important;
            box-shadow: inset 0 0 0 1.5px #f59e0b !important;
        }

        /* Auto-wrapping multi-line spreadsheet textarea cells */
        .sheet-cell-textarea {
            resize: none !important;
            overflow: hidden !important;
            white-space: pre-wrap !important;
            word-break: break-word !important;
            overflow-wrap: break-word !important;
            line-height: 1.4 !important;
            min-height: 28px !important;
            padding: 4px 6px !important;
            display: block !important;
            box-sizing: border-box !important;
        }
    </style>
    <div class="space-y-4">
        <!-- Top Toolbar & Status Bar -->
        <div class="bg-white p-3.5 sm:p-4 rounded-xl border border-slate-200/90 shadow-sm">
            <div class="flex flex-col lg:flex-row justify-between lg:items-center gap-3">
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">
                            BED-2 Physical Plan Worksheet
                        </h2>
                        <span
                            class="px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-100 text-emerald-800 uppercase tracking-wide">
                            FY {{ $year }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2 mt-2 flex-wrap text-[11px]">
                        <span class="font-extrabold text-slate-400 uppercase tracking-wider text-[10px]">Hierarchy
                            Legend:</span>
                        <span
                            class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-purple-50 text-purple-900 font-extrabold border-l-4 border-l-purple-600 shadow-2xs">
                            Purple Border = Program / PAP
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-indigo-50 text-indigo-900 font-extrabold border-l-4 border-l-indigo-500 shadow-2xs">
                            Indigo Border = Activity
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-amber-50 text-amber-900 font-extrabold border-l-4 border-l-amber-500 shadow-2xs">
                            Amber Border = Sub-activity
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-teal-50 text-teal-900 font-extrabold border-l-4 border-l-teal-500 shadow-2xs">
                            Teal Border = Sub-group
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-slate-50 text-slate-700 font-bold border-l-4 border-l-slate-300 shadow-2xs">
                            White Rows = Indicators &amp; Targets
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" id="openCsvImportBtn" onclick="openCsvImportModal()"
                        @if ($isSheetLockedForUser ?? false) disabled title="Locked while under review or approved" @endif
                        class="px-3.5 py-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-extrabold text-xs transition flex items-center gap-1.5 shadow-xs disabled:opacity-40 disabled:cursor-not-allowed">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                        </svg>
                        <span>Import Excel / CSV</span>
                    </button>
                    <a href="{{ route('bed2-plans.index', array_filter(['year' => $year, 'operating_unit_id' => ($isPrivileged ?? false) ? $defaultOuId : null, 'fund_source_id' => $selectedFundSourceId])) }}"
                        class="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-bold text-xs transition flex items-center gap-1.5 shadow-xs">
                        <span>&larr;</span>
                        <span>Back to Matrix</span>
                    </a>
                </div>
            </div>
            <!-- Jurisdiction Selector Bar -->
            <div
                class="mt-3 pt-2.5 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-3 flex-wrap">
                    <div class="flex items-center gap-1.5">
                        <span class="font-bold text-slate-500 uppercase tracking-wider text-[11px]">Operating Unit:</span>
                        @if (auth()->user()->can('bed2.manage_all_units') ||
                                auth()->user()->hasAnyRole(['superadmin', 'admin', 'evaluator']))
                            <select id="ouSelector" onchange="changeOuOrYear(this)"
                                class="px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 font-bold text-slate-800 text-xs focus:bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500">
                                @foreach ($operatingUnits as $ou)
                                    <option value="{{ $ou->id }}" {{ $defaultOuId == $ou->id ? 'selected' : '' }}>
                                        {{ $ou->name }} ({{ $ou->code }})
                                    </option>
                                @endforeach
                            </select>
                        @else
                            <span
                                class="font-extrabold text-slate-800 bg-slate-100 px-2 py-0.5 rounded border border-slate-200">
                                {{ auth()->user()->operatingUnit?->name ?? 'Assigned Unit' }}
                                ({{ auth()->user()->operatingUnit?->code ?? 'N/A' }})
                            </span>
                        @endif
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-bold text-slate-500 uppercase tracking-wider text-[11px]">Fiscal Year:</span>
                        <input type="number" id="yearSelector" value="{{ $year }}" min="2020" max="2050"
                            onchange="changeOuOrYear(this)"
                            class="w-20 px-2 py-1 rounded-lg border border-slate-200 bg-slate-50 font-bold text-slate-800 text-xs text-center focus:bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500">
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-bold text-slate-500 uppercase tracking-wider text-[11px]">Funding Source:</span>
                        <select id="fundSourceSelector" onchange="changeOuOrYear(this)"
                            class="px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 font-bold text-slate-800 text-xs focus:bg-white focus:outline-none focus:ring-1 focus:ring-emerald-500 max-w-[260px]">
                            @foreach ($fundSources as $fs)
                                @php $fsRowCount = (int) ($ouFundSourceCounts[$fs->id] ?? 0); @endphp
                                <option value="{{ $fs->id }}"
                                    {{ (int) $selectedFundSourceId === (int) $fs->id ? 'selected' : '' }}>
                                    [{{ $fs->code }}]
                                    {{ $fs->name }}{{ $fsRowCount > 0 ? " ({$fsRowCount} rows)" : ' (New)' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <!-- Live Matrix Summary Status -->
                <div class="flex items-center gap-2">
                    <span id="matrixSummaryBadge"
                        class="px-3 py-1 rounded-xl bg-slate-100 text-slate-700 font-extrabold text-[11px]">
                        0 Indicator Commitments
                    </span>
                    @php
                        $saveCtaLabel = ($isPrivileged ?? false) && ($hasLockedPlans ?? false) ? 'Save BED-2 Changes' : 'Save BED-2 Draft';
                    @endphp
                    <button type="button" id="topSaveSheetBtn"
                        @if ($isSheetLockedForUser ?? false) disabled title="Locked while under review or approved" @else onclick="document.getElementById('smartSheetForm').requestSubmit()" @endif
                        class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs rounded-xl shadow-md shadow-emerald-600/20 transition flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                        <span>💾</span>
                        <span>{{ $saveCtaLabel }}</span>
                    </button>
                </div>
            </div>
        </div>
        @php
            $sheetCellCommentCount = $existingPlans->sum(fn($p) => $p->comments->count());
            $sheetReturnedRemarks = $existingPlans
                ->where('status', 'returned')
                ->pluck('remarks')
                ->filter()
                ->unique()
                ->values();
        @endphp
        @if (($overallComment ?? null) || $sheetCellCommentCount > 0 || $sheetReturnedRemarks->isNotEmpty())
            <div class="p-4 bg-rose-50/90 border border-rose-200 rounded-2xl text-xs space-y-2 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 text-rose-900 font-extrabold">
                        <span>💬</span>
                        <span>Division Chief Review Feedback for FY {{ $year }} BED-2</span>
                    </div>
                    @if ($sheetCellCommentCount > 0)
                        <span
                            class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-rose-100 text-rose-800 border border-rose-200">
                            {{ $sheetCellCommentCount }} Cell Comment(s) Highlighted Below
                        </span>
                    @endif
                </div>
                @if ($overallComment ?? null)
                    <div class="p-3 rounded-xl bg-white border border-rose-200/80 text-slate-800 space-y-1">
                        <p class="text-[10px] font-black uppercase tracking-wider text-indigo-700">
                            Overall Draft Comment @if ($overallComment->user)
                                &mdash; {{ $overallComment->user->name }}
                            @endif
                        </p>
                        <p class="text-xs font-semibold text-slate-800 leading-relaxed">{{ $overallComment->comment }}</p>
                    </div>
                @endif
                @foreach ($sheetReturnedRemarks as $sheetRemark)
                    @if (!($overallComment ?? null) || !str_contains($sheetRemark, $overallComment->comment))
                        <p class="text-xs font-semibold text-rose-800 italic">{{ $sheetRemark }}</p>
                    @endif
                @endforeach
            </div>
        @endif
        @if ($isSheetLockedForUser ?? false)
            <div id="worksheetLockedBanner"
                class="p-4 bg-amber-50 border border-amber-200 rounded-2xl text-xs text-amber-900 flex flex-col sm:flex-row sm:items-center justify-between gap-2 shadow-sm">
                <div class="space-y-0.5">
                    <p class="font-black flex items-center gap-1.5">
                        <span>🔒</span>
                        <span>Worksheet Locked &mdash; [{{ $selectedFundSource?->code ?? 'GAA' }}] FY {{ $year }}</span>
                    </p>
                    <p class="font-medium text-amber-800">
                        This Funding Source BED-2 is currently in <strong>{{ implode(', ', $lockedStatusLabels ?? []) }}</strong> status and cannot be edited by encoders.
                        Switch Funding Source above to encode another program/fund, or wait for reviewer return.
                    </p>
                </div>
            </div>
        @elseif (($isPrivileged ?? false) && ($hasLockedPlans ?? false))
            <div id="pmoOverrideBanner"
                class="p-3.5 bg-indigo-50/90 border border-indigo-200 rounded-2xl text-xs text-indigo-950 flex items-center gap-2.5 shadow-sm">
                <span class="text-sm shrink-0">🛡️</span>
                <p class="font-semibold">
                    <strong>PMO Override Mode &mdash; [{{ $selectedFundSource?->code ?? 'GAA' }}] FY {{ $year }}:</strong>
                    Rows in this Funding Source are currently in <strong>{{ implode(', ', $lockedStatusLabels ?? []) }}</strong> status.
                    Saving changes here updates targets while preserving each existing row's workflow status.
                </p>
            </div>
        @endif
        @if ($errors->any())
            <div
                class="p-4 bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold rounded-2xl space-y-1 shadow-sm">
                <p class="font-extrabold">Please review the following errors:</p>
                <ul class="list-disc list-inside space-y-0.5 font-normal">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <!-- The Smart Spreadsheet Form -->
        <form method="POST" action="{{ route('bed2-plans.store') }}" id="smartSheetForm" class="space-y-4">
            @csrf
            <input type="hidden" name="operating_unit_id" value="{{ $defaultOuId }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="fund_source_id" value="{{ $selectedFundSourceId }}">
            <!-- Table Container with Full Screen Height and Responsive Scrollbars -->
            <div
                class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden flex flex-col h-[calc(100vh-285px)] min-h-[440px]">
                <div id="tableScrollContainer"
                    class="sheet-scroll-container flex-1 overflow-x-auto overflow-y-auto relative">
                    <table class="w-full text-left text-xs border-collapse" id="smartSheetTable">
                        <!-- Clean Sticky Table Header -->
                        <thead
                            class="sticky top-0 z-30 bg-slate-50 text-slate-600 text-[10px] font-extrabold uppercase tracking-wider border-b border-slate-200 shadow-[0_1px_3px_rgba(15,23,42,0.06)] select-none">
                            <tr>
                                <th rowspan="2"
                                    class="p-3 border-r border-slate-200 min-w-[340px] max-w-[420px] w-[370px] text-left bg-slate-50 text-slate-700">
                                    PROGRAM / PROJECTS / ACTIVITIES
                                </th>
                                <th rowspan="2"
                                    class="p-3 border-r border-slate-200 min-w-[320px] max-w-[420px] w-[360px] text-left bg-slate-50 text-slate-700">
                                    KEY INDICATORS
                                </th>
                                <th rowspan="2"
                                    class="p-2 border-r border-amber-200 min-w-[100px] w-[100px] text-center bg-amber-50/90 text-amber-900 font-black">
                                    Annual Target
                                </th>
                                <!-- Q1: Emerald / Mint -->
                                <th colspan="4"
                                    class="p-1.5 border-r border-emerald-300 text-center bg-emerald-100 font-extrabold text-emerald-950 tracking-wide">
                                    1st Quarter
                                </th>
                                <!-- Q2: Sky / Cyan Blue -->
                                <th colspan="4"
                                    class="p-1.5 border-r border-sky-300 text-center bg-sky-100 font-extrabold text-sky-950 tracking-wide">
                                    2nd Quarter
                                </th>
                                <!-- Q3: Warm Amber / Gold -->
                                <th colspan="4"
                                    class="p-1.5 border-r border-amber-300 text-center bg-amber-100 font-extrabold text-amber-950 tracking-wide">
                                    3rd Quarter
                                </th>
                                <!-- Q4: Soft Purple / Violet -->
                                <th colspan="4"
                                    class="p-1.5 border-r border-purple-300 text-center bg-purple-100 font-extrabold text-purple-950 tracking-wide">
                                    4th Quarter
                                </th>
                                <th rowspan="2"
                                    class="p-2 border-r border-slate-200 min-w-[100px] w-[100px] text-center bg-slate-50 text-slate-700">
                                    Balance
                                </th>
                                <th rowspan="2"
                                    class="sticky right-0 top-0 z-40 p-2 text-center min-w-[210px] w-[210px] bg-slate-100 text-slate-800 shadow-[-4px_0_6px_-2px_rgba(0,0,0,0.08)] border-l border-slate-300">
                                    ⚡ Action / Insert
                                </th>
                            </tr>
                            <tr class="text-[9px] font-bold text-slate-500 bg-slate-100/60 border-t border-slate-200">
                                <!-- Q1 (Mint / Emerald) -->
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-emerald-50/50 text-emerald-900">
                                    Jan</th>
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-emerald-50/50 text-emerald-900">
                                    Feb</th>
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-emerald-50/50 text-emerald-900">
                                    Mar</th>
                                <th
                                    class="p-1 border-r border-emerald-300 min-w-[70px] w-[70px] text-center bg-emerald-200/90 font-black text-emerald-950">
                                    Q1</th>

                                <!-- Q2 (Sky / Cyan) -->
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-sky-50/50 text-sky-900">
                                    Apr</th>
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-sky-50/50 text-sky-900">
                                    May</th>
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-sky-50/50 text-sky-900">
                                    Jun</th>
                                <th
                                    class="p-1 border-r border-sky-300 min-w-[70px] w-[70px] text-center bg-sky-200/90 font-black text-sky-950">
                                    Q2</th>

                                <!-- Q3 (Warm Amber) -->
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-amber-50/50 text-amber-900">
                                    Jul</th>
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-amber-50/50 text-amber-900">
                                    Aug</th>
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-amber-50/50 text-amber-900">
                                    Sep</th>
                                <th
                                    class="p-1 border-r border-amber-300 min-w-[70px] w-[70px] text-center bg-amber-200/90 font-black text-amber-950">
                                    Q3</th>

                                <!-- Q4 (Soft Purple) -->
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-purple-50/50 text-purple-900">
                                    Oct</th>
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-purple-50/50 text-purple-900">
                                    Nov</th>
                                <th
                                    class="p-1 border-r border-slate-200 min-w-[65px] w-[65px] text-center bg-purple-50/50 text-purple-900">
                                    Dec</th>
                                <th
                                    class="p-1 border-r border-purple-300 min-w-[70px] w-[70px] text-center bg-purple-200/90 font-black text-purple-950">
                                    Q4</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white" id="sheetTbody">
                            <!-- Populated dynamically via JavaScript with structural & indicator rows -->
                        </tbody>
                    </table>
                </div>

                <!-- Bottom Spreadsheet Action Bar -->
                <div
                    class="p-3 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <button type="button" onclick="addProgramRow()"
                            @if ($isSheetLockedForUser ?? false) disabled @endif
                            class="px-3.5 py-2 bg-purple-700 hover:bg-purple-800 text-white font-extrabold text-xs rounded-xl shadow-sm transition flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                            <span>+ Add Program</span>
                        </button>
                        <button type="button" onclick="addActivityRow()"
                            @if ($isSheetLockedForUser ?? false) disabled @endif
                            class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-xs rounded-xl shadow-sm transition flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                            <span>+ Add Activity</span>
                        </button>
                        <button type="button" onclick="addSubactivityRow()"
                            @if ($isSheetLockedForUser ?? false) disabled @endif
                            class="px-3.5 py-2 bg-amber-600 hover:bg-amber-700 text-white font-extrabold text-xs rounded-xl shadow-sm transition flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                            <span>+ Add Sub-activity</span>
                        </button>
                        <button type="button" onclick="addSubgroupRow()"
                            @if ($isSheetLockedForUser ?? false) disabled @endif
                            class="px-3.5 py-2 bg-teal-600 hover:bg-teal-700 text-white font-extrabold text-xs rounded-xl shadow-sm transition flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                            <span>+ Add Sub-group</span>
                        </button>
                        <button type="button" onclick="addIndicatorRow()"
                            @if ($isSheetLockedForUser ?? false) disabled @endif
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs rounded-xl shadow-sm transition flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                            <span class="text-white font-extrabold text-sm leading-none">+</span>
                            <span>Add Indicator Row</span>
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" id="bottomSaveSheetBtn"
                            @if ($isSheetLockedForUser ?? false) disabled title="Locked while under review or approved" @else onclick="document.getElementById('smartSheetForm').requestSubmit()" @endif
                            class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs shadow-md shadow-emerald-600/20 transition flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                            <span>💾</span>
                            <span>{{ $saveCtaLabel }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Self-Service Excel / CSV / Google Sheet Importer Modal -->
    <div id="csvImportModal"
        class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900">Import BED-2 Spreadsheet (Excel / CSV)</h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Supports native Excel (<code>.xlsx</code>), Google Sheets downloads (<code>.xlsx</code> or <code>.csv</code>),
                        BPI-IPMS exports, or our templates.
                    </p>
                </div>
                <button type="button" onclick="closeCsvImportModal()"
                    class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
            </div>

            <div class="p-5 space-y-4 text-xs">
                <div
                    class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div>
                        <p class="font-bold text-indigo-950">Need a clean starting file?</p>
                        <p class="text-[11px] text-indigo-700">Download a pre-formatted template with sample
                            Cumulative &amp; Recurring rows.</p>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <a href="{{ route('bed2-plans.import.template.xlsx') }}"
                            class="px-2.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-[11px] shrink-0 transition">
                            Excel (.xlsx)
                        </a>
                        <a href="{{ route('bed2-plans.import.template') }}"
                            class="px-2.5 py-1.5 rounded-xl bg-white border border-indigo-200 hover:bg-indigo-100 text-indigo-800 font-extrabold text-[11px] shrink-0 transition">
                            CSV
                        </a>
                    </div>
                </div>

                <div>
                    <label for="csvImportFile" class="block font-bold text-slate-700 mb-1.5">
                        Select Spreadsheet File (<code>.xlsx</code>, <code>.csv</code>, <code>.tsv</code>)
                    </label>
                    <input type="file" id="csvImportFile" accept=".xlsx,.csv,.tsv,.txt"
                        onchange="onSpreadsheetImportFileChange(this)"
                        class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-extrabold file:bg-emerald-50 file:text-emerald-800 hover:file:bg-emerald-100 border border-slate-200 rounded-xl p-1.5 bg-slate-50">
                </div>

                <div id="xlsxSheetSelectWrap" class="hidden space-y-1.5">
                    <label for="xlsxSheetNameInput" class="block font-bold text-slate-700">
                        Worksheet Tab Name <span class="font-normal text-slate-400">(optional for multi-sheet .xlsx)</span>
                    </label>
                    <select id="xlsxSheetSelect"
                        onchange="onSpreadsheetSheetSelectChange(this)"
                        class="hidden w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700">
                    </select>
                    <input type="text" id="xlsxSheetNameInput"
                        placeholder="Auto-detect BED-2 sheet (or type exact tab name)"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs text-slate-700">
                </div>

                <div>
                    <p class="font-bold text-slate-700 mb-1.5">Import Mode</p>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 bg-slate-50/60 cursor-pointer hover:bg-slate-50">
                            <input type="radio" name="csvImportMode" value="replace" checked
                                class="text-emerald-600 focus:ring-emerald-500">
                            <div>
                                <span class="font-bold text-slate-800 block">Replace Worksheet</span>
                                <span class="text-[10px] text-slate-500">Clear current grid &amp; load file</span>
                            </div>
                        </label>
                        <label
                            class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 bg-slate-50/60 cursor-pointer hover:bg-slate-50">
                            <input type="radio" name="csvImportMode" value="append"
                                class="text-emerald-600 focus:ring-emerald-500">
                            <div>
                                <span class="font-bold text-slate-800 block">Append Rows</span>
                                <span class="text-[10px] text-slate-500">Keep existing rows above</span>
                            </div>
                        </label>
                    </div>
                </div>

                <div id="csvImportFeedback" class="hidden p-3 rounded-xl text-xs font-semibold"></div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" onclick="closeCsvImportModal()"
                        class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition">
                        Cancel
                    </button>
                    <button type="button" id="csvImportSubmitBtn" onclick="submitCsvImport()"
                        class="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold transition shadow-sm">
                        Parse &amp; Load into Worksheet
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Client-Side JavaScript for BED-2 Spreadsheet Layout with Dedicated Hierarchy Rows -->
    <script>
        const existingPlansData = @json($existingPlans->values() ?? []);
        const isSheetLockedForUser = @json((bool) ($isSheetLockedForUser ?? false));
        let totalRows = 0;
        let isSheetDirty = false;
        let isInitialHydration = true;

        function markSheetDirty() {
            if (!isInitialHydration && !isSheetLockedForUser) {
                isSheetDirty = true;
            }
        }

        function applyLockedSheetState() {
            if (!isSheetLockedForUser) return;
            const form = document.getElementById('smartSheetForm');
            if (!form) return;
            form.querySelectorAll('input, textarea, select, button').forEach(el => {
                if (el.type === 'hidden') return;
                el.disabled = true;
                el.classList.add('opacity-75', 'cursor-not-allowed');
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            ['ouSelector', 'yearSelector', 'fundSourceSelector'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.dataset.prevValue = el.value;
            });

            if (existingPlansData && existingPlansData.length > 0) {
                // Group existing plans into their Program -> Activity -> Subactivity -> Indicator hierarchy
                loadExistingPlansHierarchically(existingPlansData);
            } else {
                // Initialize clean spreadsheet with just 1 Program row.
                // No default indicator row: user can add Activity, Sub-activity, or Indicator rows as needed.
                addProgramRow();
            }
            syncAllHierarchies();
            updateSummaryCounters();
            applyLockedSheetState();
            isInitialHydration = false;
            resizeAllTextareas();
            setTimeout(resizeAllTextareas, 50);
            setTimeout(resizeAllTextareas, 200);
            window.addEventListener('resize', resizeAllTextareas);
            if (document.fonts) {
                document.fonts.ready.then(resizeAllTextareas);
            }
            if (!isSheetLockedForUser && new URLSearchParams(window.location.search).get('import') === '1') {
                openCsvImportModal();
            }

            // Intercept form submission to guarantee all indicator rows have synced parent hierarchy
            const form = document.getElementById('smartSheetForm');
            if (form) {
                form.addEventListener('input', markSheetDirty);
                form.addEventListener('change', markSheetDirty);

                form.addEventListener('submit', function(e) {
                    if (isSheetLockedForUser) {
                        e.preventDefault();
                        return false;
                    }
                    syncAllHierarchies();

                    const dataRows = document.querySelectorAll('.data-row');
                    if (dataRows.length === 0) {
                        e.preventDefault();
                        appAlert('Please add at least one Indicator Row before saving.',
                            'Indicator Required', 'amber');
                        return false;
                    }

                    for (const tr of dataRows) {
                        const idx = tr.getAttribute('data-index');
                        const papId = document.getElementById(`pap_id_${idx}`)?.value;
                        const progName = document.getElementById(`program_name_${idx}`)?.value?.trim();
                        const indName = document.getElementById(`indicator_search_${idx}`)?.value.trim();

                        if (!papId && !progName) {
                            e.preventDefault();
                            appAlert(
                                'Every indicator row must be placed under a Program / PAP. Please type a Program above your indicators.',
                                'Program Required',
                                'amber'
                            );
                            return false;
                        }
                        if (!indName) {
                            e.preventDefault();
                            appAlert(
                                'Please enter a Key Performance Indicator for all indicator rows.',
                                'Indicator Name Required',
                                'amber'
                            );
                            document.getElementById(`indicator_search_${idx}`)?.focus();
                            return false;
                        }
                    }

                    isSheetDirty = false;
                });
            }
        });

        async function changeOuOrYear(changedEl = null) {
            if (isSheetDirty && !isSheetLockedForUser) {
                const confirmed = await appConfirm({
                    title: 'Discard Unsaved Changes?',
                    message: 'You have unsaved edits in this BED-2 worksheet. Switching Operating Unit, Fiscal Year, or Funding Source will discard them. Continue?',
                    confirmLabel: 'Discard & Switch',
                    tone: 'amber',
                });
                if (!confirmed) {
                    if (changedEl && changedEl.dataset.prevValue !== undefined) {
                        changedEl.value = changedEl.dataset.prevValue;
                    }
                    return;
                }
            }

            const ouId = document.getElementById('ouSelector') ? document.getElementById('ouSelector').value :
                '{{ $defaultOuId }}';
            const year = document.getElementById('yearSelector').value;
            const fundSourceId = document.getElementById('fundSourceSelector') ?
                document.getElementById('fundSourceSelector').value :
                '{{ $selectedFundSourceId }}';
            window.location.href = "{{ route('bed2-plans.create') }}?operating_unit_id=" + ouId + "&year=" + year +
                "&fund_source_id=" + fundSourceId;
        }

        // Dynamically auto-resizes multi-line textareas so content is cleanly wrapped and never truncated
        function autoResizeTextarea(el) {
            if (!el) return;
            el.style.setProperty('height', 'auto', 'important');
            const targetHeight = Math.max(28, el.scrollHeight);
            el.style.setProperty('height', targetHeight + 'px', 'important');
        }

        function resizeAllTextareas() {
            document.querySelectorAll('.sheet-cell-textarea').forEach(autoResizeTextarea);
        }

        // Prevent Enter key in single-cell textareas from inserting unwanted linebreaks
        document.addEventListener('keydown', function(e) {
            if (e.target && e.target.classList.contains('sheet-cell-textarea') && e.key === 'Enter') {
                e.preventDefault();
                e.target.blur();
            }
        });

        // Helper to insert a row either after a specific reference row or at the end of the table
        function insertRow(html, insertAfterRow = null) {
            const tbody = document.getElementById('sheetTbody');
            let inserted;
            if (insertAfterRow && insertAfterRow.parentNode === tbody) {
                insertAfterRow.insertAdjacentHTML('afterend', html);
                inserted = insertAfterRow.nextElementSibling;
            } else {
                tbody.insertAdjacentHTML('beforeend', html);
                inserted = tbody.lastElementChild;
            }
            markSheetDirty();
            return inserted;
        }

        // Removes any structural or header row and resyncs
        function removeRow(tr) {
            if (!tr) return;
            tr.remove();
            syncAllHierarchies();
            updateSummaryCounters();
            markSheetDirty();
        }

        // Toggle row in-between insert popover menu
        function toggleRowInsertMenu(btn) {
            const menu = btn.nextElementSibling;
            if (!menu) return;
            const isHidden = menu.classList.contains('hidden');
            closeAllInsertMenus();
            if (isHidden) {
                const td = btn.closest('td');
                if (td) {
                    td.style.zIndex = '35';
                }

                // Flip upward if near the bottom of the scroll container
                const rect = btn.getBoundingClientRect();
                const container = document.getElementById('tableScrollContainer');
                const contRect = container ? container.getBoundingClientRect() : {
                    bottom: window.innerHeight,
                    top: 0
                };
                const spaceBelow = Math.min(window.innerHeight, contRect.bottom) - rect.bottom;
                if (spaceBelow < 165 && (rect.top - contRect.top) > 150) {
                    menu.classList.remove('top-full', 'mt-1');
                    menu.classList.add('bottom-full', 'mb-1');
                } else {
                    menu.classList.remove('bottom-full', 'mb-1');
                    menu.classList.add('top-full', 'mt-1');
                }

                menu.classList.remove('hidden');
            }
        }

        function closeAllInsertMenus() {
            document.querySelectorAll('.row-insert-menu').forEach(m => {
                m.classList.add('hidden');
                const td = m.closest('td');
                if (td) {
                    td.style.zIndex = '';
                }
            });
        }

        document.addEventListener('click', function(e) {
            if (!e.target.closest('.row-insert-menu') && !e.target.closest(
                    'button[onclick*="toggleRowInsertMenu"]')) {
                closeAllInsertMenus();
            }
        });

        // Traverses backwards to find the nearest preceding Program row
        function getPrecedingProgram(rowEl) {
            let prev = rowEl ? rowEl.previousElementSibling : null;
            while (prev) {
                if (prev.classList.contains('program-row')) {
                    const idInput = prev.querySelector('.program-id-hidden');
                    const nameInput = prev.querySelector('.program-input');
                    return {
                        id: idInput ? idInput.value : '',
                        name: nameInput ? nameInput.value : ''
                    };
                }
                prev = prev.previousElementSibling;
            }
            return null;
        }

        // Traverses backwards to find the nearest preceding Activity row within the current Program
        function getPrecedingActivity(rowEl) {
            let prev = rowEl ? rowEl.previousElementSibling : null;
            while (prev) {
                if (prev.classList.contains('program-row')) break; // Program boundary reached
                if (prev.classList.contains('activity-row')) {
                    const actInput = prev.querySelector('.activity-input');
                    return actInput ? actInput.value.trim() : '';
                }
                prev = prev.previousElementSibling;
            }
            return '';
        }

        // Traverses backwards to find the nearest preceding Sub-activity row within the current Activity
        function getPrecedingSubactivity(rowEl) {
            let prev = rowEl ? rowEl.previousElementSibling : null;
            while (prev) {
                if (prev.classList.contains('program-row') || prev.classList.contains('activity-row'))
                    break; // Boundary reached
                if (prev.classList.contains('subactivity-row')) {
                    const subInput = prev.querySelector('.subactivity-input');
                    return subInput ? subInput.value.trim() : '';
                }
                prev = prev.previousElementSibling;
            }
            return '';
        }

        // Scans the full DOM top-to-bottom and stamps parent values into all indicator rows
        function syncAllHierarchies() {
            const tbody = document.getElementById('sheetTbody');
            if (!tbody) return;

            let currentPapId = '';
            let currentPapName = '';
            let currentActivity = '';
            let currentSubProgram = '';
            let currentSubGroup = '';

            for (const tr of tbody.children) {
                if (tr.classList.contains('program-row')) {
                    const idInput = tr.querySelector('.program-id-hidden');
                    const nameInput = tr.querySelector('.program-input');
                    currentPapId = idInput ? idInput.value : '';
                    currentPapName = nameInput ? nameInput.value.trim() : '';
                    currentActivity = '';
                    currentSubProgram = '';
                    currentSubGroup = '';
                } else if (tr.classList.contains('activity-row')) {
                    const actInput = tr.querySelector('.activity-input');
                    currentActivity = actInput ? actInput.value.trim() : '';
                    currentSubProgram = ''; // Reset sub-program whenever a new activity is encountered
                    currentSubGroup = '';
                } else if (tr.classList.contains('subactivity-row')) {
                    const subInput = tr.querySelector('.subactivity-input');
                    currentSubProgram = subInput ? subInput.value.trim() : '';
                    currentSubGroup = '';
                } else if (tr.classList.contains('subgroup-row')) {
                    const sgInput = tr.querySelector('.subgroup-input');
                    currentSubGroup = sgInput ? sgInput.value.trim() : '';
                } else if (tr.classList.contains('data-row')) {
                    const idx = tr.getAttribute('data-index');
                    const papHidden = document.getElementById(`pap_id_${idx}`);
                    const progHidden = document.getElementById(`program_name_${idx}`);
                    const actHidden = document.getElementById(`activity_${idx}`);
                    const subHidden = document.getElementById(`sub_program_${idx}`);
                    const subGroupHidden = document.getElementById(`sub_group_${idx}`);
                    if (papHidden) papHidden.value = currentPapId;
                    if (progHidden) progHidden.value = currentPapName;
                    if (actHidden) actHidden.value = currentActivity;
                    if (subHidden) subHidden.value = currentSubProgram;
                    if (subGroupHidden) subGroupHidden.value = currentSubGroup;
                }
            }
        }

        // Loads saved plans structured under their dedicated hierarchy rows
        function loadExistingPlansHierarchically(plans) {
            let lastProgram = null;
            let lastActivity = null;
            let lastSubProgram = null;
            let lastSubGroup = null;

            plans.forEach(plan => {
                const pap = plan.pap;
                const progName = pap ? (pap.category || pap.name) : '';
                const actName = plan.activity || (plan.performance_indicator ? plan.performance_indicator.activity :
                    '');
                const subProgName = plan.sub_program || (plan.performance_indicator ? plan.performance_indicator
                    .sub_program : '');
                const subGroupName = plan.sub_group || (plan.performance_indicator ? plan.performance_indicator
                    .sub_group : '');

                const planComments = {};
                if (plan && Array.isArray(plan.comments)) {
                    plan.comments.forEach(c => {
                        if (c && c.cell_key) planComments[c.cell_key] = c.comment || '';
                    });
                }

                if (progName && progName !== lastProgram) {
                    addProgramRow(plan.pap_id, progName, null, planComments.program || '');
                    lastProgram = progName;
                    lastActivity = null;
                    lastSubProgram = null;
                    lastSubGroup = null;
                }

                if (actName && actName !== lastActivity) {
                    addActivityRow(actName, null, planComments.activity || '');
                    lastActivity = actName;
                    lastSubProgram = null; // Always reset sub-program on activity change
                    lastSubGroup = null;
                }

                if (subProgName && subProgName !== lastSubProgram) {
                    addSubactivityRow(subProgName, null, planComments.sub_activity || '');
                    lastSubProgram = subProgName;
                    lastSubGroup = null;
                }

                if (subGroupName && subGroupName !== lastSubGroup) {
                    addSubgroupRow(subGroupName, null, planComments.sub_group || '');
                    lastSubGroup = subGroupName;
                } else if (!subGroupName) {
                    lastSubGroup = null;
                }

                addIndicatorRow(plan);
            });
            syncAllHierarchies();
            resizeAllTextareas();
            setTimeout(resizeAllTextareas, 50);
            setTimeout(resizeAllTextareas, 200);
        }
        // 1. PROGRAM ROW: Dedicated structural row with NOTHING in Indicator & Target columns
        function addProgramRow(progId = '', progName = '', insertAfterRow = null, cellComment = '') {
            const rowId = 'prog_row_' + Date.now() + '_' + Math.random().toString(36).substr(2, 6);
            const html = `
                <tr class="program-row bg-slate-100/90 border-t-2 border-b border-slate-300 font-bold select-none" id="${rowId}">
                    <!-- Col 1 & 2: Program Title (Bleeds across Key Indicators column with full auto-wrapping) -->
                    <td colspan="2" class="p-1 px-2 border-r border-slate-300 border-l-4 border-l-purple-600 align-middle relative ${cellComment ? 'bg-rose-50/50' : ''}" ${cellComment ? `title="${escapeHtml(cellComment)}"` : ''}>
                        ${cellComment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <div class="relative w-full">
                            <textarea rows="1" class="program-input sheet-cell-input sheet-cell-textarea text-xs font-black text-slate-900 px-2 py-1 tracking-wide uppercase placeholder:text-slate-400 placeholder:normal-case placeholder:font-normal w-full"
                                placeholder="Type Program / PAP title..." autocomplete="off"
                                oninput="autoResizeTextarea(this)">${escapeHtml(progName)}</textarea>
                            <input type="hidden" class="program-id-hidden" value="${progId}">
                            ${cellComment ? `<div class="text-[10px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 mt-0.5 mx-1 font-semibold">💬 ${escapeHtml(cellComment)}</div>` : ''}
                        </div>
                    </td>
                    <!-- Col 3: Annual Target (Blank) -->
                    <td class="p-1 border-r border-slate-300 bg-amber-50/30"></td>
                    <!-- Q1 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-emerald-300 bg-emerald-100/50"></td>
                    <!-- Q2 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-sky-300 bg-sky-100/50"></td>
                    <!-- Q3 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-amber-300 bg-amber-100/50"></td>
                    <!-- Q4 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <td class="p-1 border-r border-purple-300 bg-purple-100/50"></td>
                    <!-- Balance (Blank) -->
                    <td class="p-1 border-r border-slate-200 bg-slate-100/60"></td>
                    <!-- Col 22: Contextual Actions / Insert (Sticky Right) -->
                    <td class="sticky right-0 z-20 p-1 text-center bg-slate-100 align-middle shadow-[-4px_0_6px_-2px_rgba(0,0,0,0.08)] border-l border-slate-300 min-w-[210px] w-[210px]">
                        <div class="grid grid-cols-2 gap-1 w-full max-w-[200px] mx-auto">
                            <button type="button" onclick="addActivityRow('', this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-extrabold text-[10px] rounded border border-indigo-200 shadow-2xs transition whitespace-nowrap text-center" title="Add an Activity under this Program">
                                + Activity
                            </button>
                            <button type="button" onclick="addSubactivityRow('', this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-amber-50 hover:bg-amber-100 text-amber-700 font-extrabold text-[10px] rounded border border-amber-200 shadow-2xs transition whitespace-nowrap text-center" title="Add a Sub-activity under this Program">
                                + Sub-act
                            </button>
                            <button type="button" onclick="addIndicatorRow(null, this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-extrabold text-[10px] rounded border border-emerald-200 shadow-2xs transition whitespace-nowrap text-center" title="Add an Indicator Row under this Program">
                                + Indicator
                            </button>
                            <button type="button" onclick="removeRow(this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-[10px] rounded border border-rose-200 shadow-2xs transition whitespace-nowrap text-center" title="Remove Program Row">
                                ✕ Delete
                            </button>
                        </div>
                    </td>
                </tr>
            `;
            const newRow = insertRow(html, insertAfterRow);
            const input = newRow.querySelector('.program-input');
            const hidden = newRow.querySelector('.program-id-hidden');
            if (input) {
                autoResizeTextarea(input);
                setTimeout(() => autoResizeTextarea(input), 30);
                input.addEventListener('input', function() {
                    if (hidden) hidden.value = '';
                    syncAllHierarchies();
                });
            }
            syncAllHierarchies();
        }

        // 2. ACTIVITY ROW: Dedicated structural row with NOTHING in Indicator & Target columns
        function addActivityRow(actName = '', insertAfterRow = null, cellComment = '') {
            const rowId = 'act_row_' + Date.now() + '_' + Math.random().toString(36).substr(2, 6);

            const html = `
                <tr class="activity-row bg-slate-50 border-b border-slate-200 font-semibold select-none" id="${rowId}">
                    <!-- Col 1 & 2: Activity Title (Bleeds across Key Indicators column with full auto-wrapping) -->
                    <td colspan="2" class="p-1 px-2 border-r border-slate-200 border-l-4 border-l-indigo-500 align-middle relative ${cellComment ? 'bg-rose-50/50' : ''}" ${cellComment ? `title="${escapeHtml(cellComment)}"` : ''}>
                        ${cellComment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <div class="relative w-full pl-3">
                            <textarea rows="1" class="activity-input sheet-cell-input sheet-cell-textarea text-xs font-bold text-slate-800 px-2 py-1 placeholder:text-slate-400 placeholder:font-normal w-full"
                                placeholder="Type Activity title..." autocomplete="off"
                                oninput="autoResizeTextarea(this)">${escapeHtml(actName)}</textarea>
                            ${cellComment ? `<div class="text-[10px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 mt-0.5 mx-1 font-semibold">💬 ${escapeHtml(cellComment)}</div>` : ''}
                        </div>
                    </td>
                    <!-- Col 3: Annual Target (Blank) -->
                    <td class="p-1 border-r border-slate-300 bg-amber-50/20"></td>
                    <!-- Q1 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-emerald-300 bg-emerald-50/60"></td>
                    <!-- Q2 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-sky-300 bg-sky-50/60"></td>
                    <!-- Q3 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-amber-300 bg-amber-50/60"></td>
                    <!-- Q4 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <td class="p-1 border-r border-purple-300 bg-purple-50/60"></td>
                    <!-- Balance (Blank) -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/70"></td>
                    <!-- Col 22: Contextual Actions / Insert (Sticky Right) -->
                    <td class="sticky right-0 z-20 p-1 text-center bg-slate-50 align-middle shadow-[-4px_0_6px_-2px_rgba(0,0,0,0.08)] border-l border-slate-200 min-w-[210px] w-[210px]">
                        <div class="grid grid-cols-2 gap-1 w-full max-w-[200px] mx-auto">
                            <button type="button" onclick="addActivityRow('', this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-extrabold text-[10px] rounded border border-indigo-200 shadow-2xs transition whitespace-nowrap text-center" title="Add another consecutive Activity">
                                + Activity
                            </button>
                            <button type="button" onclick="addSubactivityRow('', this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-amber-50 hover:bg-amber-100 text-amber-700 font-extrabold text-[10px] rounded border border-amber-200 shadow-2xs transition whitespace-nowrap text-center" title="Add a Sub-activity under this Activity">
                                + Sub-act
                            </button>
                            <button type="button" onclick="addIndicatorRow(null, this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-extrabold text-[10px] rounded border border-emerald-200 shadow-2xs transition whitespace-nowrap text-center" title="Add an Indicator Row under this Activity">
                                + Indicator
                            </button>
                            <button type="button" onclick="removeRow(this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-[10px] rounded border border-rose-200 shadow-2xs transition whitespace-nowrap text-center" title="Remove Activity Row">
                                ✕ Delete
                            </button>
                        </div>
                    </td>
                </tr>
            `;

            const newRow = insertRow(html, insertAfterRow);
            const input = newRow.querySelector('.activity-input');
            if (input) {
                autoResizeTextarea(input);
                setTimeout(() => autoResizeTextarea(input), 30);
                input.addEventListener('input', function() {
                    syncAllHierarchies();
                });
            }
            syncAllHierarchies();
        }

        // 3. SUB-ACTIVITY ROW: Dedicated structural row with NOTHING in Indicator & Target columns
        function addSubactivityRow(subActName = '', insertAfterRow = null, cellComment = '') {
            const rowId = 'subact_row_' + Date.now() + '_' + Math.random().toString(36).substr(2, 6);

            const html = `
                <tr class="subactivity-row bg-slate-50/50 border-b border-slate-200 select-none" id="${rowId}">
                    <!-- Col 1 & 2: Sub-activity Title (Bleeds across Key Indicators column with full auto-wrapping) -->
                    <td colspan="2" class="p-1 px-2 border-r border-slate-200 border-l-4 border-l-amber-500 align-middle relative ${cellComment ? 'bg-rose-50/50' : ''}" ${cellComment ? `title="${escapeHtml(cellComment)}"` : ''}>
                        ${cellComment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <div class="relative w-full pl-6">
                            <textarea rows="1" class="subactivity-input sheet-cell-input sheet-cell-textarea text-xs font-semibold text-slate-700 px-2 py-1 placeholder:text-slate-400 placeholder:font-normal w-full"
                                placeholder="Type sub-activity or component title..." autocomplete="off"
                                oninput="autoResizeTextarea(this)">${escapeHtml(subActName)}</textarea>
                            ${cellComment ? `<div class="text-[10px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 mt-0.5 mx-1 font-semibold">💬 ${escapeHtml(cellComment)}</div>` : ''}
                        </div>
                    </td>
                    <!-- Col 3: Annual Target (Blank) -->
                    <td class="p-1 border-r border-slate-300 bg-amber-50/10"></td>
                    <!-- Q1 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-emerald-300 bg-emerald-50/40"></td>
                    <!-- Q2 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-sky-300 bg-sky-50/40"></td>
                    <!-- Q3 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-amber-300 bg-amber-50/40"></td>
                    <!-- Q4 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-purple-300 bg-purple-50/40"></td>
                    <!-- Balance (Blank) -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <!-- Col 22: Contextual Actions / Insert (Sticky Right) -->
                    <td class="sticky right-0 z-20 p-1 text-center bg-slate-50 align-middle shadow-[-4px_0_6px_-2px_rgba(0,0,0,0.08)] border-l border-slate-200 min-w-[210px] w-[210px]">
                        <div class="grid grid-cols-2 gap-1 w-full max-w-[200px] mx-auto">
                            <button type="button" onclick="addSubactivityRow('', this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-amber-50 hover:bg-amber-100 text-amber-700 font-extrabold text-[10px] rounded border border-amber-200 shadow-2xs transition whitespace-nowrap text-center" title="Add another consecutive Sub-activity">
                                + Sub-act
                            </button>
                            <button type="button" onclick="addSubgroupRow('', this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-teal-50 hover:bg-teal-100 text-teal-700 font-extrabold text-[10px] rounded border border-teal-200 shadow-2xs transition whitespace-nowrap text-center" title="Add a Sub-group header (e.g. Beneficiaries) under this Sub-activity">
                                + Sub-grp
                            </button>
                            <button type="button" onclick="addIndicatorRow(null, this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-extrabold text-[10px] rounded border border-emerald-200 shadow-2xs transition whitespace-nowrap text-center" title="Add an Indicator Row under this Sub-activity">
                                + Indicator
                            </button>
                            <button type="button" onclick="removeRow(this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-[10px] rounded border border-rose-200 shadow-2xs transition whitespace-nowrap text-center" title="Remove Sub-activity Row">
                                ✕ Delete
                            </button>
                        </div>
                    </td>
                </tr>
            `;

            const newRow = insertRow(html, insertAfterRow);
            const input = newRow.querySelector('.subactivity-input');
            if (input) {
                autoResizeTextarea(input);
                setTimeout(() => autoResizeTextarea(input), 30);
                input.addEventListener('input', function() {
                    syncAllHierarchies();
                });
            }
            syncAllHierarchies();
        }

        // 3b. SUB-GROUP ROW: Optional sub-header inside a Sub-activity (e.g. Beneficiaries -> Group)
        function addSubgroupRow(subGroupName = '', insertAfterRow = null, cellComment = '') {
            const rowId = 'subgrp_row_' + Date.now() + '_' + Math.random().toString(36).substr(2, 6);

            const html = `
                <tr class="subgroup-row bg-teal-50/25 border-b border-teal-100/80 select-none" id="${rowId}">
                    <!-- Col 1 & 2: Sub-group Title -->
                    <td colspan="2" class="p-1 px-2 border-r border-slate-200 border-l-4 border-l-teal-500 align-middle relative ${cellComment ? 'bg-rose-50/50' : ''}" ${cellComment ? `title="${escapeHtml(cellComment)}"` : ''}>
                        ${cellComment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <div class="relative w-full pl-9">
                            <textarea rows="1" class="subgroup-input sheet-cell-input sheet-cell-textarea text-xs font-bold text-teal-900 px-2 py-1 placeholder:text-slate-400 placeholder:font-normal w-full"
                                placeholder="Type sub-group header (e.g. Beneficiaries)..." autocomplete="off"
                                oninput="autoResizeTextarea(this)">${escapeHtml(subGroupName)}</textarea>
                            ${cellComment ? `<div class="text-[10px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 mt-0.5 mx-1 font-semibold">💬 ${escapeHtml(cellComment)}</div>` : ''}
                        </div>
                    </td>
                    <!-- Col 3: Annual Target (Blank) -->
                    <td class="p-1 border-r border-slate-300 bg-amber-50/10"></td>
                    <!-- Q1 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-emerald-300 bg-emerald-50/40"></td>
                    <!-- Q2 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-sky-300 bg-sky-50/40"></td>
                    <!-- Q3 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-amber-300 bg-amber-50/40"></td>
                    <!-- Q4 Months & Total -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <td class="p-1 border-r border-purple-300 bg-purple-50/40"></td>
                    <!-- Balance (Blank) -->
                    <td class="p-1 border-r border-slate-200 bg-slate-50/40"></td>
                    <!-- Col 22: Contextual Actions / Insert (Sticky Right) -->
                    <td class="sticky right-0 z-20 p-1 text-center bg-slate-50 align-middle shadow-[-4px_0_6px_-2px_rgba(0,0,0,0.08)] border-l border-slate-200 min-w-[210px] w-[210px]">
                        <div class="grid grid-cols-2 gap-1 w-full max-w-[200px] mx-auto">
                            <button type="button" onclick="addSubgroupRow('', this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-teal-50 hover:bg-teal-100 text-teal-700 font-extrabold text-[10px] rounded border border-teal-200 shadow-2xs transition whitespace-nowrap text-center" title="Add another Sub-group header">
                                + Sub-grp
                            </button>
                            <button type="button" onclick="addSubactivityRow('', this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-amber-50 hover:bg-amber-100 text-amber-700 font-extrabold text-[10px] rounded border border-amber-200 shadow-2xs transition whitespace-nowrap text-center" title="Add a new Sub-activity after this Sub-group">
                                + Sub-act
                            </button>
                            <button type="button" onclick="addIndicatorRow(null, this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-extrabold text-[10px] rounded border border-emerald-200 shadow-2xs transition whitespace-nowrap text-center" title="Add an Indicator Row under this Sub-group">
                                + Indicator
                            </button>
                            <button type="button" onclick="removeRow(this.closest('tr'))"
                                class="px-1.5 py-0.5 bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-[10px] rounded border border-rose-200 shadow-2xs transition whitespace-nowrap text-center" title="Remove Sub-group Row">
                                ✕ Delete
                            </button>
                        </div>
                    </td>
                </tr>
            `;

            const newRow = insertRow(html, insertAfterRow);
            const input = newRow.querySelector('.subgroup-input');
            if (input) {
                autoResizeTextarea(input);
                setTimeout(() => autoResizeTextarea(input), 30);
                input.addEventListener('input', function() {
                    syncAllHierarchies();
                });
            }
            syncAllHierarchies();
        }

        // 4. INDICATOR ROW: Sleek In-Cell Spreadsheet Row with Direct Cell Inputs & No Redundant Labels
        function addIndicatorRow(planData = null, insertAfterRow = null) {
            const idx = totalRows++;

            // Resolve values dynamically from planData or DOM context
            let papId = planData ? planData.pap_id : '';
            let programName = planData ? (planData.program_name || (planData.pap ? (planData.pap.category || planData.pap
                .name) : '')) : '';
            let activity = planData ? (planData.activity || (planData.performance_indicator ? planData.performance_indicator
                .activity : '')) : '';
            let subProgram = planData ? (planData.sub_program || (planData.performance_indicator ? planData
                .performance_indicator.sub_program : '')) : '';
            let subGroup = planData ? (planData.sub_group || (planData.performance_indicator ? planData
                .performance_indicator.sub_group : '')) : '';
            let subActivity = planData ? (planData.sub_activity || (planData.performance_indicator ? planData
                .performance_indicator.sub_activity : '')) : '';
            let indicatorId = planData ? planData.performance_indicator_id : '';
            let indicatorName = planData ? (planData.indicator_name || (planData.performance_indicator ? planData
                .performance_indicator.name : '')) : '';
            let indicatorCode = planData ? (planData.indicator_code || (planData.performance_indicator ? planData
                .performance_indicator.code : '')) : '';
            let annualTarget = planData ? parseFloat(planData.annual_target || 0) : 0;
            let planId = planData ? (planData.id || '') : '';

            const m = [];
            for (let i = 1; i <= 12; i++) {
                m[i] = planData ? parseFloat(planData[`m${i}_target`] || 0) : 0;
            }

            const detectedMaintained = annualTarget > 0 && m.slice(1).every(val => Math.abs(val - annualTarget) < 0.01);
            const targetMode = (planData && (planData.target_mode === 'maintained' || detectedMaintained)) ?
                'maintained' :
                'cumulative';

            const cellComments = {};
            if (planData && Array.isArray(planData.comments)) {
                planData.comments.forEach(c => {
                    if (c && c.cell_key) cellComments[c.cell_key] = c.comment || '';
                });
            }
            const indComment = cellComments.indicator || '';
            const annualComment = cellComments.annual_target || '';
            const q1Comment = cellComments.q1_target || '';
            const q2Comment = cellComments.q2_target || '';
            const q3Comment = cellComments.q3_target || '';
            const q4Comment = cellComments.q4_target || '';

            const html = `
                <tr class="data-row hover:bg-slate-50/90 transition border-b border-slate-200" id="row_${idx}" data-index="${idx}" data-plan-id="${planId}">
                    <!-- Col 1: Specific Process Step / Task Breakdown -->
                    <td class="p-1 border-r border-slate-200 align-middle min-w-[320px] max-w-[400px] w-[350px]">
                        <div class="w-full pl-10 pr-1 py-0.5">
                            <textarea rows="1" name="plans[${idx}][sub_activity]" id="sub_activity_${idx}"
                                placeholder="Specific task or process step (optional)..."
                                class="sheet-cell-input sheet-cell-textarea text-xs font-medium text-slate-800 px-2 py-1 placeholder:text-slate-400 w-full"
                                oninput="autoResizeTextarea(this)">${escapeHtml(subActivity)}</textarea>
                            <input type="hidden" name="plans[${idx}][pap_id]" id="pap_id_${idx}" value="${papId}">
                            <input type="hidden" name="plans[${idx}][program_name]" id="program_name_${idx}" value="${escapeHtml(programName)}">
                            <input type="hidden" name="plans[${idx}][activity]" id="activity_${idx}" value="${escapeHtml(activity)}">
                            <input type="hidden" name="plans[${idx}][sub_program]" id="sub_program_${idx}" value="${escapeHtml(subProgram)}">
                            <input type="hidden" name="plans[${idx}][sub_group]" id="sub_group_${idx}" value="${escapeHtml(subGroup)}">
                        </div>
                    </td>

                    <!-- Col 2: Key Indicators -->
                    <td class="p-1 border-r border-slate-200 align-middle min-w-[300px] max-w-[420px] w-[360px] relative ${indComment ? 'bg-rose-50/40' : ''}" ${indComment ? `title="${escapeHtml(indComment)}"` : ''}>
                        ${indComment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <div class="w-full py-0.5">
                            <textarea rows="1" name="plans[${idx}][indicator_name]" id="indicator_search_${idx}"
                                placeholder="Type Key Performance Indicator..."
                                autocomplete="off"
                                class="sheet-cell-input sheet-cell-textarea text-xs font-bold text-slate-900 px-2.5 py-1 placeholder:text-slate-400 w-full"
                                oninput="autoResizeTextarea(this)">${escapeHtml(indicatorName)}</textarea>
                            <input type="hidden" name="plans[${idx}][performance_indicator_id]" id="indicator_id_${idx}" value="${indicatorId}">
                            <input type="hidden" name="plans[${idx}][indicator_code]" id="indicator_code_${idx}" value="${escapeHtml(indicatorCode)}">
                            ${indComment ? `<div class="text-[10px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 mt-0.5 mx-1 font-semibold">💬 ${escapeHtml(indComment)}</div>` : ''}
                        </div>
                    </td>

                    <!-- Col 3: Annual Target -->
                    <td class="p-0 border-r border-slate-300 align-middle relative text-center min-w-[95px] w-[95px] ${annualComment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : 'bg-amber-50/30'}" ${annualComment ? `title="${escapeHtml(annualComment)}"` : ''}>
                        ${annualComment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <input type="number" step="0.01" min="0" name="plans[${idx}][annual_target]"
                            id="annual_${idx}" value="${annualTarget}" required
                            oninput="recalcRow(${idx})"
                            class="sheet-cell-input sheet-cell-input-amber sheet-number-input text-right pr-2 font-mono font-black text-slate-900 py-1.5 text-xs">
                    </td>

                    <!-- Q1 Months -->
                    ${[1, 2, 3].map((mo, mi) => {
                        const mc = cellComments[`m${mo}_target`] || '';
                        const br = mi === 2 ? 'border-slate-200' : 'border-slate-100';
                        return `<td class="p-0 border-r ${br} text-center align-middle relative min-w-[60px] w-[60px] ${mc ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : ''}" ${mc ? `title="💬 ${escapeHtml(mc)}"` : ''}>
                                                            ${mc ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                                                            <input type="number" step="0.01" min="0" name="plans[${idx}][m${mo}_target]" id="m${mo}_${idx}" value="${m[mo]}"
                                                                oninput="recalcRow(${idx})"
                                                                class="sheet-cell-input sheet-number-input text-center font-mono font-semibold text-slate-800 py-1.5 text-xs">
                                                        </td>`;
                    }).join('')}
                    <td class="p-0 border-r border-emerald-200 text-center align-middle relative min-w-[65px] w-[65px] ${q1Comment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : 'bg-emerald-50/70'}" ${q1Comment ? `title="💬 ${escapeHtml(q1Comment)}"` : ''}>
                        ${q1Comment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <span id="q1_badge_${idx}" class="font-mono font-extrabold text-xs text-emerald-950 block py-1.5">0.00</span>
                    </td>

                    <!-- Q2 Months -->
                    ${[4, 5, 6].map((mo, mi) => {
                        const mc = cellComments[`m${mo}_target`] || '';
                        const br = mi === 2 ? 'border-slate-200' : 'border-slate-100';
                        return `<td class="p-0 border-r ${br} text-center align-middle relative min-w-[60px] w-[60px] ${mc ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : ''}" ${mc ? `title="💬 ${escapeHtml(mc)}"` : ''}>
                                                            ${mc ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                                                            <input type="number" step="0.01" min="0" name="plans[${idx}][m${mo}_target]" id="m${mo}_${idx}" value="${m[mo]}"
                                                                oninput="recalcRow(${idx})"
                                                                class="sheet-cell-input sheet-number-input text-center font-mono font-semibold text-slate-800 py-1.5 text-xs">
                                                        </td>`;
                    }).join('')}
                    <td class="p-0 border-r border-sky-200 text-center align-middle relative min-w-[65px] w-[65px] ${q2Comment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : 'bg-sky-50/70'}" ${q2Comment ? `title="💬 ${escapeHtml(q2Comment)}"` : ''}>
                        ${q2Comment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <span id="q2_badge_${idx}" class="font-mono font-extrabold text-xs text-sky-950 block py-1.5">0.00</span>
                    </td>

                    <!-- Q3 Months -->
                    ${[7, 8, 9].map((mo, mi) => {
                        const mc = cellComments[`m${mo}_target`] || '';
                        const br = mi === 2 ? 'border-slate-200' : 'border-slate-100';
                        return `<td class="p-0 border-r ${br} text-center align-middle relative min-w-[60px] w-[60px] ${mc ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : ''}" ${mc ? `title="💬 ${escapeHtml(mc)}"` : ''}>
                                                            ${mc ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                                                            <input type="number" step="0.01" min="0" name="plans[${idx}][m${mo}_target]" id="m${mo}_${idx}" value="${m[mo]}"
                                                                oninput="recalcRow(${idx})"
                                                                class="sheet-cell-input sheet-number-input text-center font-mono font-semibold text-slate-800 py-1.5 text-xs">
                                                        </td>`;
                    }).join('')}
                    <td class="p-0 border-r border-amber-200 text-center align-middle relative min-w-[65px] w-[65px] ${q3Comment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : 'bg-amber-50/70'}" ${q3Comment ? `title="💬 ${escapeHtml(q3Comment)}"` : ''}>
                        ${q3Comment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <span id="q3_badge_${idx}" class="font-mono font-extrabold text-xs text-amber-950 block py-1.5">0.00</span>
                    </td>

                    <!-- Q4 Months -->
                    ${[10, 11, 12].map((mo, mi) => {
                        const mc = cellComments[`m${mo}_target`] || '';
                        const br = mi === 2 ? 'border-slate-200' : 'border-slate-100';
                        return `<td class="p-0 border-r ${br} text-center align-middle relative min-w-[60px] w-[60px] ${mc ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : ''}" ${mc ? `title="💬 ${escapeHtml(mc)}"` : ''}>
                                                            ${mc ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                                                            <input type="number" step="0.01" min="0" name="plans[${idx}][m${mo}_target]" id="m${mo}_${idx}" value="${m[mo]}"
                                                                oninput="recalcRow(${idx})"
                                                                class="sheet-cell-input sheet-number-input text-center font-mono font-semibold text-slate-800 py-1.5 text-xs">
                                                        </td>`;
                    }).join('')}
                    <td class="p-0 border-r border-purple-200 text-center align-middle relative min-w-[65px] w-[65px] ${q4Comment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : 'bg-purple-50/70'}" ${q4Comment ? `title="💬 ${escapeHtml(q4Comment)}"` : ''}>
                        ${q4Comment ? '<span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent pointer-events-none"></span>' : ''}
                        <span id="q4_badge_${idx}" class="font-mono font-extrabold text-xs text-purple-950 block py-1.5">0.00</span>
                    </td>

                    <!-- Balance Status & Mode Toggle -->
                    <td class="p-1 border-r border-slate-200 text-center align-middle min-w-[105px] w-[105px]">
                        <input type="hidden" name="plans[${idx}][target_mode]" id="target_mode_${idx}" value="${targetMode}">
                        <span id="balance_badge_${idx}" class="text-[10px] font-black px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 inline-block w-full text-center border border-slate-200">
                            0 / 0
                        </span>
                        <button type="button" id="mode_toggle_${idx}" onclick="toggleRowTargetMode(${idx})"
                            title="Switch between Cumulative (sum across months) and Recurring / Maintained (same status target every month/quarter)"
                            class="mt-1 w-full px-1.5 py-0.5 rounded text-[9px] font-extrabold border transition ${targetMode === 'maintained' ? 'bg-teal-50 text-teal-800 border-teal-300 hover:bg-teal-100' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'}">
                            ${targetMode === 'maintained' ? '∞ Recurring' : '∑ Cumulative'}
                        </button>
                    </td>
                    <!-- Presets & Actions (Sticky Right) -->
                    <td class="sticky right-0 z-10 p-1 text-center align-middle bg-white shadow-[-4px_0_6px_-2px_rgba(0,0,0,0.08)] border-l border-slate-200 min-w-[220px] w-[220px]">
                        <div class="space-y-1 w-full max-w-[210px] mx-auto">
                            <div class="grid grid-cols-3 gap-1">
                                <button type="button" onclick="distributeEvenly(${idx})"
                                    class="px-1 py-0.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-extrabold text-[10px] rounded border border-emerald-200 shadow-2xs transition whitespace-nowrap text-center" title="Cumulative: split Annual evenly across 12 months">
                                    ⚡Even
                                </button>
                                <button type="button" onclick="distributeQuarterly(${idx})"
                                    class="px-1 py-0.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-extrabold text-[10px] rounded border border-indigo-200 shadow-2xs transition whitespace-nowrap text-center" title="Cumulative: split Annual evenly across 4 quarters">
                                    ⚡Qtr
                                </button>
                                <button type="button" id="maint_btn_${idx}" onclick="distributeMaintained(${idx})"
                                    class="px-1 py-0.5 font-extrabold text-[10px] rounded border shadow-2xs transition whitespace-nowrap text-center ${targetMode === 'maintained' ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-300' : 'bg-teal-50 hover:bg-teal-100 text-teal-800 border-teal-200'}"
                                    title="${targetMode === 'maintained' ? 'Revert to Cumulative mode' : 'Recurring / Maintained: copy Annual target into every month &amp; quarter'}">
                                    ${targetMode === 'maintained' ? '↺ Cumul.' : '∞Maint'}
                                </button>
                            </div>
                            <div class="grid grid-cols-2 gap-1">
                            <!-- In-between Insert Dropdown -->
                            <div class="relative w-full text-left">
                                <button type="button" onclick="toggleRowInsertMenu(this)"
                                    class="w-full px-1.5 py-0.5 bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-800 font-extrabold text-[10px] rounded border border-slate-300 transition flex items-center justify-center gap-0.5 shadow-2xs whitespace-nowrap" title="Insert a new row directly below this row">
                                    <span>+ Insert</span>
                                    <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div class="row-insert-menu hidden absolute right-0 top-full mt-1 w-44 bg-white rounded-xl shadow-xl border border-slate-200 py-1 z-50 text-left text-xs font-bold divide-y divide-slate-100">
                                    <button type="button" onclick="addIndicatorRow(null, this.closest('tr')); closeAllInsertMenus();" class="w-full px-3 py-1.5 text-left text-emerald-800 hover:bg-emerald-50 flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                                        <span>+ Indicator Row</span>
                                    </button>
                                    <button type="button" onclick="addActivityRow('', this.closest('tr')); closeAllInsertMenus();" class="w-full px-3 py-1.5 text-left text-indigo-700 hover:bg-indigo-50 flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-indigo-600"></span>
                                        <span>+ Activity Header</span>
                                    </button>
                                    <button type="button" onclick="addSubactivityRow('', this.closest('tr')); closeAllInsertMenus();" class="w-full px-3 py-1.5 text-left text-amber-700 hover:bg-amber-50 flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-amber-600"></span>
                                        <span>+ Sub-activity Header</span>
                                    </button>
                                    <button type="button" onclick="addSubgroupRow('', this.closest('tr')); closeAllInsertMenus();" class="w-full px-3 py-1.5 text-left text-teal-700 hover:bg-teal-50 flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-teal-600"></span>
                                        <span>+ Sub-group Header</span>
                                    </button>
                                    <button type="button" onclick="addProgramRow('', '', this.closest('tr')); closeAllInsertMenus();" class="w-full px-3 py-1.5 text-left text-purple-700 hover:bg-purple-50 flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-purple-600"></span>
                                        <span>+ Program / PAP</span>
                                    </button>
                                </div>
                            </div>
                            <button type="button" onclick="removeSpreadsheetRow(${idx})"
                                class="px-1.5 py-0.5 bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-[10px] rounded border border-rose-200 shadow-2xs transition whitespace-nowrap text-center" title="Delete this row">
                                ✕ Delete
                            </button>
                            </div>
                        </div>
                    </td>
                </tr>
            `;
            const newRow = insertRow(html, insertAfterRow);
            const subActEl = document.getElementById(`sub_activity_${idx}`);
            const indSearchEl = document.getElementById(`indicator_search_${idx}`);
            if (subActEl) autoResizeTextarea(subActEl);
            if (indSearchEl) autoResizeTextarea(indSearchEl);
            setTimeout(() => {
                if (subActEl) autoResizeTextarea(subActEl);
                if (indSearchEl) autoResizeTextarea(indSearchEl);
            }, 30);

            const indIdHidden = document.getElementById(`indicator_id_${idx}`);
            const indCodeHidden = document.getElementById(`indicator_code_${idx}`);
            if (indSearchEl && indIdHidden) {
                indSearchEl.addEventListener('input', function() {
                    indIdHidden.value = '';
                    if (indCodeHidden) indCodeHidden.value = '';
                    syncAllHierarchies();
                });
            }
            syncAllHierarchies();
            recalcRow(idx);
            updateSummaryCounters();
        }

        function setRowTargetMode(idx, mode) {
            const input = document.getElementById(`target_mode_${idx}`);
            const btn = document.getElementById(`mode_toggle_${idx}`);
            const maintBtn = document.getElementById(`maint_btn_${idx}`);
            if (input) input.value = mode;
            if (btn) {
                if (mode === 'maintained') {
                    btn.className =
                        'mt-1 w-full px-1.5 py-0.5 rounded text-[9px] font-extrabold border transition bg-teal-50 text-teal-800 border-teal-300 hover:bg-teal-100';
                    btn.innerText = '∞ Recurring';
                } else {
                    btn.className =
                        'mt-1 w-full px-1.5 py-0.5 rounded text-[9px] font-extrabold border transition bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100';
                    btn.innerText = '∑ Cumulative';
                }
            }
            if (maintBtn) {
                if (mode === 'maintained') {
                    maintBtn.className =
                        'px-1 py-0.5 font-extrabold text-[10px] rounded border shadow-2xs transition whitespace-nowrap text-center bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-300';
                    maintBtn.innerText = '↺ Cumul.';
                    maintBtn.title = 'Undo Maintained & switch back to Cumulative mode';
                } else {
                    maintBtn.className =
                        'px-1 py-0.5 font-extrabold text-[10px] rounded border shadow-2xs transition whitespace-nowrap text-center bg-teal-50 hover:bg-teal-100 text-teal-800 border-teal-200';
                    maintBtn.innerText = '∞Maint';
                    maintBtn.title = 'Recurring / Maintained: copy Annual target into every month & quarter';
                }
            }
        }

        function revertMaintainedToCumulative(idx) {
            const row = document.getElementById(`row_${idx}`);
            const rawPrev = row?.dataset.prevMonths;
            if (rawPrev) {
                try {
                    const prev = JSON.parse(rawPrev);
                    for (let i = 1; i <= 12; i++) {
                        const input = document.getElementById(`m${i}_${idx}`);
                        if (input && prev[i] !== undefined) {
                            input.value = prev[i];
                        }
                    }
                } catch (e) {}
                delete row.dataset.prevMonths;
            } else {
                const annual = parseFloat(document.getElementById('annual_' + idx)?.value) || 0;
                const months = [];
                for (let i = 1; i <= 12; i++) {
                    months.push(parseFloat(document.getElementById(`m${i}_${idx}`)?.value) || 0);
                }
                const looksAutoFilled = annual > 0 && months.every(v => Math.abs(v - annual) < 0.01);
                if (looksAutoFilled) {
                    for (let i = 1; i <= 12; i++) {
                        const input = document.getElementById(`m${i}_${idx}`);
                        if (input) input.value = '0';
                    }
                }
            }
            setRowTargetMode(idx, 'cumulative');
            recalcRow(idx);
        }

        function toggleRowTargetMode(idx) {
            const current = document.getElementById(`target_mode_${idx}`)?.value || 'cumulative';
            if (current === 'maintained') {
                revertMaintainedToCumulative(idx);
                markSheetDirty();
                return;
            }
            setRowTargetMode(idx, 'maintained');
            recalcRow(idx);
            markSheetDirty();
        }

        function recalcRow(idx) {
            const annual = parseFloat(document.getElementById('annual_' + idx)?.value) || 0;
            const targetMode = document.getElementById(`target_mode_${idx}`)?.value || 'cumulative';
            const m = [];
            for (let i = 1; i <= 12; i++) {
                m[i] = parseFloat(document.getElementById(`m${i}_${idx}`)?.value) || 0;
            }
            const q1 = targetMode === 'maintained' ? Math.max(m[1], m[2], m[3]) : (m[1] + m[2] + m[3]);
            const q2 = targetMode === 'maintained' ? Math.max(m[4], m[5], m[6]) : (m[4] + m[5] + m[6]);
            const q3 = targetMode === 'maintained' ? Math.max(m[7], m[8], m[9]) : (m[7] + m[8] + m[9]);
            const q4 = targetMode === 'maintained' ? Math.max(m[10], m[11], m[12]) : (m[10] + m[11] + m[12]);
            const total = m.slice(1).reduce((acc, v) => acc + v, 0);
            const bq1 = document.getElementById(`q1_badge_${idx}`);
            const bq2 = document.getElementById(`q2_badge_${idx}`);
            const bq3 = document.getElementById(`q3_badge_${idx}`);
            const bq4 = document.getElementById(`q4_badge_${idx}`);
            if (bq1) bq1.innerText = q1.toFixed(2);
            if (bq2) bq2.innerText = q2.toFixed(2);
            if (bq3) bq3.innerText = q3.toFixed(2);
            if (bq4) bq4.innerText = q4.toFixed(2);
            const balanceBadge = document.getElementById(`balance_badge_${idx}`);
            if (balanceBadge) {
                const variance = Math.round((total - annual) * 100) / 100;
                const months = m.slice(1);
                const maintainedValid = targetMode === 'maintained' &&
                    annual > 0 &&
                    months.some(val => Math.abs(val - annual) < 0.01) &&
                    months.every(val => Math.abs(val) < 0.01 || Math.abs(val - annual) < 0.01);

                if (maintainedValid) {
                    balanceBadge.className =
                        'text-[10px] font-black px-1.5 py-1 rounded bg-teal-100 text-teal-900 border border-teal-300 inline-block w-full text-center';
                    balanceBadge.innerText = `✓ Maintained (${annual.toFixed(0)})`;
                } else if (annual > 0 && targetMode === 'cumulative' && Math.abs(variance) < 0.01) {
                    balanceBadge.className =
                        'text-[10px] font-black px-1.5 py-1 rounded bg-emerald-100 text-emerald-800 border border-emerald-300 inline-block w-full text-center';
                    balanceBadge.innerText = `✓ ${total.toFixed(0)} / ${annual.toFixed(0)}`;
                } else if (annual === 0 && Math.abs(total) < 0.01) {
                    balanceBadge.className =
                        'text-[10px] font-black px-1.5 py-1 rounded bg-slate-100 text-slate-500 inline-block w-full text-center border border-slate-200';
                    balanceBadge.innerText = `0 / 0`;
                } else if (targetMode === 'maintained') {
                    balanceBadge.className =
                        'text-[10px] font-black px-1.5 py-1 rounded bg-amber-100 text-amber-900 border border-amber-300 inline-block w-full text-center';
                    balanceBadge.innerText = `⚠️ Set Months=${annual.toFixed(0)}`;
                } else {
                    balanceBadge.className =
                        'text-[10px] font-black px-1.5 py-1 rounded bg-amber-100 text-amber-900 border border-amber-300 inline-block w-full text-center';
                    balanceBadge.innerText =
                        `⚠️ ${total.toFixed(0)} / ${annual.toFixed(0)} (${variance > 0 ? '+' : ''}${variance.toFixed(0)})`;
                }
            }
            updateSummaryCounters();
        }

        function distributeEvenly(idx) {
            const annual = parseFloat(document.getElementById('annual_' + idx)?.value) || 0;
            if (annual <= 0) return;
            const row = document.getElementById(`row_${idx}`);
            if (row) delete row.dataset.prevMonths;
            setRowTargetMode(idx, 'cumulative');
            const base = Math.floor((annual / 12) * 100) / 100;
            const remainder = Math.round((annual - (base * 12)) * 100) / 100;
            for (let i = 1; i <= 12; i++) {
                const val = (i === 12) ? (base + remainder) : base;
                const input = document.getElementById(`m${i}_${idx}`);
                if (input) input.value = val.toFixed(2);
            }
            recalcRow(idx);
            markSheetDirty();
        }

        function distributeQuarterly(idx) {
            const annual = parseFloat(document.getElementById('annual_' + idx)?.value) || 0;
            if (annual <= 0) return;
            const row = document.getElementById(`row_${idx}`);
            if (row) delete row.dataset.prevMonths;
            setRowTargetMode(idx, 'cumulative');
            const base = Math.floor((annual / 4) * 100) / 100;
            const remainder = Math.round((annual - (base * 4)) * 100) / 100;
            for (let i = 1; i <= 12; i++) {
                const input = document.getElementById(`m${i}_${idx}`);
                if (input) input.value = '0.00';
            }
            document.getElementById(`m3_${idx}`).value = base.toFixed(2);
            document.getElementById(`m6_${idx}`).value = base.toFixed(2);
            document.getElementById(`m9_${idx}`).value = base.toFixed(2);
            document.getElementById(`m12_${idx}`).value = (base + remainder).toFixed(2);
            recalcRow(idx);
            markSheetDirty();
        }

        function distributeMaintained(idx) {
            const currentMode = document.getElementById(`target_mode_${idx}`)?.value || 'cumulative';
            if (currentMode === 'maintained') {
                revertMaintainedToCumulative(idx);
                return;
            }
            const annual = parseFloat(document.getElementById('annual_' + idx)?.value) || 0;
            if (annual <= 0) return;
            const row = document.getElementById(`row_${idx}`);
            if (row) {
                const prev = {};
                for (let i = 1; i <= 12; i++) {
                    prev[i] = document.getElementById(`m${i}_${idx}`)?.value ?? '0';
                }
                row.dataset.prevMonths = JSON.stringify(prev);
            }
            setRowTargetMode(idx, 'maintained');
            for (let i = 1; i <= 12; i++) {
                const input = document.getElementById(`m${i}_${idx}`);
                if (input) input.value = annual.toFixed(2);
            }
            recalcRow(idx);
            markSheetDirty();
        }
        async function removeSpreadsheetRow(idx) {
            const row = document.getElementById(`row_${idx}`);
            if (!row) return;
            const planId = row.getAttribute('data-plan-id');
            if (planId) {
                const confirmed = await appConfirm({
                    title: 'Delete Target Row',
                    message: 'Are you sure you want to permanently delete this target row from your BED-2 draft?',
                    confirmLabel: 'Delete Row',
                    tone: 'rose',
                });
                if (!confirmed) {
                    return;
                }
                fetch(`{{ url('bed2-plans') }}/${planId}`, {
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            row.remove();
                            syncAllHierarchies();
                            updateSummaryCounters();
                            markSheetDirty();
                        } else {
                            appAlert(data.error || 'Failed to delete row.', 'Delete Failed', 'rose');
                        }
                    })
                    .catch(err => {
                        appAlert('Error deleting row: ' + err.message, 'Error', 'rose');
                    });
            } else {
                row.remove();
                syncAllHierarchies();
                updateSummaryCounters();
                markSheetDirty();
            }
        }

        function updateSummaryCounters() {
            const rows = document.querySelectorAll('.data-row');
            let configuredCount = 0;
            rows.forEach(r => {
                const idx = r.getAttribute('data-index');
                const annual = parseFloat(document.getElementById('annual_' + idx)?.value) || 0;
                if (annual > 0) configuredCount++;
            });
            const summaryEl = document.getElementById('matrixSummaryBadge');
            if (summaryEl) summaryEl.innerText = `${rows.length} Commitments (${configuredCount} with Targets)`;
        }

        function openCsvImportModal() {
            const modal = document.getElementById('csvImportModal');
            const feedback = document.getElementById('csvImportFeedback');
            if (feedback) {
                feedback.className = 'hidden p-3 rounded-xl text-xs font-semibold';
                feedback.textContent = '';
            }
            if (modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }
        }

        function closeCsvImportModal() {
            const modal = document.getElementById('csvImportModal');
            if (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        }

        function resetSpreadsheetSheetPicker() {
            const wrap = document.getElementById('xlsxSheetSelectWrap');
            const select = document.getElementById('xlsxSheetSelect');
            const input = document.getElementById('xlsxSheetNameInput');
            if (select) {
                select.innerHTML = '';
                select.classList.add('hidden');
            }
            if (input) {
                input.value = '';
            }
            if (wrap) {
                wrap.classList.add('hidden');
            }
        }

        function onSpreadsheetImportFileChange(input) {
            const file = input?.files?.[0];
            const wrap = document.getElementById('xlsxSheetSelectWrap');
            const select = document.getElementById('xlsxSheetSelect');
            const nameInput = document.getElementById('xlsxSheetNameInput');
            if (select) {
                select.innerHTML = '';
                select.classList.add('hidden');
            }
            if (nameInput) {
                nameInput.value = '';
            }
            if (!wrap) return;
            const isXlsx = Boolean(file && file.name && file.name.toLowerCase().endsWith('.xlsx'));
            wrap.classList.toggle('hidden', !isXlsx);
        }

        function onSpreadsheetSheetSelectChange(select) {
            const nameInput = document.getElementById('xlsxSheetNameInput');
            if (nameInput && select) {
                nameInput.value = select.value || '';
            }
        }

        async function submitCsvImport() {
            const fileInput = document.getElementById('csvImportFile');
            const feedback = document.getElementById('csvImportFeedback');
            const submitBtn = document.getElementById('csvImportSubmitBtn');
            const sheetSelect = document.getElementById('xlsxSheetSelect');
            const sheetInput = document.getElementById('xlsxSheetNameInput');
            const modeEl = document.querySelector('input[name="csvImportMode"]:checked');
            const importMode = modeEl ? modeEl.value : 'replace';
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                if (feedback) {
                    feedback.className =
                        'p-3 rounded-xl text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200';
                    feedback.textContent = 'Please select an .xlsx, .csv, or .tsv file first.';
                }
                return;
            }
            const formData = new FormData();
            formData.append('file', fileInput.files[0]);
            const selectedSheet = (sheetSelect && !sheetSelect.classList.contains('hidden') && sheetSelect.value)
                ? sheetSelect.value.trim()
                : (sheetInput ? sheetInput.value.trim() : '');
            if (selectedSheet) {
                formData.append('sheet_name', selectedSheet);
            }
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Parsing Spreadsheet...';
            }
            try {
                const res = await fetch("{{ route('bed2-plans.import.parse') }}", {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: formData,
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    if (Array.isArray(data.available_sheets) && data.available_sheets.length > 1 && sheetSelect) {
                        const wrap = document.getElementById('xlsxSheetSelectWrap');
                        if (wrap) wrap.classList.remove('hidden');
                        sheetSelect.innerHTML = '';
                        const autoOpt = document.createElement('option');
                        autoOpt.value = '';
                        autoOpt.textContent = '-- Select a worksheet tab --';
                        sheetSelect.appendChild(autoOpt);
                        data.available_sheets.forEach((sheetName) => {
                            const opt = document.createElement('option');
                            opt.value = sheetName;
                            opt.textContent = sheetName;
                            sheetSelect.appendChild(opt);
                        });
                        sheetSelect.classList.remove('hidden');
                    }
                    throw new Error(data.message || 'Could not parse spreadsheet file.');
                }
                const tbody = document.getElementById('sheetTbody');
                if (importMode === 'replace' && tbody) {
                    tbody.innerHTML = '';
                }
                loadExistingPlansHierarchically(data.plans || []);
                syncAllHierarchies();
                updateSummaryCounters();
                resizeAllTextareas();
                markSheetDirty();

                closeCsvImportModal();
                fileInput.value = '';
                resetSpreadsheetSheetPicker();

                const summary = data.summary || {};
                const sheetNotice = data.sheet_name ? ` from sheet "${data.sheet_name}"` : '';
                await appAlert(
                    `Loaded ${summary.total_rows || 0} indicator row(s)${sheetNotice} (${summary.maintained_rows || 0} Recurring, ${summary.cumulative_rows || 0} Cumulative) using ${data.detected_format || 'Spreadsheet'}. Review the grid below and click "Save BED-2 Draft" when ready.`,
                    'Spreadsheet Loaded into Worksheet',
                    'emerald'
                );
            } catch (err) {
                if (feedback) {
                    feedback.className =
                        'p-3 rounded-xl text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200';
                    feedback.textContent = err.message || 'Failed to parse spreadsheet.';
                }
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Parse & Load into Worksheet';
                }
            }
        }

        function escapeHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }
    </script>
@endsection
