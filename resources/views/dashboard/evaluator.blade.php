@extends('layouts.app')
@section('title', 'PMO Evaluator Workspace')

@section('content')
    @php
        $cycleStart = $activeCycle ? \Illuminate\Support\Carbon::parse($activeCycle->window_start) : null;
        $cycleEnd = $activeCycle ? \Illuminate\Support\Carbon::parse($activeCycle->window_end) : null;
    @endphp

    <div class="space-y-5">
        <!-- Hero Briefing Bar -->
        <div
            class="bg-gradient-to-r from-slate-900 via-botanic-950 to-slate-900 p-6 rounded-2xl text-white shadow-lg relative overflow-hidden flex flex-col justify-between gap-5">
            <div class="absolute -right-8 -bottom-8 w-64 h-64 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none">
            </div>

            <div class="flex items-center justify-between relative z-10">
                <div
                    class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-500/20 text-emerald-300 text-[11px] font-bold">
                    <span>🔍</span> PMO Performance Evaluation Desk
                </div>
                @if ($activeCycle)
                    <a href="{{ route('admin.reporting-periods.index') }}"
                        class="flex items-center gap-3 bg-white/10 hover:bg-white/20 backdrop-blur-md px-3.5 py-1.5 rounded-xl border border-white/10 text-xs transition">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                        <span class="text-slate-300">Reporting Cycle:</span>
                        <span class="font-bold text-emerald-400">{{ $activeCycle->name }}</span>
                        <span class="text-slate-400">&bull;</span>
                        @if ($now->lt($cycleStart))
                            <span class="text-sky-300 font-medium">Opens in
                                {{ $now->diffForHumans($cycleStart, ['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}</span>
                        @elseif ($now->between($cycleStart, $cycleEnd))
                            <span class="text-white font-medium">Closes in
                                {{ $now->diffForHumans($cycleEnd, ['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}</span>
                        @else
                            <span class="text-rose-300 font-medium">Closed</span>
                        @endif
                    </a>
                @else
                    <a href="{{ route('admin.reporting-periods.index') }}"
                        class="flex items-center gap-2 bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 border border-rose-500/30 px-3.5 py-1.5 rounded-xl text-xs font-bold transition">
                        <span>⚠️ No Active Cycle Set</span>
                        <span class="text-white font-medium underline ml-1">Configure &rarr;</span>
                    </a>
                @endif
            </div>

            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 relative z-10 pt-1">
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight">Performance Review & Validation Center</h2>
                    <p class="text-xs text-slate-300 mt-1 max-w-2xl">
                        Review and certify division monthly physical submissions, verify BED-2 target baselines, and
                        analyze slippages for FY {{ $currentYear }}.
                    </p>
                </div>

                <div class="flex items-center gap-3 shrink-0">
                    <div class="text-right">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Validation Queue</p>
                        <p class="text-base font-extrabold text-amber-400">{{ $pendingPmoBedCount }} BED-2 Pending</p>
                    </div>
                    <div class="w-px h-8 bg-white/20"></div>
                    <div class="text-right">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Approved Baselines</p>
                        <p class="text-base font-extrabold text-emerald-400">{{ $approvedPlansCount }} BED-2</p>
                    </div>
                </div>
            </div>
        </div>

        @include('dashboard.partials._analytics-control-bar', [
            'routeName' => 'evaluator.dashboard',
            'barTitle' => 'Evaluator Data Control Bar',
        ])

        <!-- Metric Tiles -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Awaiting PMO Sign-off</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-amber-50 border border-amber-200/60 flex items-center justify-center text-amber-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-amber-600 tracking-tight">{{ $pendingPmoBedCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-amber-700 font-bold bg-amber-50 px-2 py-0.5 rounded-lg">Chief Endorsed</span>
                        <a href="{{ route('bed2-plans.index') }}" class="text-emerald-700 font-bold hover:underline">Batch Sign-off &rarr;</a>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Validated & Approved</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-emerald-50 border border-emerald-200/60 flex items-center justify-center text-emerald-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-emerald-600 tracking-tight">{{ $approvedPlansCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded-lg">{{ $clearedOUsCount }} / {{ $totalOUs }} OUs</span>
                        <span class="text-slate-400">Approved Baseline</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Returned for Revision</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-rose-50 border border-rose-200/60 flex items-center justify-center text-rose-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-rose-600 tracking-tight">{{ $returnedPlansCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-rose-700 font-bold bg-rose-50 px-2 py-0.5 rounded-lg">Revision Required</span>
                        <span class="text-slate-400">With Divisions</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Active Divisions</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-blue-50 border border-blue-200/60 flex items-center justify-center text-blue-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ $totalOUs }} <span
                            class="text-sm font-semibold text-slate-400">OUs</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-blue-700 font-bold bg-blue-50 px-2 py-0.5 rounded-lg">FY {{ $currentYear }}</span>
                        <span class="text-slate-400">{{ $totalPlansCount }} Total Plans</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- BED-2 Whole Submissions Awaiting PMO Approval Section -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row justify-between sm:items-center gap-3">
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h3 class="font-extrabold text-base text-slate-900">BED-2 Baselines Awaiting PMO Approval</h3>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-black {{ $pendingPmoSubmissions->isNotEmpty() ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' }}">
                            {{ $pendingPmoSubmissions->count() }} {{ $pendingPmoSubmissions->count() === 1 ? 'Submission' : 'Submissions' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-400 mt-0.5">Whole-unit FY {{ $currentYear }} physical target submissions endorsed by Division Heads, ready for batch PMO approval.</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('bed2-plans.index', ['year' => $currentYear, 'status' => 'head_approved']) }}"
                        class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-sm transition whitespace-nowrap">
                        Open Batch Approval Console &rarr;
                    </a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="bg-slate-50/80 text-slate-400 uppercase tracking-wider font-extrabold border-b border-slate-100">
                        <tr>
                            <th class="p-4">Operating Unit</th>
                            <th class="p-4">BED-2 Submission Scope</th>
                            <th class="p-4 text-right">Total Annual Target</th>
                            <th class="p-4 text-center">Validation</th>
                            <th class="p-4">Endorsed By</th>
                            <th class="p-4 text-right">Batch Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($pendingPmoSubmissions as $submission)
                            @php
                                $ou = $submission['operating_unit'];
                                $subYear = $submission['year'];
                                $subFundSource = $submission['fund_source'] ?? null;
                                $subFundSourceId = $submission['fund_source_id'] ?? null;
                                $isBalanced = $submission['is_balanced'];
                                $hasComments = $submission['has_comments'] ?? false;
                                $commentCount = $submission['comment_count'] ?? 0;
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="p-4 align-middle">
                                    <div class="font-extrabold text-slate-900 text-[13px]">{{ $ou?->name ?? 'Operating Unit' }}</div>
                                    <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                                        @if ($ou?->code)
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-800">
                                                {{ $ou->code }}
                                            </span>
                                        @endif
                                        @if ($subFundSource)
                                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-indigo-100 text-indigo-800 border border-indigo-200">
                                                {{ $subFundSource->code }}
                                            </span>
                                        @endif
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600">
                                            FY {{ $subYear }}
                                        </span>
                                    </div>
                                </td>
                                <td class="p-4 align-middle">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60">
                                            {{ $submission['pap_count'] }} {{ $submission['pap_count'] === 1 ? 'PAP' : 'PAPs' }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-slate-100 text-slate-700">
                                            {{ $submission['indicator_count'] }} {{ $submission['indicator_count'] === 1 ? 'Indicator' : 'Indicators' }}
                                        </span>
                                    </div>
                                    @if (! empty($submission['pap_codes']))
                                        <p class="text-[11px] text-slate-500 mt-1 line-clamp-1 font-medium">
                                            {{ implode(' • ', array_slice($submission['pap_codes'], 0, 3)) }}@if (count($submission['pap_codes']) > 3) +{{ count($submission['pap_codes']) - 3 }} more @endif
                                        </p>
                                    @endif
                                </td>
                                <td class="p-4 align-middle text-right">
                                    <span class="font-mono font-extrabold text-slate-900 text-sm">
                                        {{ number_format($submission['total_annual_target'], 2) }}
                                    </span>
                                    <p class="text-[10px] text-slate-400 mt-0.5">Combined unit target</p>
                                </td>
                                <td class="p-4 align-middle text-center">
                                    <div class="inline-flex flex-col items-center gap-1">
                                        @if ($isBalanced)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10.5px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200/80">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                Balanced
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10.5px] font-extrabold bg-rose-50 text-rose-700 border border-rose-200/80">
                                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                                {{ $submission['unbalanced_count'] }} Unbalanced
                                            </span>
                                        @endif
                                        @if ($hasComments)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                💬 {{ $commentCount > 0 ? "{$commentCount} Comment(s)" : 'Comment Attached' }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="p-4 align-middle text-slate-600">
                                    <div class="font-bold text-slate-800">{{ $submission['endorsed_by'] }}</div>
                                    <span class="text-[10px] text-slate-400">{{ $submission['endorsed_at']?->format('M d, Y') }}</span>
                                </td>
                                <td class="p-4 align-middle text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('bed2-plans.index', array_filter(['year' => $subYear, 'operating_unit_id' => $ou?->id, 'fund_source_id' => $subFundSourceId])) }}"
                                            class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition whitespace-nowrap">
                                            Inspect BED-2
                                        </a>
                                        @if ($ou)
                                            <button type="button"
                                                onclick="openEvaluatorReturnModal('{{ $ou->id }}', '{{ e($ou->name) }}', '{{ $subYear }}', '{{ $subFundSourceId }}', '{{ e($subFundSource?->code ?? 'GAA') }}')"
                                                class="px-3 py-1.5 rounded-xl bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 font-bold text-xs transition whitespace-nowrap">
                                                Return
                                            </button>
                                            <form action="{{ route('bed2-plans.batch-pmo-approve') }}" method="POST" class="inline"
                                                data-confirm="Officially approve and lock the entire FY {{ $subYear }} ({{ $subFundSource?->code ?? 'GAA' }}) BED-2 baseline for {{ $ou->name }}?"
                                                data-confirm-title="Approve & Lock Whole BED-2"
                                                data-confirm-button="Approve & Lock BED-2"
                                                data-confirm-tone="emerald">
                                                @csrf
                                                <input type="hidden" name="year" value="{{ $subYear }}">
                                                <input type="hidden" name="operating_unit_id" value="{{ $ou->id }}">
                                                @if ($subFundSourceId)
                                                    <input type="hidden" name="fund_source_id" value="{{ $subFundSourceId }}">
                                                @endif
                                                <button type="submit"
                                                    @if (! $isBalanced || $hasComments) disabled title="{{ ! $isBalanced ? 'Cannot approve: One or more indicators have unbalanced monthly targets.' : 'Cannot approve: Active review comments are present. Inspect and clear comments or return the BED-2 first.' }}" @endif
                                                    class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-sm transition whitespace-nowrap disabled:opacity-40 disabled:cursor-not-allowed">
                                                    Approve BED-2
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-8 text-center text-slate-500">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-2">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </div>
                                    <p class="font-extrabold text-xs text-slate-800">No BED-2 Submissions Awaiting PMO Approval</p>
                                    <p class="text-[11px] text-slate-400 mt-0.5">All endorsed submissions have been processed or divisions are still preparing drafts.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Batch Return Modal for PMO Evaluator Dashboard -->
        <div id="evaluatorReturnModal"
            class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Return BED-2 Submission for Revision</h3>
                        <p id="evaluatorReturnSubtitle" class="text-[11px] text-slate-500 mt-0.5"></p>
                    </div>
                    <button type="button" onclick="closeEvaluatorReturnModal()"
                        class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
                </div>

                <form method="POST" action="{{ route('bed2-plans.batch-return') }}" class="p-5 space-y-3 text-xs">
                    @csrf
                    <input type="hidden" name="year" id="evaluatorReturnYear" value="{{ $currentYear }}">
                    <input type="hidden" name="operating_unit_id" id="evaluatorReturnOuId" value="">
                    <input type="hidden" name="fund_source_id" id="evaluatorReturnFundSourceId" value="">

                    <div>
                        <label for="evaluatorReturnRemarks" class="block font-bold text-slate-700 mb-1">
                            Revision Remarks / Instructions <span class="text-rose-500">*</span>
                        </label>
                        <textarea id="evaluatorReturnRemarks" name="remarks" required rows="3"
                            placeholder="Explain adjustments required before PMO approval..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500/30 focus:border-rose-400 transition"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" onclick="closeEvaluatorReturnModal()"
                            class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition text-xs">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-4 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-extrabold transition rounded-xl text-xs">
                            Return Entire BED-2
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openEvaluatorReturnModal(ouId, ouName, year, fundSourceId = '', fundSourceCode = '') {
                document.getElementById('evaluatorReturnOuId').value = ouId;
                document.getElementById('evaluatorReturnYear').value = year;
                document.getElementById('evaluatorReturnFundSourceId').value = fundSourceId || '';
                const fsLabel = fundSourceCode ? ` • ${fundSourceCode}` : '';
                document.getElementById('evaluatorReturnSubtitle').textContent = `${ouName} • FY ${year}${fsLabel}`;
                const modal = document.getElementById('evaluatorReturnModal');
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                setTimeout(() => document.getElementById('evaluatorReturnRemarks')?.focus(), 20);
            }

            function closeEvaluatorReturnModal() {
                const modal = document.getElementById('evaluatorReturnModal');
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        </script>

        <!-- Monthly Accomplishment Reports Awaiting PMO Validation -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row justify-between sm:items-center gap-3">
                <div>
                    <h3 class="font-extrabold text-base text-slate-900">Monthly Accomplishment Reports Queue</h3>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Division monthly physical accomplishments &amp; RCA awaiting PMO validation ({{ $evaluatedMonthlyCount }} validated for FY {{ $currentYear }}).
                    </p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $pendingMonthlyReports->count() }} Pending
                    </span>
                    <a href="{{ route('monthly-reports.index', ['year' => $currentYear]) }}"
                        class="px-3 py-1 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-bold text-xs transition">
                        Open Monthly Matrix &rarr;
                    </a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50/80 text-slate-400 uppercase tracking-wider font-extrabold border-b border-slate-100">
                        <tr>
                            <th class="p-4">Operating Unit</th>
                            <th class="p-4">Reporting Month</th>
                            <th class="p-4">Workflow Stage</th>
                            <th class="p-4">Submitted / Endorsed</th>
                            <th class="p-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($pendingMonthlyReports as $monthly)
                            <tr class="hover:bg-slate-50/60 transition">
                                <td class="p-4">
                                    <div class="font-extrabold text-slate-900">{{ $monthly->operatingUnit->name ?? 'Operating Unit' }}</div>
                                    <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600">{{ $monthly->operatingUnit->code ?? 'OU' }}</span>
                                        @if ($monthly->fundSource)
                                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-indigo-100 text-indigo-800 border border-indigo-200">{{ $monthly->fundSource->code }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="p-4 font-bold text-slate-800">
                                    {{ \Carbon\Carbon::create()->month((int) $monthly->month)->format('F') }} {{ $monthly->year }}
                                </td>
                                <td class="p-4">
                                    @if ($monthly->status === 'head_approved')
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-indigo-100 text-indigo-800">
                                            Endorsed by Head — Ready for PMO
                                        </span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-amber-100 text-amber-800">
                                            Submitted (Awaiting Head)
                                        </span>
                                    @endif
                                </td>
                                <td class="p-4 text-slate-500">
                                    <div>Encoder: <span class="font-semibold text-slate-700">{{ $monthly->submittedBy->name ?? '—' }}</span></div>
                                    @if ($monthly->headApprovedBy)
                                        <div class="text-[11px]">Head: <span class="font-semibold text-slate-700">{{ $monthly->headApprovedBy->name }}</span></div>
                                    @endif
                                </td>
                                <td class="p-4 text-right">
                                    <a href="{{ route('monthly-reports.index', array_filter(['year' => $monthly->year, 'month' => $monthly->month, 'operating_unit_id' => $monthly->operating_unit_id, 'fund_source_id' => $monthly->fund_source_id])) }}"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-[11px] transition">
                                        Validate &rarr;
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-6 text-center text-slate-400">
                                    No monthly accomplishment reports currently awaiting PMO validation for FY {{ $currentYear }}.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 14-OU x 12-Month Compliance Grid -->
        @include('dashboard.partials._ou-compliance-grid')

        <!-- Executive & Evaluator Visual Analytics Charts -->
        @include('dashboard.partials._analytics-charts')

        <!-- Bureau-Wide Monthly Physical Rollup & RCA Summary -->
        @include('dashboard.partials._bureau-monthly-rollup')

        <!-- Operating Units Submission Overview Table -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row justify-between sm:items-center gap-3">
                <div>
                    <h3 class="font-extrabold text-base text-slate-900">Bureau Division Target Status Overview</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Tracking BED-2 target baseline coverage across all {{ $totalOUs }} operating units.</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="bg-slate-50/80 text-slate-400 uppercase tracking-wider font-extrabold border-b border-slate-100">
                        <tr>
                            <th class="p-4">Operating Unit</th>
                            <th class="p-4 text-center">Indicators</th>
                            <th class="p-4 text-center">Approved</th>
                            <th class="p-4 text-center">Pending PMO</th>
                            <th class="p-4 text-center">Draft / Other</th>
                            <th class="p-4 text-right">BED-2 Baseline Status</th>
                            <th class="p-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($operatingUnits as $unit)
                            <tr class="hover:bg-slate-50/60 transition">
                                <td class="p-4">
                                    <div class="font-extrabold text-slate-900">{{ $unit->name }}</div>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600">{{ $unit->code }}</span>
                                </td>
                                <td class="p-4 text-center font-bold text-slate-800">{{ $unit->total_plans_count }}</td>
                                <td class="p-4 text-center font-extrabold text-emerald-600">{{ $unit->approved_plans_count }}</td>
                                <td class="p-4 text-center font-extrabold text-amber-600">{{ $unit->pending_pmo_count }}</td>
                                <td class="p-4 text-center font-bold text-slate-500">{{ $unit->draft_plans_count + $unit->returned_plans_count }}</td>
                                <td class="p-4 text-right">
                                    @if ($unit->approved_plans_count > 0 && $unit->approved_plans_count === $unit->total_plans_count)
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-emerald-100 text-emerald-800">
                                            Fully Approved
                                        </span>
                                    @elseif ($unit->pending_pmo_count > 0)
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-amber-100 text-amber-800">
                                            Endorsed to PMO
                                        </span>
                                    @elseif ($unit->pending_head_count > 0)
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-indigo-100 text-indigo-800">
                                            With Division Head
                                        </span>
                                    @elseif ($unit->total_plans_count > 0)
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-blue-100 text-blue-800">
                                            Drafting
                                        </span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-slate-100 text-slate-500">
                                            No Targets Encoded
                                        </span>
                                    @endif
                                </td>
                                <td class="p-4 text-right">
                                    <a href="{{ route('bed2-plans.index', ['operating_unit_id' => $unit->id]) }}"
                                        class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                                        Inspect &rarr;
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

    </div>
@endsection
