<!--index.blade.php BED-2 Target Plans (Compact & Sleek Professional)-->
@extends('layouts.app')
@section('title', 'BED-2 Physical Target Plans')

@section('content')
    <div class="space-y-3.5">
        @php
            /** @var \App\Models\User $user */
            $user = auth()->user();
            $isPmo = $user->can('bed2.manage_all_units') || $user->hasAnyRole(['superadmin', 'admin', 'evaluator']);
            $isEncoder = !$isPmo && ($user->hasRole('encoder') || $user->can('bed2.submit_head'));
            $isHead = !$isPmo && ($user->hasRole('ou-head') || $user->can('bed2.head_endorse'));
            $selectedOuId = request('operating_unit_id') ?: ($isPmo ? null : $user->operating_unit_id);
            $selectedOu = $selectedOuId ? $operatingUnits->firstWhere('id', $selectedOuId) : null;
            $activeFundSourceId = $selectedFundSourceId ?? (request('fund_source_id') ? (int) request('fund_source_id') : null);
            $selectedFundSource = ($activeFundSourceId && isset($fundSources)) ? $fundSources->firstWhere('id', $activeFundSourceId) : null;
            $currentStatus = request('status', '');
            $showOuColumn = ! $selectedOu;
            $tableColspan = $showOuColumn ? 19 : 18;
            $representativePlan = $plans->firstWhere('status', 'returned')
                ?? $plans->firstWhere('status', 'draft')
                ?? $plans->first();
            $canCommentOnCells = $isPmo || $isHead;
            $scopedCommentsCount = $allScopedCellCommentsCount ?? $plans->sum(fn ($p) => $p->comments->count());
            $hasIndexReviewComments = ($hasPendingHeadComments ?? false) || (bool) ($overallComment ?? null) || (bool) ($hasPendingReturnRemarks ?? false);
        @endphp

        <!-- 1. Compact Header & Action Controls -->
        <div class="flex flex-col xl:flex-row justify-between xl:items-center gap-3.5">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl font-black text-slate-900 tracking-tight">BED-2 Physical Target Plans</h2>
                    <span class="px-2 py-0.5 rounded-full text-[9.5px] font-black bg-emerald-100 text-emerald-800 uppercase tracking-wide border border-emerald-200/60">
                        FY {{ $year }}
                    </span>
                    @if ($selectedOu)
                        <span class="px-2 py-0.5 rounded-full text-[9.5px] font-bold bg-slate-100 text-slate-700 uppercase tracking-wide border border-slate-200 flex items-center gap-1">
                            <span>🏛️</span>
                            <span>{{ $selectedOu->name }} ({{ $selectedOu->code }})</span>
                        </span>
                    @endif
                    @if ($selectedFundSource)
                        <span class="px-2 py-0.5 rounded-full text-[9.5px] font-black bg-indigo-100 text-indigo-800 uppercase tracking-wide border border-indigo-200">
                            [{{ $selectedFundSource->code }}] {{ $selectedFundSource->name }}
                        </span>
                    @endif
                    @if ($selectedOu && $representativePlan)
                        <span class="px-2.5 py-0.5 rounded-full text-[9.5px] font-extrabold border uppercase tracking-wider {{ $representativePlan->statusBadgeClass() }}">
                            {{ $representativePlan->statusLabel() }}
                        </span>
                    @endif
                </div>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Annual physical performance commitments, milestone allocations, and baseline locks across bureau operating units.
                </p>
            </div>

            <!-- Contextual Workflow Action Buttons -->
            @php
                $canOpenWholeEditor = $user->can('bed2.create') || $user->hasAnyRole(['superadmin', 'admin', 'evaluator', 'encoder']);
                $hasWholeBedContent = $plans->isNotEmpty();
                $canEditWholeBed = $isPmo || $metrics['draft'] > 0 || $metrics['returned'] > 0;
                $showEditButton = $canOpenWholeEditor && ($canEditWholeBed || ! $hasWholeBedContent);

                $showEncoderSubmit = $isEncoder && ($metrics['draft'] > 0 || $metrics['returned'] > 0);
                $showHeadEndorse = $isHead && $metrics['pending_head'] > 0;
                $showHeadReturn = $isHead && ($metrics['pending_head'] > 0 || $metrics['returned'] > 0);
                $showPmoApprove = $isPmo && $selectedOuId && ($metrics['pending_pmo'] > 0 || $metrics['pending_head'] > 0);
                $showPmoReturn = $isPmo && $selectedOuId && ($metrics['pending_pmo'] > 0 || $metrics['pending_head'] > 0 || $metrics['returned'] > 0);
                $hasPrimarySignOffCta = $showEncoderSubmit || $showHeadEndorse || $showPmoApprove;
                $isEditLockedAfterReturn = ! $isEncoder
                    && $hasWholeBedContent
                    && $metrics['returned'] > 0
                    && $metrics['pending_pmo'] === 0
                    && $metrics['pending_head'] === 0
                    && $metrics['draft'] === 0;
                $hasWorkflowGroup = $showEditButton || $hasPrimarySignOffCta || $showHeadReturn || $showPmoReturn;
            @endphp
            <div class="flex flex-wrap items-center gap-2 shrink-0 self-start xl:self-auto">
                <!-- Group 1: Document Exports & Setup Utilities -->
                <div class="flex items-center gap-2">
                    @php
                        $exportOuParam = $selectedOuId ?: (($isPmo || $user->hasRole('higher-up')) ? 'all' : null);
                    @endphp
                    <div class="inline-flex rounded-xl shadow-2xs border border-slate-200 bg-white overflow-hidden text-xs">
                        <a href="{{ route('bed2-plans.export.print', array_filter(['year' => $year, 'operating_unit_id' => $exportOuParam, 'fund_source_id' => $activeFundSourceId, 'status' => $currentStatus ?: null])) }}"
                            target="_blank"
                            class="px-3 py-1.5 hover:bg-slate-50 text-slate-700 font-bold transition inline-flex items-center gap-1.5 border-r border-slate-200/80 whitespace-nowrap"
                            title="Print Official DBM BED Form No. 2">
                            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span>Print</span>
                        </a>
                        <a href="{{ route('bed2-plans.export.csv', array_filter(['year' => $year, 'operating_unit_id' => $exportOuParam, 'fund_source_id' => $activeFundSourceId, 'status' => $currentStatus ?: null])) }}"
                            class="px-3 py-1.5 hover:bg-slate-50 text-emerald-700 font-bold transition inline-flex items-center gap-1.5 border-r border-slate-200/80 whitespace-nowrap"
                            title="Download CSV">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>CSV</span>
                        </a>
                        <a href="{{ route('bed2-plans.export.xlsx', array_filter(['year' => $year, 'operating_unit_id' => $exportOuParam, 'fund_source_id' => $activeFundSourceId, 'status' => $currentStatus ?: null])) }}"
                            class="px-3 py-1.5 hover:bg-emerald-50 text-emerald-800 font-extrabold transition inline-flex items-center gap-1 whitespace-nowrap"
                            title="Download Formatted Excel (.xlsx)">
                            <span>Excel (.xlsx)</span>
                        </a>
                    </div>

                    @if ($showEditButton)
                        <a href="{{ route('bed2-plans.create', array_filter(['year' => $year, 'operating_unit_id' => $selectedOuId, 'fund_source_id' => $activeFundSourceId, 'import' => 1])) }}"
                            class="px-3 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-bold text-xs rounded-xl border border-indigo-200 shadow-2xs transition inline-flex items-center gap-1.5 whitespace-nowrap"
                            title="Import BED-2 rows from an Excel (.xlsx), CSV, or Google Sheets export">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                            </svg>
                            <span>Import Excel / CSV</span>
                        </a>
                    @endif

                    @if ($isPmo)
                        <button type="button" onclick="openRolloverModal()"
                            class="px-3 py-1.5 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl border border-slate-200 shadow-2xs transition inline-flex items-center gap-1.5 whitespace-nowrap"
                            title="Initialize indicators for FY {{ $year }} from previous year or active catalog">
                            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                            <span>Initialize</span>
                        </button>
                    @endif

                    <a href="{{ route('bed2-plans.amendments.index', array_filter(['year' => $year, 'operating_unit_id' => $selectedOuId])) }}"
                        class="px-3 py-1.5 bg-white hover:bg-indigo-50 text-slate-700 hover:text-indigo-800 font-bold text-xs rounded-xl border border-slate-200 shadow-2xs transition inline-flex items-center gap-1.5 whitespace-nowrap"
                        title="View mid-year BED-2 baseline amendments and v1 vs. v2 history">
                        <span>Amendments</span>
                        @if (($pendingAmendmentsCount ?? 0) > 0)
                            <span class="px-1.5 py-0.2 rounded-full text-[9.5px] font-black bg-amber-100 text-amber-800 border border-amber-200">
                                {{ $pendingAmendmentsCount }}
                            </span>
                        @endif
                    </a>
                </div>

                @if ($hasWorkflowGroup)
                    <span class="hidden sm:block w-px h-5 bg-slate-200 mx-0.5" aria-hidden="true"></span>

                    <!-- Group 2: Authoring, Revision & Sign-Off Actions -->
                    <div class="flex flex-wrap items-center gap-2">
                        <!-- Edit BED-2 / Create Draft -->
                        @if ($showEditButton)
                            @if ($isEditLockedAfterReturn)
                                <button type="button" id="btn-edit-bed2" disabled
                                    data-tooltip="Returned for revision. Waiting for the division encoder to revise and re-submit."
                                    class="px-3.5 py-1.5 font-extrabold text-xs rounded-xl bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed inline-flex items-center gap-1.5 whitespace-nowrap opacity-75">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                    <span>Edit BED-2</span>
                                </button>
                            @else
                                <a id="btn-edit-bed2" href="{{ route('bed2-plans.create', array_filter(['year' => $year, 'operating_unit_id' => $selectedOuId, 'fund_source_id' => $activeFundSourceId])) }}"
                                    class="px-3.5 py-1.5 font-extrabold text-xs rounded-xl transition inline-flex items-center gap-1.5 whitespace-nowrap {{ $hasPrimarySignOffCta ? 'bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 shadow-2xs' : 'bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs shadow-emerald-600/20' }}">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        @if ($hasWholeBedContent)
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        @else
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                        @endif
                                    </svg>
                                    <span>{{ $hasWholeBedContent ? 'Edit BED-2' : 'Create BED-2 Draft' }}</span>
                                </a>
                            @endif
                        @endif

                        <!-- Division Chief Return -->
                        @if ($showHeadReturn)
                            @php
                                $isAlreadyReturnedByHead = $metrics['pending_head'] === 0 && $metrics['returned'] > 0;
                            @endphp
                            @if ($isAlreadyReturnedByHead)
                                <button type="button" id="btn-head-return-index" disabled
                                    class="px-3.5 py-1.5 font-bold text-xs rounded-xl bg-slate-100 border border-slate-200 text-slate-400 cursor-not-allowed opacity-75 inline-flex items-center gap-1.5 whitespace-nowrap">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                                    </svg>
                                    <span>Returned to Encoder</span>
                                </button>
                            @else
                                <button type="button" id="btn-head-return-index" onclick="openReturnModal('{{ $user->operating_unit_id }}')"
                                    class="px-3.5 py-1.5 font-bold text-xs rounded-xl transition shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap bg-white border border-rose-200 text-rose-700 hover:bg-rose-50">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                                    </svg>
                                    <span>Return to Encoder</span>
                                </button>
                            @endif
                        @endif

                        <!-- PMO Return -->
                        @if ($showPmoReturn)
                            @php
                                $isAlreadyReturnedByPmo = $metrics['pending_pmo'] === 0 && $metrics['pending_head'] === 0 && $metrics['returned'] > 0;
                            @endphp
                            @if ($isAlreadyReturnedByPmo)
                                <button type="button" id="btn-pmo-return-index" disabled
                                    class="px-3.5 py-1.5 font-bold text-xs rounded-xl bg-slate-100 border border-slate-200 text-slate-400 cursor-not-allowed opacity-75 inline-flex items-center gap-1.5 whitespace-nowrap">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                                    </svg>
                                    <span>Returned to Encoder</span>
                                </button>
                            @else
                                <button type="button" id="btn-pmo-return-index" onclick="openReturnModal('{{ $selectedOuId }}')"
                                    class="px-3.5 py-1.5 font-bold text-xs rounded-xl transition shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap bg-white border border-rose-200 text-rose-700 hover:bg-rose-50">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                                    </svg>
                                    <span>Return</span>
                                </button>
                            @endif
                        @endif

                        <!-- Primary Sign-off: Encoder Submit -->
                        @if ($showEncoderSubmit)
                            <form method="POST" action="{{ route('bed2-plans.batch-submit-head') }}" class="inline"
                                data-confirm="Submit your FY {{ $year }} BED-2 to Division Chief for review?"
                                data-confirm-title="Submit BED-2 to Division Chief"
                                data-confirm-button="Submit BED-2"
                                data-confirm-tone="amber">
                                @csrf
                                <input type="hidden" name="year" value="{{ $year }}">
                                <input type="hidden" name="operating_unit_id" value="{{ $user->operating_unit_id }}">
                                @if ($activeFundSourceId)
                                    <input type="hidden" name="fund_source_id" value="{{ $activeFundSourceId }}">
                                @endif
                                <button type="submit"
                                    class="px-4 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-extrabold text-xs rounded-xl shadow-xs transition inline-flex items-center gap-1.5 whitespace-nowrap">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                                    </svg>
                                    <span>Submit BED-2 to Chief</span>
                                </button>
                            </form>
                        @endif

                        <!-- Primary Sign-off: Division Chief Batch Endorse -->
                        @if ($showHeadEndorse)
                            <form id="form-head-endorse-index" method="POST" action="{{ route('bed2-plans.batch-head-approve') }}" class="inline"
                                data-confirm="Endorse this FY {{ $year }} BED-2 to PMO for final validation?"
                                data-confirm-title="Endorse BED-2 to PMO"
                                data-confirm-button="Endorse BED-2"
                                data-confirm-tone="indigo">
                                @csrf
                                <input type="hidden" name="year" value="{{ $year }}">
                                <input type="hidden" name="operating_unit_id" value="{{ $user->operating_unit_id }}">
                                @if ($activeFundSourceId)
                                    <input type="hidden" name="fund_source_id" value="{{ $activeFundSourceId }}">
                                @endif
                                <button id="btn-head-endorse-index" type="submit"
                                    @if ($hasIndexReviewComments) disabled title="Review comments are present. Return the BED-2 for revision or clear all comments before endorsing to PMO." @endif
                                    class="px-4 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-xs rounded-xl shadow-xs transition inline-flex items-center gap-1.5 whitespace-nowrap disabled:opacity-40 disabled:cursor-not-allowed">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <span>Endorse BED-2 to PMO</span>
                                </button>
                            </form>
                        @endif

                        <!-- Primary Sign-off: PMO Lock & Approve -->
                        @if ($showPmoApprove)
                            <form id="form-pmo-lock-approve" method="POST" action="{{ route('bed2-plans.batch-pmo-approve') }}" class="inline"
                                data-confirm="Officially approve and lock annual baseline targets for {{ $selectedOu?->name }} (FY {{ $year }})?"
                                data-confirm-title="Approve & Lock BED-2"
                                data-confirm-button="Approve & Lock"
                                data-confirm-tone="emerald">
                                @csrf
                                <input type="hidden" name="year" value="{{ $year }}">
                                <input type="hidden" name="operating_unit_id" value="{{ $selectedOuId }}">
                                @if ($activeFundSourceId)
                                    <input type="hidden" name="fund_source_id" value="{{ $activeFundSourceId }}">
                                @endif
                                <button id="btn-pmo-lock-approve" type="submit"
                                    @if ($hasIndexReviewComments) disabled title="Review comments are present. Clear all comments or return the BED-2 for revision before approving." @endif
                                    class="px-4 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs rounded-xl shadow-xs shadow-emerald-600/20 transition inline-flex items-center gap-1.5 whitespace-nowrap disabled:opacity-40 disabled:cursor-not-allowed">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                    </svg>
                                    <span>Lock &amp; Approve</span>
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <!-- 2. Sleek Compact KPI Toolbar Strip -->
        <div class="flex items-center gap-2 flex-wrap">
            <!-- Year Selector -->
            <div class="inline-flex items-center p-0.5 rounded-xl bg-slate-100 border border-slate-200/80 shadow-2xs">
                <span class="px-2.5 text-[9.5px] font-black text-slate-400 uppercase tracking-wider">FY:</span>
                @foreach ($availableYears as $y)
                    <a href="{{ request()->fullUrlWithQuery(['year' => $y]) }}"
                        class="px-2.5 py-1 rounded-lg text-xs font-extrabold transition {{ $year === $y ? 'bg-white text-emerald-800 shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                        {{ $y }}
                    </a>
                @endforeach
            </div>

            <!-- Compact Clickable KPI Cards -->
            <div class="flex items-center gap-2 flex-wrap flex-1">
                <!-- All / Total -->
                <a href="{{ request()->fullUrlWithQuery(['status' => '']) }}"
                    class="px-3 py-1.5 rounded-xl border transition flex items-center gap-2 group {{ empty($currentStatus) ? 'bg-white border-emerald-500 ring-2 ring-emerald-500/20 shadow-2xs' : 'bg-white border-slate-200/80 hover:border-slate-300' }}">
                    <span class="w-2 h-2 rounded-full bg-slate-400 group-hover:bg-slate-600"></span>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Total</span>
                    <span class="text-xs font-black text-slate-900 font-mono">{{ $metrics['total'] }}</span>
                </a>

                <!-- Approved & Locked -->
                <a href="{{ request()->fullUrlWithQuery(['status' => 'approved']) }}"
                    class="px-3 py-1.5 rounded-xl border transition flex items-center gap-2 group {{ $currentStatus === 'approved' ? 'bg-emerald-50/70 border-emerald-500 ring-2 ring-emerald-500/20 shadow-2xs' : 'bg-white border-slate-200/80 hover:border-emerald-200' }}">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-800">Approved</span>
                    <span class="text-xs font-black text-emerald-800 font-mono">{{ $metrics['approved'] }}</span>
                </a>

                <!-- Pending PMO Review -->
                <a href="{{ request()->fullUrlWithQuery(['status' => 'head_approved']) }}"
                    class="px-3 py-1.5 rounded-xl border transition flex items-center gap-2 group {{ $currentStatus === 'head_approved' ? 'bg-indigo-50/70 border-indigo-500 ring-2 ring-indigo-500/20 shadow-2xs' : 'bg-white border-slate-200/80 hover:border-indigo-200' }}">
                    <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-800">In Validation</span>
                    <span class="text-xs font-black text-indigo-800 font-mono">{{ $metrics['pending_pmo'] }}</span>
                </a>

                <!-- Pending Division Chief Review -->
                <a href="{{ request()->fullUrlWithQuery(['status' => 'submitted_to_head']) }}"
                    class="px-3 py-1.5 rounded-xl border transition flex items-center gap-2 group {{ $currentStatus === 'submitted_to_head' ? 'bg-amber-50/70 border-amber-500 ring-2 ring-amber-500/20 shadow-2xs' : 'bg-white border-slate-200/80 hover:border-amber-200' }}">
                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-amber-800">For Chief</span>
                    <span class="text-xs font-black text-amber-800 font-mono">{{ $metrics['pending_head'] }}</span>
                </a>

                <!-- Draft Plans -->
                <a href="{{ request()->fullUrlWithQuery(['status' => 'draft']) }}"
                    class="px-3 py-1.5 rounded-xl border transition flex items-center gap-2 group {{ $currentStatus === 'draft' ? 'bg-sky-50/70 border-sky-500 ring-2 ring-sky-500/20 shadow-2xs' : 'bg-white border-slate-200/80 hover:border-sky-200' }}">
                    <span class="w-2 h-2 rounded-full bg-sky-500"></span>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Drafts</span>
                    <span class="text-xs font-black text-slate-800 font-mono">{{ $metrics['draft'] }}</span>
                </a>

                <!-- Needs Revision -->
                @if ($metrics['returned'] > 0)
                    <a href="{{ request()->fullUrlWithQuery(['status' => 'returned']) }}"
                        class="px-3 py-1.5 rounded-xl border transition flex items-center gap-2 group {{ $currentStatus === 'returned' ? 'bg-rose-50/80 border-rose-500 ring-2 ring-rose-500/20 shadow-2xs' : 'bg-white border-rose-200 hover:border-rose-300' }}">
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-rose-700">Needs Revision</span>
                        <span class="text-xs font-black text-rose-700 font-mono">{{ $metrics['returned'] }}</span>
                    </a>
                @endif
            </div>
        </div>

        @if (! $activeFundSourceId && ($scopedDistinctFundSourceCount ?? 0) > 1 && ($hasPrimarySignOffCta || $showHeadReturn || $showPmoReturn))
            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200/90 text-amber-900 text-xs flex items-center gap-2.5 shadow-2xs">
                <span class="text-sm shrink-0">⚠️</span>
                <p class="font-semibold">
                    <strong>Multiple Funding Sources Active ({{ $scopedDistinctFundSourceCount }}):</strong>
                    Filter by a specific Funding Source below before submitting, endorsing, approving, or returning a BED-2.
                </p>
            </div>
        @endif

        <!-- 3. Sleek Compact Filter Bar -->
        <div class="bg-white p-3 rounded-xl border border-slate-200/80 shadow-2xs">
            <form method="GET" action="{{ route('bed2-plans.index') }}"
                class="grid grid-cols-1 md:grid-cols-12 gap-2 text-xs">
                <input type="hidden" name="year" value="{{ $year }}">
                @if ($currentStatus)
                    <input type="hidden" name="status" value="{{ $currentStatus }}">
                @endif

                <!-- Search Input -->
                <div class="{{ $isPmo ? 'md:col-span-3' : 'md:col-span-4' }} relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input type="text" name="search" value="{{ request('search') }}"
                        placeholder="Search indicator, task, or code..."
                        class="w-full pl-8 pr-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition font-medium text-xs">
                </div>

                <!-- Operating Unit Filter (if PMO) -->
                @if ($isPmo)
                    <div class="md:col-span-3">
                        <select name="operating_unit_id" onchange="this.form.submit()"
                            class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition font-medium text-xs text-slate-700">
                            <option value="">🏢 All Operating Units</option>
                            @foreach ($operatingUnits as $ou)
                                <option value="{{ $ou->id }}" {{ request('operating_unit_id') == $ou->id ? 'selected' : '' }}>
                                    {{ $ou->name }} ({{ $ou->code }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <!-- Funding Source Filter -->
                <div class="{{ $isPmo ? 'md:col-span-2' : 'md:col-span-3' }}">
                    <select name="fund_source_id" onchange="this.form.submit()"
                        class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition font-medium text-xs text-slate-700">
                        <option value="">💳 All Funding Sources</option>
                        @foreach ($fundSources as $fs)
                            <option value="{{ $fs->id }}" {{ (string) $activeFundSourceId === (string) $fs->id ? 'selected' : '' }}>
                                [{{ $fs->code }}] {{ Str::limit($fs->name, 26) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Program / PAP Filter -->
                <div class="{{ $isPmo ? 'md:col-span-2' : 'md:col-span-3' }}">
                    <select name="pap_id"
                        class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition font-medium text-xs text-slate-700">
                        <option value="">All Programs / PAPs</option>
                        @foreach ($paps as $p)
                            <option value="{{ $p->id }}" {{ request('pap_id') == $p->id ? 'selected' : '' }}>
                                {{ $p->code }} - {{ Str::limit($p->name, 35) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Actions -->
                <div class="md:col-span-2 flex gap-1.5">
                    <button type="submit"
                        class="flex-1 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-lg shadow-2xs transition flex items-center justify-center gap-1 text-xs">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                        <span>Filter</span>
                    </button>
                    <a href="{{ route('bed2-plans.index', ['year' => $year]) }}"
                        class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-lg border border-slate-200 font-bold text-center transition text-xs"
                        title="Clear filters">
                        Reset
                    </a>
                </div>
            </form>
        </div>

        @if ($canCommentOnCells && $plans->isNotEmpty())
            @if ($selectedOuId)
                <div id="index-endorsement-comments-lock-banner"
                    class="{{ $hasIndexReviewComments ? '' : 'hidden' }} p-3.5 rounded-xl bg-rose-50 border border-rose-200/80 text-rose-900 text-xs flex items-center gap-2.5 shadow-2xs">
                    <span class="text-sm shrink-0">💬</span>
                    <p id="index-endorsement-comments-lock-message" class="font-semibold">
                        <strong>Approval / Endorsement Locked:</strong> Review comments are attached to this BED-2. It cannot be approved or endorsed while comments exist&mdash;please return it for revision or clear all comments first.
                    </p>
                </div>

                <!-- Overall Draft Comment Panel -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-2xs space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-700 flex items-center justify-center text-xs shrink-0">📝</span>
                            <div>
                                <h3 class="text-xs font-extrabold text-slate-900">Overall Review Comment for {{ $selectedOu?->code ?? 'Unit' }} FY {{ $year }} BED-2</h3>
                                <p class="text-[10.5px] text-slate-400">Attach a unit-wide review note or revision instruction visible to encoders and division reviewers.</p>
                            </div>
                        </div>
                        <span id="index-overall-comment-saved-badge"
                            class="{{ ($overallComment || ($hasPendingReturnRemarks ?? false)) ? '' : 'hidden' }} px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            @if ($overallComment)
                                Saved{{ $overallComment->updated_at ? ' • ' . $overallComment->updated_at->format('M d, g:i A') : '' }}
                            @elseif ($hasPendingReturnRemarks ?? false)
                                Active Return Note
                            @endif
                        </span>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-start gap-2">
                        <textarea id="index-overall-draft-comment-input" rows="2"
                            placeholder="Write an overall review note for {{ $selectedOu?->name ?? 'this operating unit' }} (FY {{ $year }})..."
                            class="flex-1 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 transition">{{ $overallComment?->comment ?? ($pendingReturnRemarkText ?? '') }}</textarea>
                        <div class="flex sm:flex-col items-center sm:items-stretch gap-1.5 shrink-0">
                            <button type="button" id="index-btn-save-overall-comment" onclick="saveIndexOverallComment()"
                                class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-emerald-600 text-white font-extrabold text-xs transition shadow-2xs whitespace-nowrap">
                                Save Overall Comment
                            </button>
                            <button type="button" id="index-btn-delete-overall-comment" onclick="deleteIndexOverallComment()"
                                class="{{ ($overallComment || ($hasPendingReturnRemarks ?? false)) ? '' : 'hidden' }} px-3 py-1.5 rounded-xl bg-white border border-rose-200 hover:bg-rose-50 text-rose-600 font-bold text-[11px] transition whitespace-nowrap">
                                Clear Overall
                            </button>
                        </div>
                    </div>
                    <p id="index-overall-comment-feedback" class="hidden text-[11px] font-semibold"></p>
                </div>
            @endif

            <!-- Cell Comment Hint Bar -->
            <div class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200/80 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                <div class="flex items-center gap-2 text-slate-600 font-medium">
                    <span>💬</span>
                    <span>Click any <strong>Program</strong>, <strong>Activity</strong>, <strong>Sub-activity</strong>, <strong>Sub-group</strong>, <strong>Key Indicator</strong>, <strong>Annual Target</strong>, <strong>Monthly (Jan–Dec)</strong>, or <strong>Quarterly (Q1–Q4)</strong> cell to add or edit a review comment.</span>
                </div>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black border {{ $scopedCommentsCount > 0 ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-white text-slate-500 border-slate-200' }}" id="index-total-cell-comments-pill">
                    <span>💬</span>
                    <span id="index-total-cell-comments">{{ $scopedCommentsCount }}</span>
                    <span>Cell Comment(s)</span>
                </span>
            </div>
        @endif

        <!-- 4. Compact & Sleek BED-2 Plans Matrix Table -->
        <div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto sheet-scroll-container">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider font-extrabold text-[10px] select-none">
                        <tr class="border-b border-slate-200">
                            @if ($showOuColumn)
                                <th rowspan="2" class="py-2 px-3 border-r border-slate-200 min-w-[90px] w-[90px] align-middle">Operating Unit</th>
                            @endif
                            <th rowspan="2" class="py-2 px-3 border-r border-slate-200 min-w-[340px] align-middle">PAP &amp; Performance Indicator</th>
                            <th rowspan="2" class="py-2 px-3 text-right border-r border-slate-300 min-w-[105px] w-[105px] bg-amber-50/40 text-amber-950 align-middle">Annual Target</th>
                            @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                <th colspan="4" class="py-1 px-2 text-center tracking-wide font-extrabold text-[10px] {{ $qp['head_bg'] }}">
                                    {{ $qp['label'] }}
                                </th>
                            @endforeach
                        </tr>
                        <tr class="bg-slate-50 text-[9.5px] font-black border-b border-slate-200">
                            @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                @foreach ($qp['months'] as $month)
                                    <th class="py-1 px-1.5 text-center min-w-[54px] w-[54px] {{ $qp['month_head_bg'] }}">{{ $month['short'] }}</th>
                                @endforeach
                                <th class="py-1 px-2 text-center min-w-[60px] w-[60px] {{ $qp['quarter_head_bg'] }}">{{ $qp['quarter_short'] }}</th>
                            @endforeach
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-100">
                        @php
                            $currentFundGroupKey = null;
                            $currentCategory = null;
                            $currentActivity = null;
                            $currentSubProgram = null;
                            $currentSubGroup = null;
                        @endphp

                        @forelse ($plans as $plan)
                            @php
                                $planFundGroupKey = ($showOuColumn ? $plan->operating_unit_id : 'ou').':'.($plan->fund_source_id ?? '0');
                                if ($currentFundGroupKey !== $planFundGroupKey) {
                                    $currentFundGroupKey = $planFundGroupKey;
                                    $currentCategory = null;
                                    $currentActivity = null;
                                    $currentSubProgram = null;
                                    $currentSubGroup = null;
                                }
                                $pap = $plan->pap;
                                $categoryTitle = !empty(trim($pap?->category ?? ''))
                                    ? strtoupper(trim($pap->category))
                                    : (!empty(trim($pap?->name ?? '')) ? strtoupper(trim($pap->name)) : 'OPERATIONS');

                                $activity = trim($plan->activity ?? $plan->performanceIndicator?->activity ?? '');
                                $subProgram = trim($plan->sub_program ?? $plan->performanceIndicator?->sub_program ?? '');
                                $subGroup = trim($plan->sub_group ?? $plan->performanceIndicator?->sub_group ?? '');
                                $subActivity = trim($plan->sub_activity ?? $plan->performanceIndicator?->sub_activity ?? '');
                                $indicatorFullName = $plan->performanceIndicator?->name ?? 'Indicator';
                                $displayName = $indicatorFullName;

                                if (empty($activity) && empty($subProgram) && str_contains($indicatorFullName, ':')) {
                                    [$prefix, $rest] = explode(':', $indicatorFullName, 2);
                                    $activity = trim($prefix);
                                    $displayName = trim($rest);
                                }

                                $planCellComments = $plan->commentsByCell();
                                $programCellComment = $planCellComments->get('program');
                                $activityCellComment = $planCellComments->get('activity');
                                $subActivityCellComment = $planCellComments->get('sub_activity');
                                $subGroupCellComment = $planCellComments->get('sub_group');
                                $indCellComment = $planCellComments->get('indicator');
                                $annualCellComment = $planCellComments->get('annual_target');
                                $q1CellComment = $planCellComments->get('q1_target');
                                $q2CellComment = $planCellComments->get('q2_target');
                                $q3CellComment = $planCellComments->get('q3_target');
                                $q4CellComment = $planCellComments->get('q4_target');
                            @endphp

                            {{-- 1. Program / PAP Hierarchy Row (Individual cells with column borders throughout) --}}
                            @if ($currentCategory !== $categoryTitle)
                                @if ($currentActivity === null && $currentSubProgram === null && $plan->fundSource)
                                    <tr class="bg-indigo-50/70 border-t-2 border-b border-indigo-200 select-none">
                                        <td colspan="{{ $tableColspan }}" class="py-1.5 px-3">
                                            <div class="flex items-center gap-2 text-[10.5px] font-black text-indigo-900 uppercase tracking-wider">
                                                <span class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-800 border border-indigo-200">
                                                    {{ $plan->fundSource->code }}
                                                </span>
                                                <span>{{ $plan->fundSource->name }}</span>
                                                @if ($showOuColumn && $plan->operatingUnit)
                                                    <span class="text-slate-400">&bull;</span>
                                                    <span class="text-emerald-800">{{ $plan->operatingUnit->code }}</span>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                                @php
                                    $currentCategory = $categoryTitle;
                                    $currentActivity = null;
                                    $currentSubProgram = null;
                                    $currentSubGroup = null;
                                @endphp
                                <tr class="bg-slate-100/90 border-t-2 border-b border-slate-300 font-bold select-none">
                                    @if ($showOuColumn)
                                        <!-- Col 1: Operating Unit (Empty cell with border) -->
                                        <td class="py-1 px-3 border-r border-slate-200 bg-slate-100/70 border-l-[3px] border-l-purple-600"></td>
                                    @endif

                                    <!-- Col 2: Program Title -->
                                    <td
                                        @if ($canCommentOnCells)
                                            data-plan-id="{{ $plan->id }}" data-cell-key="program" data-cell-label="Program / PAP" data-default-bg="" data-indicator-label="{{ e($categoryTitle) }}"
                                            onclick="openIndexCellCommentPopover(this, event)"
                                        @endif
                                        class="relative py-1.5 px-3 border-r border-slate-200 {{ $showOuColumn ? '' : 'border-l-[3px] border-l-purple-600' }} {{ $canCommentOnCells ? 'review-cell cursor-pointer transition hover:ring-2 hover:ring-inset hover:ring-emerald-400/80' : '' }} {{ $programCellComment ? 'bg-rose-50/40' : '' }} align-middle"
                                        title="{{ $programCellComment ? $programCellComment->comment : ($canCommentOnCells ? 'Click to comment on Program' : '') }}">
                                        <span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent {{ $programCellComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <div class="flex items-center gap-2">
                                            <span class="w-1.5 h-1.5 rounded-full bg-purple-600 shrink-0"></span>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-purple-100 text-purple-800 border border-purple-200/80 uppercase tracking-wider">
                                                PROGRAM
                                            </span>
                                            <span class="font-black text-slate-900 text-xs tracking-wide uppercase">
                                                {{ $categoryTitle }}
                                            </span>
                                        </div>
                                        <div data-cell-preview class="text-[10px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $programCellComment ? '' : 'hidden' }}">
                                            <span class="shrink-0">💬</span>
                                            <span class="font-semibold" data-cell-preview-text>{{ $programCellComment?->comment }}</span>
                                        </div>
                                    </td>

                                    <!-- Col 3: Annual Target (Empty cell with border) -->
                                    <td class="py-1 px-3 border-r border-slate-300 bg-amber-50/20"></td>
                                    @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                        @foreach ($qp['months'] as $month)
                                            <td class="py-1 px-1.5 {{ $qp['hier_month_bg'] }}"></td>
                                        @endforeach
                                        <td class="py-1 px-2 {{ $qp['hier_quarter_bg'] }}"></td>
                                    @endforeach
                                </tr>
                            @endif

                            {{-- 2. Activity Hierarchy Row (Individual cells with column borders throughout) --}}
                            @if (!empty($activity) && $currentActivity !== $activity)
                                @php
                                    $currentActivity = $activity;
                                    $currentSubProgram = null;
                                    $currentSubGroup = null;
                                @endphp
                                <tr class="bg-indigo-50/30 border-b border-indigo-100/80 select-none">
                                    @if ($showOuColumn)
                                        <!-- Col 1: Operating Unit (Empty cell with border) -->
                                        <td class="py-1 px-3 border-r border-slate-200 bg-indigo-50/30 border-l-[3px] border-l-indigo-500"></td>
                                    @endif

                                    <!-- Col 2: Activity Title -->
                                    <td
                                        @if ($canCommentOnCells)
                                            data-plan-id="{{ $plan->id }}" data-cell-key="activity" data-cell-label="Activity" data-default-bg="" data-indicator-label="{{ e($activity) }}"
                                            onclick="openIndexCellCommentPopover(this, event)"
                                        @endif
                                        class="relative py-1.5 px-3 border-r border-slate-200 {{ $showOuColumn ? '' : 'border-l-[3px] border-l-indigo-500' }} {{ $canCommentOnCells ? 'review-cell cursor-pointer transition hover:ring-2 hover:ring-inset hover:ring-emerald-400/80' : '' }} {{ $activityCellComment ? 'bg-rose-50/40' : '' }} align-middle"
                                        title="{{ $activityCellComment ? $activityCellComment->comment : ($canCommentOnCells ? 'Click to comment on Activity' : '') }}">
                                        <span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent {{ $activityCellComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <div class="flex items-center gap-2">
                                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200/80 uppercase tracking-wider">
                                                ACTIVITY
                                            </span>
                                            <span class="font-extrabold text-slate-900 text-[11px] tracking-wide">
                                                {{ $activity }}
                                            </span>
                                        </div>
                                        <div data-cell-preview class="text-[10px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $activityCellComment ? '' : 'hidden' }}">
                                            <span class="shrink-0">💬</span>
                                            <span class="font-semibold" data-cell-preview-text>{{ $activityCellComment?->comment }}</span>
                                        </div>
                                    </td>

                                    <!-- Col 3: Annual Target (Empty cell with border) -->
                                    <td class="py-1 px-3 border-r border-slate-300 bg-amber-50/15"></td>
                                    @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                        @foreach ($qp['months'] as $month)
                                            <td class="py-1 px-1.5 {{ $qp['hier_month_bg'] }}"></td>
                                        @endforeach
                                        <td class="py-1 px-2 {{ $qp['hier_quarter_bg'] }}"></td>
                                    @endforeach
                                </tr>
                            @endif

                            {{-- 3. Sub-Activity Hierarchy Row (Individual cells with column borders throughout) --}}
                            @if (!empty($subProgram) && $currentSubProgram !== $subProgram)
                                @php
                                    $currentSubProgram = $subProgram;
                                    $currentSubGroup = null;
                                @endphp
                                <tr class="bg-amber-50/25 border-b border-amber-100/70 select-none">
                                    @if ($showOuColumn)
                                        <!-- Col 1: Operating Unit (Empty cell with border) -->
                                        <td class="py-1 px-3 border-r border-slate-200 bg-amber-50/25 border-l-[3px] border-l-amber-500"></td>
                                    @endif

                                    <!-- Col 2: Sub-activity Title -->
                                    <td
                                        @if ($canCommentOnCells)
                                            data-plan-id="{{ $plan->id }}" data-cell-key="sub_activity" data-cell-label="Sub-activity" data-default-bg="" data-indicator-label="{{ e($subProgram) }}"
                                            onclick="openIndexCellCommentPopover(this, event)"
                                        @endif
                                        class="relative py-1 px-3 border-r border-slate-200 {{ $showOuColumn ? '' : 'border-l-[3px] border-l-amber-500' }} {{ $canCommentOnCells ? 'review-cell cursor-pointer transition hover:ring-2 hover:ring-inset hover:ring-emerald-400/80' : '' }} {{ $subActivityCellComment ? 'bg-rose-50/40' : '' }} align-middle"
                                        title="{{ $subActivityCellComment ? $subActivityCellComment->comment : ($canCommentOnCells ? 'Click to comment on Sub-activity' : '') }}">
                                        <span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent {{ $subActivityCellComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <div class="flex items-center gap-2">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-amber-100 text-amber-800 border border-amber-200/80 uppercase tracking-wider">
                                                SUB-ACTIVITY
                                            </span>
                                            <span class="font-bold text-slate-800 text-[11px] tracking-wide">
                                                {{ $subProgram }}
                                            </span>
                                        </div>
                                        <div data-cell-preview class="text-[10px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $subActivityCellComment ? '' : 'hidden' }}">
                                            <span class="shrink-0">💬</span>
                                            <span class="font-semibold" data-cell-preview-text>{{ $subActivityCellComment?->comment }}</span>
                                        </div>
                                    </td>

                                    <!-- Col 3: Annual Target (Empty cell with border) -->
                                    <td class="py-1 px-3 border-r border-slate-300 bg-amber-50/10"></td>
                                    @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                        @foreach ($qp['months'] as $month)
                                            <td class="py-1 px-1.5 {{ $qp['hier_month_bg'] }}"></td>
                                        @endforeach
                                        <td class="py-1 px-2 {{ $qp['hier_quarter_bg'] }}"></td>
                                    @endforeach
                                </tr>
                            @endif

                            {{-- 3b. Sub-Group Hierarchy Row (e.g. Beneficiaries -> Group) --}}
                            @if (!empty($subGroup) && $currentSubGroup !== $subGroup)
                                @php
                                    $currentSubGroup = $subGroup;
                                @endphp
                                <tr class="bg-teal-50/25 border-b border-teal-100/70 select-none">
                                    @if ($showOuColumn)
                                        <td class="py-1 px-3 border-r border-slate-200 bg-teal-50/25 border-l-[3px] border-l-teal-500"></td>
                                    @endif

                                    <td
                                        @if ($canCommentOnCells)
                                            data-plan-id="{{ $plan->id }}" data-cell-key="sub_group" data-cell-label="Sub-group" data-default-bg="" data-indicator-label="{{ e($subGroup) }}"
                                            onclick="openIndexCellCommentPopover(this, event)"
                                        @endif
                                        class="relative py-1 pl-6 pr-3 border-r border-slate-200 {{ $showOuColumn ? '' : 'border-l-[3px] border-l-teal-500' }} {{ $canCommentOnCells ? 'review-cell cursor-pointer transition hover:ring-2 hover:ring-inset hover:ring-emerald-400/80' : '' }} {{ $subGroupCellComment ? 'bg-rose-50/40' : '' }} align-middle"
                                        title="{{ $subGroupCellComment ? $subGroupCellComment->comment : ($canCommentOnCells ? 'Click to comment on Sub-group' : '') }}">
                                        <span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent {{ $subGroupCellComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <div class="flex items-center gap-2">
                                            <span class="w-1.5 h-1.5 rounded-full bg-teal-500 shrink-0"></span>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-teal-100 text-teal-800 border border-teal-200/80 uppercase tracking-wider">
                                                SUB-GROUP
                                            </span>
                                            <span class="font-bold text-teal-950 text-[11px] tracking-wide">
                                                {{ $subGroup }}
                                            </span>
                                        </div>
                                        <div data-cell-preview class="text-[10px] text-rose-800 bg-rose-50 px-2 py-0.5 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $subGroupCellComment ? '' : 'hidden' }}">
                                            <span class="shrink-0">💬</span>
                                            <span class="font-semibold" data-cell-preview-text>{{ $subGroupCellComment?->comment }}</span>
                                        </div>
                                    </td>

                                    <td class="py-1 px-3 border-r border-slate-300 bg-teal-50/10"></td>
                                    @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                        @foreach ($qp['months'] as $month)
                                            <td class="py-1 px-1.5 {{ $qp['hier_month_bg'] }}"></td>
                                        @endforeach
                                        <td class="py-1 px-2 {{ $qp['hier_quarter_bg'] }}"></td>
                                    @endforeach
                                </tr>
                            @elseif (empty($subGroup))
                                @php $currentSubGroup = null; @endphp
                            @endif

                            {{-- 4. Target Plan Data Row (Compact, Sleek, Professional) --}}
                            <tr class="hover:bg-slate-50/75 transition group border-b border-slate-100">
                                @if ($showOuColumn)
                                    <!-- Col 1: Operating Unit (Only when Bureau-Wide) -->
                                    <td class="py-2.5 px-3 align-middle whitespace-nowrap border-r border-slate-200">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-mono font-black bg-emerald-50 text-emerald-800 border border-emerald-200/60 shadow-2xs">
                                            {{ $plan->operatingUnit?->code }}
                                        </span>
                                    </td>
                                @endif

                                <!-- Col 2: PAP & Performance Indicator -->
                                <td
                                    @if ($canCommentOnCells)
                                        data-plan-id="{{ $plan->id }}" data-cell-key="indicator" data-cell-label="Key Indicator" data-default-bg="" data-indicator-label="{{ e($displayName) }}"
                                        onclick="openIndexCellCommentPopover(this, event)"
                                    @endif
                                    class="relative py-2.5 px-3 max-w-sm align-middle border-r border-slate-200 {{ $canCommentOnCells ? 'review-cell cursor-pointer transition hover:ring-2 hover:ring-inset hover:ring-emerald-400/80' : '' }} {{ $indCellComment ? 'bg-rose-50/40' : '' }}"
                                    title="{{ $indCellComment ? $indCellComment->comment : ($canCommentOnCells ? 'Click to comment on Key Indicator' : '') }}">
                                    <span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent {{ $indCellComment ? '' : 'hidden' }}" data-cell-marker></span>
                                    <div class="flex items-center gap-1.5 mb-1 flex-wrap">
                                        <span class="px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase tracking-wider {{ $plan->performanceIndicator?->type === 'outcome' ? 'bg-purple-100 text-purple-800 border border-purple-200' : 'bg-sky-100 text-sky-800 border border-sky-200' }}">
                                            {{ $plan->performanceIndicator?->type ?? 'Output' }}
                                        </span>
                                        @if ($plan->isMaintainedTarget())
                                            <span class="px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase tracking-wider bg-teal-100 text-teal-800 border border-teal-200" title="Recurring / Maintained status target (non-cumulative)">
                                                &infin; Recurring
                                            </span>
                                        @endif
                                        @if ($plan->performanceIndicator?->code)
                                            <span class="font-mono text-[9.5px] text-slate-400 font-semibold">
                                                {{ $plan->performanceIndicator?->code }}
                                            </span>
                                        @endif
                                        @if (! $plan->isBalanced())
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded text-[9px] font-extrabold bg-amber-100 text-amber-800 border border-amber-300"
                                                title="Monthly milestones do not sum to annual target">
                                                ⚠️ Unbalanced
                                            </span>
                                        @endif
                                        @if ($plan->status === 'approved')
                                            @php
                                                $baselineVer = max(1, (int) ($plan->baseline_version ?? 1));
                                                $hasOpenAmendment = $plan->hasPendingAmendment();
                                                $canAmendRow = ! $user->hasRole('higher-up')
                                                    && ($isPmo || ((int) $user->operating_unit_id === (int) $plan->operating_unit_id && ($isEncoder || $isHead)));
                                                $rowMonthsMap = collect(range(1, 12))
                                                    ->mapWithKeys(fn (int $m): array => [$m => (float) $plan->{"m{$m}_target"}])
                                                    ->all();
                                            @endphp
                                            @if ($baselineVer > 1)
                                                <a href="{{ route('bed2-plans.amendments.index', ['year' => $year, 'bed2_plan_id' => $plan->id]) }}"
                                                    onclick="event.stopPropagation()"
                                                    class="px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase tracking-wider bg-indigo-100 text-indigo-800 border border-indigo-200 hover:bg-indigo-200 transition"
                                                    title="View v1 vs v{{ $baselineVer }} amendment history">
                                                    v{{ $baselineVer }} Amended
                                                </a>
                                            @else
                                                <span class="px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase tracking-wider bg-slate-100 text-slate-600 border border-slate-200">
                                                    v1
                                                </span>
                                            @endif
                                            @if ($hasOpenAmendment)
                                                <a href="{{ route('bed2-plans.amendments.index', ['year' => $year, 'bed2_plan_id' => $plan->id]) }}"
                                                    onclick="event.stopPropagation()"
                                                    class="px-1.5 py-0.2 rounded text-[8.5px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200 hover:bg-amber-200 transition">
                                                    Amendment Pending
                                                </a>
                                            @elseif ($canAmendRow)
                                                <button type="button"
                                                    onclick="event.stopPropagation(); openAmendmentModalFromEl(this);"
                                                    data-action="{{ route('bed2-plans.amendments.store', $plan) }}"
                                                    data-indicator="{{ e($displayName) }}"
                                                    data-version="{{ $baselineVer }}"
                                                    data-mode="{{ $plan->target_mode ?: 'cumulative' }}"
                                                    data-annual="{{ (float) $plan->annual_target }}"
                                                    data-months="{{ json_encode($rowMonthsMap) }}"
                                                    class="px-1.5 py-0.2 rounded text-[8.5px] font-extrabold bg-white hover:bg-indigo-50 text-indigo-700 border border-indigo-200 transition cursor-pointer"
                                                    title="Request formal mid-year baseline amendment (v{{ $baselineVer }} &rarr; v{{ $baselineVer + 1 }})">
                                                    Amend
                                                </button>
                                            @endif
                                        @endif
                                    </div>

                                    @if ($subActivity)
                                        <p class="font-bold text-slate-900 text-xs leading-snug">
                                            {{ $subActivity }}
                                        </p>
                                        <p class="text-[11px] text-slate-600 leading-snug mt-0.5">
                                            <span class="font-bold text-slate-400 text-[9.5px] uppercase">Indicator:</span>
                                            <span class="font-medium text-slate-700">{{ $displayName }}</span>
                                        </p>
                                    @else
                                        <p class="font-bold text-slate-900 text-xs leading-snug">
                                            {{ $displayName }}
                                        </p>
                                    @endif

                                    <div data-cell-preview class="text-[10px] text-rose-800 bg-rose-50 px-2 py-1 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $indCellComment ? '' : 'hidden' }}">
                                        <span class="shrink-0">💬</span>
                                        <span class="font-semibold" data-cell-preview-text>{{ $indCellComment?->comment }}</span>
                                    </div>

                                    @if ($plan->remarks)
                                        @php
                                            $isReturnRemark = str_starts_with(trim((string) $plan->remarks), 'Returned by Division Chief:') || str_starts_with(trim((string) $plan->remarks), 'Returned by PMO:');
                                        @endphp
                                        <div class="{{ $isReturnRemark ? 'index-return-remark-badge ' : '' }}text-[10px] text-rose-700 bg-rose-50/80 px-2 py-1 rounded-lg border border-rose-200/70 mt-1 flex items-start gap-1">
                                            <span class="shrink-0">📝</span>
                                            <span class="italic font-medium">{{ $plan->remarks }}</span>
                                        </div>
                                    @endif
                                </td>

                                <!-- Col 3: Annual Target -->
                                <td
                                    @if ($canCommentOnCells)
                                        data-plan-id="{{ $plan->id }}" data-cell-key="annual_target" data-cell-label="Annual Target" data-default-bg="bg-amber-50/30" data-indicator-label="{{ e($displayName) }}"
                                        onclick="openIndexCellCommentPopover(this, event)"
                                    @endif
                                    class="relative py-2.5 px-3 text-right align-middle whitespace-nowrap border-r border-slate-200 font-mono font-black text-slate-900 text-xs {{ $canCommentOnCells ? 'review-cell cursor-pointer transition hover:ring-2 hover:ring-inset hover:ring-amber-400/80' : '' }} {{ $annualCellComment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : 'bg-amber-50/30' }}"
                                    title="{{ $annualCellComment ? $annualCellComment->comment : ($canCommentOnCells ? 'Click to comment on Annual Target' : '') }}">
                                    <span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent {{ $annualCellComment ? '' : 'hidden' }}" data-cell-marker></span>
                                    <span>{{ number_format($plan->annual_target, 2) }}</span>
                                    @if ($plan->status === 'approved' && ($plan->baseline_version ?? 1) > 1 && $plan->original_annual_target !== null)
                                        <span class="block text-[9.5px] font-sans font-semibold text-indigo-600"
                                            title="Original approved v1 DBM baseline target">
                                            v1: {{ number_format((float) $plan->original_annual_target, 2) }}
                                        </span>
                                    @endif
                                    <span data-cell-badge class="{{ $annualCellComment ? 'block' : 'hidden' }} text-[9px] font-sans font-bold text-rose-700 truncate max-w-[95px]">{{ $annualCellComment ? '💬 '.$annualCellComment->comment : '' }}</span>
                                </td>

                                <!-- Monthly & Quarterly Breakdown -->
                                @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                    @foreach ($qp['months'] as $month)
                                        @php
                                            $mCellKey = $month['key'];
                                            $mCellComment = $planCellComments->get($mCellKey);
                                        @endphp
                                        <td
                                            @if ($canCommentOnCells)
                                                data-plan-id="{{ $plan->id }}" data-cell-key="{{ $mCellKey }}" data-cell-label="{{ $month['label'] }}" data-default-bg="{{ $qp['month_cell_bg'] }}" data-indicator-label="{{ e($displayName) }}"
                                                onclick="openIndexCellCommentPopover(this, event)"
                                            @endif
                                            class="relative py-2.5 px-1.5 text-center align-middle whitespace-nowrap border-r border-slate-200 font-mono text-slate-700 text-xs {{ $canCommentOnCells ? 'review-cell cursor-pointer transition hover:ring-2 hover:ring-inset hover:ring-emerald-400/70' : '' }} {{ $mCellComment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300 font-bold' : $qp['month_cell_bg'] }}"
                                            title="{{ $mCellComment ? $mCellComment->comment : ($canCommentOnCells ? 'Click to comment on '.$month['label'] : '') }}">
                                            <span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent {{ $mCellComment ? '' : 'hidden' }}" data-cell-marker></span>
                                            <span>{{ number_format((float) $plan->{$mCellKey}, 0) }}</span>
                                            <span data-cell-badge class="{{ $mCellComment ? 'block' : 'hidden' }} text-[8.5px] font-sans font-bold text-rose-700 truncate max-w-[52px]">{{ $mCellComment ? '💬 '.$mCellComment->comment : '' }}</span>
                                        </td>
                                    @endforeach
                                    @php
                                        $qCellKey = $qp['quarter_key'];
                                        $qCellComment = $planCellComments->get($qCellKey);
                                    @endphp
                                    <td
                                        @if ($canCommentOnCells)
                                            data-plan-id="{{ $plan->id }}" data-cell-key="{{ $qCellKey }}" data-cell-label="{{ $qp['quarter_label'] }}" data-default-bg="{{ $qp['quarter_cell_bg'] }}" data-indicator-label="{{ e($displayName) }}"
                                            onclick="openIndexCellCommentPopover(this, event)"
                                        @endif
                                        class="relative py-2.5 px-2 text-center align-middle whitespace-nowrap {{ $qp['quarter_border'] }} font-mono font-extrabold text-slate-900 text-xs {{ $canCommentOnCells ? 'review-cell cursor-pointer transition hover:ring-2 hover:ring-inset hover:ring-emerald-400/80' : '' }} {{ $qCellComment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : $qp['quarter_cell_bg'] }}"
                                        title="{{ $qCellComment ? $qCellComment->comment : ($canCommentOnCells ? 'Click to comment on '.$qp['quarter_label'] : '') }}">
                                        <span class="absolute top-0 right-0 w-0 h-0 border-t-[8px] border-t-rose-600 border-l-[8px] border-l-transparent {{ $qCellComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <span>{{ number_format((float) $plan->{$qCellKey}, 0) }}</span>
                                        <span data-cell-badge class="{{ $qCellComment ? 'block' : 'hidden' }} text-[8.5px] font-sans font-bold text-rose-700 truncate max-w-[56px]">{{ $qCellComment ? '💬 '.$qCellComment->comment : '' }}</span>
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $tableColspan }}" class="p-8 text-center text-slate-400">
                                    <div class="max-w-xs mx-auto space-y-1.5">
                                        <div class="text-2xl">🎯</div>
                                        <p class="font-extrabold text-slate-700 text-xs">No BED-2 Target Plans Found</p>
                                        <p class="text-[11px] text-slate-400">
                                            No physical target plans match the selected year and filters. Click "Create BED-2 Draft" to start.
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Compact Pagination Bar -->
            <div class="px-3.5 py-2.5 border-t border-slate-100 bg-slate-50/40 text-xs">
                {{ $plans->links() }}
            </div>
        </div>
    </div>

    <!-- Return Modal for Revision Remarks -->
    <div id="returnModal"
        class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl border border-slate-100 space-y-3.5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                <h3 class="text-xs font-black text-slate-900 uppercase tracking-wider">Return Plans for Revision</h3>
                <button type="button" onclick="closeReturnModal()"
                    class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
            </div>

            <form method="POST" action="{{ route('bed2-plans.batch-return') }}" class="space-y-3 text-xs">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="operating_unit_id" id="returnOuId" value="">
                @if ($activeFundSourceId)
                    <input type="hidden" name="fund_source_id" value="{{ $activeFundSourceId }}">
                @endif

                <div id="index-return-modal-cell-comment-info" class="{{ $scopedCommentsCount > 0 ? '' : 'hidden' }} p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-800 font-semibold">
                    💬 <span id="index-return-modal-cell-comment-count">{{ $scopedCommentsCount }}</span> cell comment(s) attached and will be sent back with this BED-2.
                </div>
                <div id="index-return-modal-overall-comment-info" class="{{ ($overallComment ?? null) ? '' : 'hidden' }} p-2.5 rounded-xl bg-indigo-50 border border-indigo-200 text-[11px] text-indigo-800 font-semibold">
                    📝 Overall review comment is saved and attached to this BED-2.
                </div>

                <div>
                    <label id="index-return-remarks-label" for="indexReturnRemarksInput" class="block font-bold text-slate-700 uppercase tracking-wider mb-1 text-[11px]">
                        Revision Remarks / Instructions <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="indexReturnRemarksInput" name="remarks" required rows="3"
                        placeholder="Explain the required revisions, adjustments in quarterly allocations, etc..."
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white font-medium text-xs"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeReturnModal()"
                        class="px-3 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition text-xs">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-extrabold transition rounded-xl text-xs">
                        Return to Encoder
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if ($canCommentOnCells)
    <!-- EXCEL-STYLE CELL COMMENT POPOVER (PMO / EVALUATOR / OU HEAD) -->
    <div id="index-cell-comment-popover" class="hidden fixed z-50 w-80 bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden text-xs">
        <div class="px-4 py-3 bg-slate-50 border-b border-slate-100 flex items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="font-extrabold text-slate-900 flex items-center gap-1.5">
                    <span>💬</span>
                    <span id="index-popover-cell-label">Cell Comment</span>
                </p>
                <p id="index-popover-indicator-label" class="text-[10px] text-slate-500 truncate mt-0.5"></p>
                <p id="index-popover-author-label" class="hidden text-[10px] text-indigo-600 font-semibold mt-0.5"></p>
            </div>
            <button type="button" onclick="closeIndexCellCommentPopover()" class="text-slate-400 hover:text-slate-600 font-bold text-sm leading-none">&times;</button>
        </div>
        <div class="p-3.5 space-y-2.5">
            <textarea id="index-cell-comment-input" rows="3"
                placeholder="Write a comment for this specific cell (e.g. verify monthly distribution, target needs justification)..."
                class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 transition"></textarea>
            <p id="index-cell-comment-error" class="hidden text-[11px] font-semibold text-rose-600"></p>
            <div class="flex items-center justify-between gap-2 pt-0.5">
                <button type="button" id="index-btn-delete-cell-comment" onclick="deleteIndexCellComment()"
                    class="hidden px-2.5 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50 font-bold text-[11px] transition">
                    Clear Comment
                </button>
                <div class="flex items-center gap-1.5 ml-auto">
                    <button type="button" onclick="closeIndexCellCommentPopover()"
                        class="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 font-bold text-[11px] transition">
                        Cancel
                    </button>
                    <button type="button" id="index-btn-save-cell-comment" onclick="saveIndexCellComment()"
                        class="px-3.5 py-1.5 rounded-lg bg-slate-900 hover:bg-emerald-600 text-white font-bold text-[11px] transition shadow-2xs">
                        Save Comment
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    <script>
        @php
            $initialIndexCommentsMap = [];
            foreach (($scopedUnitPlanComments ?? $plans) as $planItem) {
                foreach ($planItem->comments as $c) {
                    $initialIndexCommentsMap["{$planItem->id}:{$c->cell_key}"] = [
                        'bed2_plan_id' => $planItem->id,
                        'cell_key' => $c->cell_key,
                        'comment' => $c->comment,
                        'author' => $c->user?->name ?? 'Reviewer',
                    ];
                }
            }
        @endphp
        const indexCellCommentsMap = @json($initialIndexCommentsMap);
        let indexHasOverallComment = {{ (($overallComment ?? null) || ($hasPendingReturnRemarks ?? false)) ? 'true' : 'false' }};
        const indexHasScopedOu = {{ $selectedOuId ? 'true' : 'false' }};
        let indexActiveCellEl = null;
        let indexActivePlanId = null;
        let indexActiveCellKey = null;

        function indexHasUnsavedOverallText() {
            const input = document.getElementById('index-overall-draft-comment-input');
            return Boolean(input && input.value.trim().length > 0);
        }

        function indexHasUnsavedCellText() {
            const pop = document.getElementById('index-cell-comment-popover');
            const input = document.getElementById('index-cell-comment-input');
            return Boolean(pop && !pop.classList.contains('hidden') && input && input.value.trim().length > 0);
        }

        function updateIndexCommentCounters() {
            const count = Object.keys(indexCellCommentsMap).length;
            const totalEl = document.getElementById('index-total-cell-comments');
            const totalPill = document.getElementById('index-total-cell-comments-pill');
            if (totalEl) totalEl.textContent = count;
            if (totalPill) {
                totalPill.className = count > 0
                    ? 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black border bg-rose-50 text-rose-800 border-rose-200'
                    : 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black border bg-white text-slate-500 border-slate-200';
            }

            const hasTypedDraft = (!indexHasOverallComment && indexHasUnsavedOverallText()) || indexHasUnsavedCellText();
            const hasBlockingComment = count > 0 || indexHasOverallComment || hasTypedDraft;

            const pmoApproveBtn = document.getElementById('btn-pmo-lock-approve');
            const headEndorseBtn = document.getElementById('btn-head-endorse-index');
            const lockBanner = document.getElementById('index-endorsement-comments-lock-banner');
            const lockMsg = document.getElementById('index-endorsement-comments-lock-message');

            [pmoApproveBtn, headEndorseBtn].forEach(btn => {
                if (!btn) return;
                btn.disabled = hasBlockingComment;
                if (hasBlockingComment) {
                    btn.title = 'Review comments or unsaved comment notes are present. Clear all comments or return the BED-2 for revision first.';
                } else {
                    btn.removeAttribute('title');
                }
            });

            if (lockBanner && indexHasScopedOu) {
                lockBanner.classList.toggle('hidden', !hasBlockingComment);
            }
            if (lockMsg) {
                const hasSignOffActionOnPage = Boolean(pmoApproveBtn || headEndorseBtn);
                if (!hasSignOffActionOnPage) {
                    lockMsg.innerHTML = '<strong>Revision Comments Attached:</strong> Click <strong>Return to Encoder</strong> (or <strong>Return</strong>) in the toolbar above to send these comments to the division encoder for action.';
                } else if (hasTypedDraft && count === 0 && !indexHasOverallComment) {
                    lockMsg.innerHTML = '<strong>Approval / Endorsement Locked:</strong> You have an unsaved review comment typed below. Save it or return the BED-2 for revision, or clear the comment box first.';
                } else {
                    lockMsg.innerHTML = '<strong>Approval / Endorsement Locked:</strong> Review comments are attached to this BED-2. It cannot be approved or endorsed while comments exist&mdash;please return it for revision or clear all comments first.';
                }
            }

            const modalCellInfo = document.getElementById('index-return-modal-cell-comment-info');
            const modalOverallInfo = document.getElementById('index-return-modal-overall-comment-info');
            const modalCount = document.getElementById('index-return-modal-cell-comment-count');
            const remarksInput = document.getElementById('indexReturnRemarksInput');
            const remarksLabel = document.getElementById('index-return-remarks-label');
            const hasAttachment = count > 0 || indexHasOverallComment || indexHasUnsavedOverallText();

            if (modalCount) modalCount.textContent = count;
            if (modalCellInfo) modalCellInfo.classList.toggle('hidden', count === 0);
            if (modalOverallInfo) modalOverallInfo.classList.toggle('hidden', !indexHasOverallComment);
            if (remarksInput) {
                remarksInput.required = !hasAttachment;
                remarksInput.placeholder = hasAttachment
                    ? 'Optional additional return instructions (your cell/overall comments are already attached)...'
                    : 'Explain the required revisions, adjustments in quarterly allocations, etc...';
            }
            if (remarksLabel) {
                remarksLabel.innerHTML = hasAttachment
                    ? 'Revision Remarks / Instructions <span class="text-slate-400 font-normal">(Optional)</span>'
                    : 'Revision Remarks / Instructions <span class="text-rose-500">*</span>';
            }
        }

        function applyIndexCellVisualState(cellEl, cellKey, commentText) {
            if (!cellEl) return;
            const marker = cellEl.querySelector('[data-cell-marker]');
            const badge = cellEl.querySelector('[data-cell-badge]');
            const preview = cellEl.querySelector('[data-cell-preview]');
            const previewText = cellEl.querySelector('[data-cell-preview-text]');
            const defaultBg = cellEl.dataset.defaultBg || '';
            const isTextCell = ['program', 'activity', 'sub_activity', 'sub_group', 'indicator'].includes(cellKey);
            const hasComment = Boolean(commentText && commentText.trim().length > 0);

            if (hasComment) {
                cellEl.title = commentText;
                if (marker) marker.classList.remove('hidden');

                if (isTextCell) {
                    cellEl.classList.add('bg-rose-50/40');
                    if (preview && previewText) {
                        previewText.textContent = commentText;
                        preview.classList.remove('hidden');
                    }
                } else {
                    if (defaultBg) {
                        defaultBg.split(' ').filter(Boolean).forEach(cls => cellEl.classList.remove(cls));
                    }
                    cellEl.classList.add('bg-rose-50/70', 'ring-1', 'ring-inset', 'ring-rose-300');
                    if (badge) {
                        badge.textContent = `💬 ${commentText}`;
                        badge.classList.remove('hidden');
                        badge.classList.add('block');
                    }
                }
            } else {
                cellEl.title = `Click to comment on ${cellEl.dataset.cellLabel || 'cell'}`;
                if (marker) marker.classList.add('hidden');

                if (isTextCell) {
                    cellEl.classList.remove('bg-rose-50/40');
                    if (preview && previewText) {
                        previewText.textContent = '';
                        preview.classList.add('hidden');
                    }
                } else {
                    cellEl.classList.remove('bg-rose-50/70', 'ring-1', 'ring-inset', 'ring-rose-300', 'font-bold');
                    if (defaultBg) {
                        defaultBg.split(' ').filter(Boolean).forEach(cls => cellEl.classList.add(cls));
                    }
                    if (badge) {
                        badge.textContent = '';
                        badge.classList.add('hidden');
                        badge.classList.remove('block');
                    }
                }
            }
        }

        function openIndexCellCommentPopover(cellEl, event) {
            if (event) event.stopPropagation();
            const popover = document.getElementById('index-cell-comment-popover');
            if (!popover) return;

            indexActiveCellEl = cellEl;
            indexActivePlanId = cellEl.dataset.planId;
            indexActiveCellKey = cellEl.dataset.cellKey;

            const key = `${indexActivePlanId}:${indexActiveCellKey}`;
            const existing = indexCellCommentsMap[key];

            document.getElementById('index-popover-cell-label').textContent = cellEl.dataset.cellLabel || 'Cell Comment';
            document.getElementById('index-popover-indicator-label').textContent = cellEl.dataset.indicatorLabel || '';
            const authorLabel = document.getElementById('index-popover-author-label');
            if (authorLabel) {
                if (existing && existing.author) {
                    authorLabel.textContent = `Comment by ${existing.author}`;
                    authorLabel.classList.remove('hidden');
                } else {
                    authorLabel.textContent = '';
                    authorLabel.classList.add('hidden');
                }
            }

            const input = document.getElementById('index-cell-comment-input');
            input.value = existing ? existing.comment : '';
            document.getElementById('index-cell-comment-error').classList.add('hidden');
            document.getElementById('index-btn-delete-cell-comment').classList.toggle('hidden', !existing);

            popover.classList.remove('hidden');

            const rect = cellEl.getBoundingClientRect();
            const popWidth = 320;
            const popHeight = popover.offsetHeight || 200;
            let left = rect.left + (rect.width / 2) - (popWidth / 2);
            left = Math.max(12, Math.min(left, window.innerWidth - popWidth - 12));

            let top = rect.bottom + 6;
            if (top + popHeight > window.innerHeight - 12 && rect.top - popHeight - 6 > 12) {
                top = rect.top - popHeight - 6;
            }
            popover.style.left = `${left}px`;
            popover.style.top = `${top}px`;

            updateIndexCommentCounters();
            setTimeout(() => input.focus(), 20);
        }

        function closeIndexCellCommentPopover() {
            const popover = document.getElementById('index-cell-comment-popover');
            if (popover) popover.classList.add('hidden');
            indexActiveCellEl = null;
            indexActivePlanId = null;
            indexActiveCellKey = null;
            updateIndexCommentCounters();
        }

        async function saveIndexCellComment() {
            const input = document.getElementById('index-cell-comment-input');
            const errEl = document.getElementById('index-cell-comment-error');
            const saveBtn = document.getElementById('index-btn-save-cell-comment');
            const text = (input?.value || '').trim();

            if (!text) {
                errEl.textContent = 'Please enter a comment or click Clear Comment.';
                errEl.classList.remove('hidden');
                return;
            }

            errEl.classList.add('hidden');
            saveBtn.disabled = true;

            try {
                const res = await fetch(`{{ url('bed2-plans') }}/${indexActivePlanId}/comments`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        cell_key: indexActiveCellKey,
                        comment: text,
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Could not save comment.');
                }

                indexCellCommentsMap[`${indexActivePlanId}:${indexActiveCellKey}`] = data.comment;
                applyIndexCellVisualState(indexActiveCellEl, indexActiveCellKey, data.comment.comment);
                closeIndexCellCommentPopover();
            } catch (err) {
                errEl.textContent = err.message || 'Error saving comment.';
                errEl.classList.remove('hidden');
            } finally {
                saveBtn.disabled = false;
            }
        }

        async function deleteIndexCellComment() {
            if (!indexActivePlanId || !indexActiveCellKey || !indexActiveCellEl) return;
            try {
                const res = await fetch(`{{ url('bed2-plans') }}/${indexActivePlanId}/comments/${indexActiveCellKey}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Could not clear comment.');
                }

                delete indexCellCommentsMap[`${indexActivePlanId}:${indexActiveCellKey}`];
                applyIndexCellVisualState(indexActiveCellEl, indexActiveCellKey, null);
                closeIndexCellCommentPopover();
            } catch (err) {
                const errEl = document.getElementById('index-cell-comment-error');
                errEl.textContent = err.message || 'Error clearing comment.';
                errEl.classList.remove('hidden');
            }
        }

        async function saveIndexOverallComment() {
            const input = document.getElementById('index-overall-draft-comment-input');
            const feedback = document.getElementById('index-overall-comment-feedback');
            const saveBtn = document.getElementById('index-btn-save-overall-comment');
            const deleteBtn = document.getElementById('index-btn-delete-overall-comment');
            const savedBadge = document.getElementById('index-overall-comment-saved-badge');
            const text = (input?.value || '').trim();

            if (!text) {
                feedback.textContent = 'Please enter an overall comment or click Clear Overall.';
                feedback.className = 'text-[11px] font-semibold text-rose-600';
                return;
            }

            saveBtn.disabled = true;
            try {
                const res = await fetch(`{{ route('bed2-plans.overall-comment.store', ['year' => $year]) }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        comment: text,
                        operating_unit_id: {{ $selectedOuId ?? 'null' }},
                        fund_source_id: {{ $activeFundSourceId ?? 'null' }},
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Could not save overall comment.');
                }

                indexHasOverallComment = true;
                if (deleteBtn) deleteBtn.classList.remove('hidden');
                if (savedBadge) {
                    savedBadge.textContent = `Saved • ${data.overall_comment.updated_at || 'Just now'}`;
                    savedBadge.classList.remove('hidden');
                }
                feedback.textContent = 'Overall review comment saved.';
                feedback.className = 'text-[11px] font-semibold text-emerald-700';
                updateIndexCommentCounters();
            } catch (err) {
                feedback.textContent = err.message || 'Error saving overall comment.';
                feedback.className = 'text-[11px] font-semibold text-rose-600';
            } finally {
                saveBtn.disabled = false;
            }
        }

        async function deleteIndexOverallComment() {
            const input = document.getElementById('index-overall-draft-comment-input');
            const feedback = document.getElementById('index-overall-comment-feedback');
            const deleteBtn = document.getElementById('index-btn-delete-overall-comment');
            const savedBadge = document.getElementById('index-overall-comment-saved-badge');

            try {
                const res = await fetch(`{{ route('bed2-plans.overall-comment.destroy', ['year' => $year]) }}`, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        operating_unit_id: {{ $selectedOuId ?? 'null' }},
                        fund_source_id: {{ $activeFundSourceId ?? 'null' }},
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Could not clear overall comment.');
                }

                indexHasOverallComment = false;
                if (input) input.value = '';
                if (deleteBtn) deleteBtn.classList.add('hidden');
                if (savedBadge) savedBadge.classList.add('hidden');
                document.querySelectorAll('.index-return-remark-badge').forEach(el => el.classList.add('hidden'));
                feedback.textContent = 'Overall review comment cleared.';
                feedback.className = 'text-[11px] font-semibold text-slate-600';
                updateIndexCommentCounters();
            } catch (err) {
                feedback.textContent = err.message || 'Error clearing overall comment.';
                feedback.className = 'text-[11px] font-semibold text-rose-600';
            }
        }

        document.addEventListener('click', function(e) {
            const popover = document.getElementById('index-cell-comment-popover');
            if (popover && !popover.classList.contains('hidden') && !e.target.closest('#index-cell-comment-popover') && !e.target.closest('.review-cell')) {
                closeIndexCellCommentPopover();
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            const overallInput = document.getElementById('index-overall-draft-comment-input');
            const cellInput = document.getElementById('index-cell-comment-input');

            if (overallInput) {
                overallInput.addEventListener('input', updateIndexCommentCounters);
            }
            if (cellInput) {
                cellInput.addEventListener('input', updateIndexCommentCounters);
            }

            ['form-pmo-lock-approve', 'form-head-endorse-index'].forEach(formId => {
                const form = document.getElementById(formId);
                if (!form) return;
                form.addEventListener('submit', function(e) {
                    updateIndexCommentCounters();
                    const count = Object.keys(indexCellCommentsMap).length;
                    const hasTypedDraft = (!indexHasOverallComment && indexHasUnsavedOverallText()) || indexHasUnsavedCellText();
                    if (count > 0 || indexHasOverallComment || hasTypedDraft) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        if (typeof window.appAlert === 'function') {
                            window.appAlert(
                                'Review comments or unsaved comment notes are present. Clear all comments or return the BED-2 for revision first.',
                                'Action Blocked',
                                'rose'
                            );
                        }
                    }
                });
            });

            updateIndexCommentCounters();
        });

        function openReturnModal(ouId) {
            const overallInput = document.getElementById('index-overall-draft-comment-input');
            const remarksInput = document.getElementById('indexReturnRemarksInput');
            if (overallInput && remarksInput && !remarksInput.value.trim() && overallInput.value.trim()) {
                remarksInput.value = overallInput.value.trim();
            }
            updateIndexCommentCounters();
            document.getElementById('returnOuId').value = ouId;
            document.getElementById('returnModal').classList.remove('hidden');
        }

        function closeReturnModal() {
            document.getElementById('returnModal').classList.add('hidden');
        }
    </script>

    @if ($isPmo)
    <!-- Rollover / Start-of-Year Initialization Modal (PMO Only) -->
    <div id="rolloverModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl border border-slate-100 space-y-3.5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                <div class="flex items-center gap-2">
                    <span class="text-lg">🔄</span>
                    <h3 class="text-xs font-black text-slate-900 uppercase tracking-wider">Start-of-Year Target Initialization</h3>
                </div>
                <button type="button" onclick="closeRolloverModal()" class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
            </div>

            <form id="rolloverForm" method="POST" action="{{ route('bed2-plans.rollover') }}" class="space-y-3 text-xs">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">

                <p class="text-slate-600 leading-relaxed text-xs">
                    This will automatically populate all recurring indicators for the selected operating unit in <span class="font-extrabold text-emerald-800">FY {{ $year }}</span> as fresh draft rows ready for target encoding.
                </p>

                <div>
                    <label class="block font-bold text-slate-700 uppercase tracking-wider mb-1 text-[11px]">Operating Unit <span class="text-rose-500">*</span></label>
                    <select name="operating_unit_id" id="rollover_ou_id" onchange="resetRolloverPreview()" required class="w-full px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50/50 font-semibold text-xs">
                        @foreach ($operatingUnits as $ou)
                            <option value="{{ $ou->id }}" {{ $selectedOuId == $ou->id ? 'selected' : '' }}>{{ $ou->name }} ({{ $ou->code }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 uppercase tracking-wider mb-1 text-[11px]">Funding Source <span class="text-rose-500">*</span></label>
                    <select name="fund_source_id" id="rollover_fs_id" onchange="resetRolloverPreview()" required class="w-full px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50/50 font-semibold text-xs">
                        @foreach ($fundSources->where('is_active', true) as $fs)
                            <option value="{{ $fs->id }}" {{ (string) $activeFundSourceId === (string) $fs->id ? 'selected' : '' }}>[{{ $fs->code }}] {{ $fs->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80 space-y-1.5 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-700">Source Baseline:</span>
                        <span class="font-mono text-emerald-800 font-extrabold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 text-[11px]">
                            FY {{ $year - 1 }} / Bureau Catalog
                        </span>
                    </div>
                    <div class="flex items-center gap-2 pt-1 border-t border-slate-200/60">
                        <input type="checkbox" name="copy_targets" id="copy_targets" value="1" onchange="resetRolloverPreview()"
                            class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        <label for="copy_targets" class="text-slate-700 font-medium text-[11px]">Copy prior annual targets as draft estimates (otherwise starts at 0.00)</label>
                    </div>
                </div>

                <div id="rolloverPreviewBox" class="hidden p-3 rounded-xl border border-indigo-200 bg-indigo-50/60 space-y-1.5 text-[11px]"></div>

                <div class="flex justify-between items-center gap-2 pt-2 border-t border-slate-100">
                    <button type="button" id="rolloverPreviewBtn" onclick="runRolloverDryRun()"
                        class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-bold transition text-xs">
                        Preview Dry-Run
                    </button>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="closeRolloverModal()" class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition text-xs">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold transition flex items-center gap-1.5 shadow-xs shadow-emerald-600/20 text-xs rounded-xl">
                            <span>Initialize Targets</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- Mid-Year Baseline Amendment Modal -->
    <div id="bed2AmendmentModal"
        onclick="if (event.target === this) closeAmendmentModal()"
        class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-2xl w-full shadow-2xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
            <div class="p-5 border-b border-slate-100 flex items-center justify-between shrink-0">
                <div class="min-w-0 pr-4">
                    <h3 class="text-sm font-extrabold text-slate-900">Request Mid-Year BED-2 Baseline Amendment</h3>
                    <p id="amendmentModalSubtitle" class="text-[11px] text-slate-500 mt-0.5 truncate"></p>
                </div>
                <button type="button" onclick="closeAmendmentModal()"
                    class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
            </div>
            <form id="bed2AmendmentForm" method="POST" action="" class="p-5 space-y-3.5 text-xs overflow-y-auto">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="amendment_type" class="block font-bold text-slate-700 mb-1">
                            Amendment Reason Type <span class="text-rose-500">*</span>
                        </label>
                        <select id="amendment_type" name="amendment_type" required
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white text-xs font-semibold">
                            @foreach (\App\Models\Bed2PlanAmendment::TYPES as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="amendment_reference_no" class="block font-bold text-slate-700 mb-1">
                            SARO / SAA / Realignment Memo No.
                        </label>
                        <input type="text" id="amendment_reference_no" name="reference_no" maxlength="120"
                            placeholder="e.g. SARO-BPI-2026-014"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                    <div>
                        <label for="amendment_target_mode" class="block font-bold text-slate-700 mb-1">Target Mode</label>
                        <select id="amendment_target_mode" name="target_mode" onchange="recalculateAmendmentSummary()"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white text-xs font-semibold">
                            <option value="cumulative">Cumulative (Sum of Months)</option>
                            <option value="maintained">Maintained / Recurring</option>
                        </select>
                    </div>
                    <div>
                        <label for="amendment_annual_target" class="block font-bold text-slate-700 mb-1">
                            Proposed Annual Target <span class="text-rose-500">*</span>
                        </label>
                        <input type="number" step="0.01" min="0" id="amendment_annual_target" name="annual_target" required
                            oninput="recalculateAmendmentSummary()"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono font-bold text-xs">
                    </div>
                    <div class="flex items-center gap-2">
                        <span id="amendmentBalanceBadge"
                            class="px-2.5 py-2 rounded-xl border text-[11px] font-bold w-full text-center bg-slate-50 border-slate-200 text-slate-600">
                            Balanced
                        </span>
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="font-bold text-slate-700">Proposed Monthly Milestone Targets (Jan&ndash;Dec)</span>
                        <button type="button" onclick="syncAmendmentAnnualFromMonths()"
                            class="text-[11px] font-bold text-emerald-700 hover:underline">
                            Auto-Compute Annual
                        </button>
                    </div>
                    <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                        @foreach ([1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'May',6=>'Jun',7=>'Jul',8=>'Aug',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dec'] as $mIdx => $mName)
                            <div>
                                <label for="amendment_m{{ $mIdx }}" class="block text-[10px] font-bold text-slate-500 uppercase mb-0.5">{{ $mName }}</label>
                                <input type="number" step="0.01" min="0" required
                                    id="amendment_m{{ $mIdx }}" name="m{{ $mIdx }}_target"
                                    oninput="recalculateAmendmentSummary()"
                                    class="amendment-month-input w-full px-2 py-1 rounded-lg border border-slate-200 bg-white font-mono text-xs text-center">
                            </div>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label for="amendment_justification" class="block font-bold text-slate-700 mb-1">
                        Formal Justification / Notes <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="amendment_justification" name="justification" required minlength="10" rows="3"
                        placeholder="Explain the budget modification, allotment realignment, or operational directive requiring baseline amendment..."
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" onclick="closeAmendmentModal()"
                        class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition text-xs">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold transition shadow-xs text-xs">
                        Submit Amendment Request
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openRolloverModal() {
            resetRolloverPreview();
            document.getElementById('rolloverModal').classList.remove('hidden');
        }

        function closeRolloverModal() {
            document.getElementById('rolloverModal').classList.add('hidden');
        }

        function resetRolloverPreview() {
            const box = document.getElementById('rolloverPreviewBox');
            if (box) {
                box.classList.add('hidden');
                box.innerHTML = '';
            }
        }

        async function runRolloverDryRun() {
            const form = document.getElementById('rolloverForm');
            const box = document.getElementById('rolloverPreviewBox');
            const btn = document.getElementById('rolloverPreviewBtn');
            if (!form || !box) return;

            const csrf = form.querySelector('input[name="_token"]')?.value || '';
            const payload = {
                year: form.querySelector('input[name="year"]')?.value,
                operating_unit_id: document.getElementById('rollover_ou_id')?.value,
                fund_source_id: document.getElementById('rollover_fs_id')?.value,
                copy_targets: document.getElementById('copy_targets')?.checked ? 1 : 0,
            };

            if (btn) btn.disabled = true;
            box.classList.remove('hidden');
            box.innerHTML = '<p class="text-indigo-700 font-bold">Computing rollover preview...</p>';

            try {
                const res = await fetch(@json(route('bed2-plans.rollover.preview')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify(payload),
                });
                const data = await res.json();
                if (!res.ok) {
                    box.innerHTML = `<p class="text-rose-700 font-bold">${data.message || 'Unable to preview rollover.'}</p>`;
                    return;
                }

                const listHtml = Array.isArray(data.sample_indicators) && data.sample_indicators.length > 0
                    ? '<ul class="list-disc pl-4 text-slate-600 space-y-0.5 mt-1">' + data.sample_indicators.map((n) => `<li>${n.replace(/</g, '&lt;')}</li>`).join('') + '</ul>'
                    : '';

                box.innerHTML = `
                    <div class="flex items-center justify-between font-bold text-indigo-950">
                        <span>Source: ${data.source_label}</span>
                        <span>${data.fund_source}</span>
                    </div>
                    <div class="flex items-center gap-3 pt-1">
                        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-extrabold">Will Create: ${data.will_create_count}</span>
                        <span class="px-2 py-0.5 rounded bg-slate-200 text-slate-700 font-bold">Skipped (Existing): ${data.already_exists_count}</span>
                    </div>
                    ${listHtml}
                `;
            } catch (e) {
                box.innerHTML = '<p class="text-rose-700 font-bold">Preview request failed.</p>';
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        function openAmendmentModalFromEl(btn) {
            const modal = document.getElementById('bed2AmendmentModal');
            const form = document.getElementById('bed2AmendmentForm');
            const subtitle = document.getElementById('amendmentModalSubtitle');
            if (!modal || !form || !btn) return;

            const currentVersion = parseInt(btn.dataset.version || '1', 10) || 1;
            const indicator = btn.dataset.indicator || 'BED-2 Indicator';
            const mode = btn.dataset.mode || 'cumulative';
            const annual = parseFloat(btn.dataset.annual || '0') || 0;
            let months = {};
            try {
                months = JSON.parse(btn.dataset.months || '{}');
            } catch (e) {
                months = {};
            }

            form.action = btn.dataset.action || '';
            if (subtitle) {
                subtitle.textContent = `v${currentVersion} → v${currentVersion + 1} • ${indicator}`;
            }

            const modeEl = document.getElementById('amendment_target_mode');
            const annualEl = document.getElementById('amendment_annual_target');
            if (modeEl) modeEl.value = mode;
            if (annualEl) annualEl.value = annual;

            for (let m = 1; m <= 12; m++) {
                const input = document.getElementById(`amendment_m${m}`);
                if (input) {
                    input.value = months[m] ?? 0;
                }
            }

            recalculateAmendmentSummary();
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeAmendmentModal() {
            const modal = document.getElementById('bed2AmendmentModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function syncAmendmentAnnualFromMonths() {
            const mode = document.getElementById('amendment_target_mode')?.value || 'cumulative';
            const annualEl = document.getElementById('amendment_annual_target');
            const values = [];
            for (let m = 1; m <= 12; m++) {
                values.push(parseFloat(document.getElementById(`amendment_m${m}`)?.value || '0') || 0);
            }
            if (!annualEl) return;
            const computed = mode === 'maintained'
                ? Math.max(...values, 0)
                : values.reduce((acc, v) => acc + v, 0);
            annualEl.value = Number(computed.toFixed(2));
            recalculateAmendmentSummary();
        }

        function recalculateAmendmentSummary() {
            const mode = document.getElementById('amendment_target_mode')?.value || 'cumulative';
            const annual = parseFloat(document.getElementById('amendment_annual_target')?.value || '0') || 0;
            const badge = document.getElementById('amendmentBalanceBadge');
            const values = [];
            for (let m = 1; m <= 12; m++) {
                values.push(parseFloat(document.getElementById(`amendment_m${m}`)?.value || '0') || 0);
            }
            if (!badge) return;

            if (mode === 'maintained') {
                const ok = annual <= 0
                    ? Math.abs(values.reduce((a, b) => a + b, 0)) < 0.01
                    : values.some((v) => Math.abs(v - annual) < 0.01) && values.every((v) => Math.abs(v) < 0.01 || Math.abs(v - annual) < 0.01);
                badge.textContent = ok ? 'Maintained Pattern Valid' : 'Check Monthly vs Annual';
                badge.className = ok
                    ? 'px-2.5 py-2 rounded-xl border text-[11px] font-bold w-full text-center bg-emerald-50 border-emerald-200 text-emerald-800'
                    : 'px-2.5 py-2 rounded-xl border text-[11px] font-bold w-full text-center bg-amber-50 border-amber-200 text-amber-800';
                return;
            }

            const sum = values.reduce((a, b) => a + b, 0);
            const diff = annual - sum;
            const balanced = Math.abs(diff) < 0.01;
            badge.textContent = balanced
                ? `Balanced (${sum.toFixed(2)})`
                : `Diff: ${diff > 0 ? '+' : ''}${diff.toFixed(2)}`;
            badge.className = balanced
                ? 'px-2.5 py-2 rounded-xl border text-[11px] font-bold w-full text-center bg-emerald-50 border-emerald-200 text-emerald-800'
                : 'px-2.5 py-2 rounded-xl border text-[11px] font-bold w-full text-center bg-rose-50 border-rose-200 text-rose-800';
        }
    </script>
@endsection
