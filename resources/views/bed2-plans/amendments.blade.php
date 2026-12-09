@extends('layouts.app')
@section('title', 'BED-2 Baseline Amendments & Version History')

@section('content')
    <div class="space-y-4">
        @php
            /** @var \App\Models\User $currentUser */
            $currentUser = auth()->user();
            $isExecutive = $currentUser->hasRole('higher-up');
            $isPmoAuthority = ! $isExecutive && ($currentUser->hasAnyRole(['superadmin', 'admin', 'evaluator']) || $currentUser->can('bed2.manage_all_units') || $currentUser->can('bed2.pmo_approve'));
            $isHeadAuthority = ! $isExecutive && ! $isPmoAuthority && ($currentUser->hasRole('ou-head') || $currentUser->can('bed2.head_endorse'));
        @endphp

        <!-- Header -->
        <div class="flex flex-col lg:flex-row justify-between lg:items-center gap-3">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl font-black text-slate-900 tracking-tight">BED-2 Baseline Amendments &amp; Version History</h2>
                    <span class="px-2 py-0.5 rounded-full text-[9.5px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200 uppercase">
                        FY {{ $year }}
                    </span>
                    @if ($filteredPlan)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200">
                            Indicator History: {{ $filteredPlan->performanceIndicator?->name }}
                        </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                    Formal mid-year realignment &amp; supplemental budget trail preserving original DBM baselines (v1) alongside revised targets (v2+).
                </p>
            </div>
            <div class="flex items-center gap-2">
                @if ($filteredPlan)
                    <a href="{{ route('bed2-plans.amendments.index', ['year' => $year]) }}"
                        class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs transition">
                        All Amendments
                    </a>
                @endif
                <a href="{{ route('bed2-plans.index', array_filter(['year' => $year, 'operating_unit_id' => $scopedOuId])) }}"
                    class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-extrabold text-xs transition">
                    &larr; Back to BED-2 Matrix
                </a>
            </div>
        </div>

        <!-- Filters & KPI Strip -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-3.5 shadow-2xs flex flex-col xl:flex-row xl:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('bed2-plans.amendments.index', array_filter(['year' => $year, 'operating_unit_id' => $scopedOuId, 'bed2_plan_id' => $planIdFilter])) }}"
                    class="px-3 py-1.5 rounded-xl border text-xs font-bold transition {{ $statusFilter === '' ? 'bg-slate-900 text-white border-slate-900' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100' }}">
                    Total: {{ $metrics['total'] }}
                </a>
                <a href="{{ route('bed2-plans.amendments.index', array_filter(['year' => $year, 'operating_unit_id' => $scopedOuId, 'bed2_plan_id' => $planIdFilter, 'status' => 'pending_head'])) }}"
                    class="px-3 py-1.5 rounded-xl border text-xs font-bold transition {{ $statusFilter === 'pending_head' ? 'bg-amber-600 text-white border-amber-600' : 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100' }}">
                    Pending Division: {{ $metrics['pending_head'] }}
                </a>
                <a href="{{ route('bed2-plans.amendments.index', array_filter(['year' => $year, 'operating_unit_id' => $scopedOuId, 'bed2_plan_id' => $planIdFilter, 'status' => 'head_endorsed'])) }}"
                    class="px-3 py-1.5 rounded-xl border text-xs font-bold transition {{ $statusFilter === 'head_endorsed' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-indigo-50 text-indigo-800 border-indigo-200 hover:bg-indigo-100' }}">
                    Awaiting PMO: {{ $metrics['head_endorsed'] }}
                </a>
                <a href="{{ route('bed2-plans.amendments.index', array_filter(['year' => $year, 'operating_unit_id' => $scopedOuId, 'bed2_plan_id' => $planIdFilter, 'status' => 'approved'])) }}"
                    class="px-3 py-1.5 rounded-xl border text-xs font-bold transition {{ $statusFilter === 'approved' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100' }}">
                    Approved: {{ $metrics['approved'] }}
                </a>
                <a href="{{ route('bed2-plans.amendments.index', array_filter(['year' => $year, 'operating_unit_id' => $scopedOuId, 'bed2_plan_id' => $planIdFilter, 'status' => 'rejected'])) }}"
                    class="px-3 py-1.5 rounded-xl border text-xs font-bold transition {{ $statusFilter === 'rejected' ? 'bg-rose-600 text-white border-rose-600' : 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100' }}">
                    Rejected: {{ $metrics['rejected'] }}
                </a>
            </div>

            <form method="GET" action="{{ route('bed2-plans.amendments.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
                @if ($statusFilter !== '')
                    <input type="hidden" name="status" value="{{ $statusFilter }}">
                @endif
                <select name="year" onchange="this.form.submit()"
                    class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 font-bold text-slate-700">
                    @foreach ($availableYears as $y)
                        <option value="{{ $y }}" @selected((int) $year === (int) $y)>FY {{ $y }}</option>
                    @endforeach
                </select>
                @if ($isPrivileged)
                    <select name="operating_unit_id" onchange="this.form.submit()"
                        class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 font-bold text-slate-700 max-w-[230px]">
                        <option value="">All Operating Units</option>
                        @foreach ($operatingUnits as $ou)
                            <option value="{{ $ou->id }}" @selected((int) $scopedOuId === (int) $ou->id)>
                                {{ $ou->code }} &mdash; {{ $ou->name }}
                            </option>
                        @endforeach
                    </select>
                @endif
            </form>
        </div>

        <!-- Amendments List -->
        <div class="space-y-3.5">
            @forelse ($amendments as $amendment)
                @php
                    $prev = $amendment->previous_snapshot ?? [];
                    $prop = $amendment->proposed_snapshot ?? [];
                    $delta = $amendment->annualDelta();
                    $canEndorseRow = $amendment->status === \App\Models\Bed2PlanAmendment::STATUS_PENDING_HEAD
                        && ($isPmoAuthority || ($isHeadAuthority && (int) $currentUser->operating_unit_id === (int) $amendment->operating_unit_id));
                    $canApproveRow = $amendment->isOpen() && $isPmoAuthority;
                    $canRejectRow = $amendment->isOpen()
                        && ($isPmoAuthority || ($isHeadAuthority && (int) $currentUser->operating_unit_id === (int) $amendment->operating_unit_id && $amendment->status === \App\Models\Bed2PlanAmendment::STATUS_PENDING_HEAD));
                @endphp
                <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden">
                    <div class="p-4 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-slate-50/40">
                        <div class="space-y-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded-md bg-indigo-600 text-white text-[10px] font-black">
                                    v{{ $amendment->from_version }} &rarr; v{{ $amendment->to_version }}
                                </span>
                                <span class="px-2 py-0.5 rounded-md border text-[10px] font-extrabold {{ $amendment->statusBadgeClass() }}">
                                    {{ $amendment->statusLabel() }}
                                </span>
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-bold">
                                    {{ $amendment->typeLabel() }}
                                </span>
                                <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-mono font-bold">
                                    {{ $amendment->operatingUnit?->code }}
                                </span>
                                @if ($amendment->fundSource)
                                    <span class="px-2 py-0.5 rounded-md bg-white text-slate-700 border border-slate-200 text-[10px] font-bold">
                                        [{{ $amendment->fundSource->code }}]
                                    </span>
                                @endif
                                @if ($amendment->reference_no)
                                    <span class="px-2 py-0.5 rounded-md bg-white text-indigo-700 border border-indigo-200 text-[10px] font-mono font-bold">
                                        Ref: {{ $amendment->reference_no }}
                                    </span>
                                @endif
                            </div>
                            <h3 class="text-sm font-extrabold text-slate-900">
                                {{ $amendment->bed2Plan?->performanceIndicator?->name ?? 'BED-2 Indicator' }}
                            </h3>
                            <p class="text-[11px] text-slate-500">
                                Requested by <strong class="text-slate-700">{{ $amendment->requestedBy?->name ?? 'Unknown' }}</strong>
                                on {{ $amendment->created_at?->format('M d, Y g:i A') }}
                                @if ($amendment->headEndorsedBy)
                                    &bull; Endorsed by <strong class="text-slate-700">{{ $amendment->headEndorsedBy->name }}</strong>
                                @endif
                                @if ($amendment->reviewedBy)
                                    &bull; Reviewed by <strong class="text-slate-700">{{ $amendment->reviewedBy->name }}</strong>
                                @endif
                            </p>
                        </div>

                        @if ($canEndorseRow || $canApproveRow || $canRejectRow)
                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                @if ($canEndorseRow)
                                    <form method="POST" action="{{ route('bed2-plans.amendments.endorse', $amendment) }}">
                                        @csrf
                                        <button type="submit"
                                            class="px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-xs transition shadow-xs">
                                            Endorse to PMO
                                        </button>
                                    </form>
                                @endif
                                @if ($canApproveRow)
                                    <form method="POST" action="{{ route('bed2-plans.amendments.approve', $amendment) }}">
                                        @csrf
                                        <button type="submit"
                                            class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs transition shadow-xs">
                                            Approve &amp; Apply v{{ $amendment->to_version }}
                                        </button>
                                    </form>
                                @endif
                                @if ($canRejectRow)
                                    <button type="button"
                                        onclick="openRejectAmendmentModal('{{ route('bed2-plans.amendments.reject', $amendment) }}', 'v{{ $amendment->from_version }} → v{{ $amendment->to_version }}')"
                                        class="px-3 py-1.5 rounded-xl border border-rose-200 bg-white hover:bg-rose-50 text-rose-700 font-bold text-xs transition">
                                        Reject
                                    </button>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="p-4 space-y-3 text-xs">
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-slate-700">
                            <span class="font-bold text-slate-900">Justification:</span>
                            <span class="whitespace-pre-line">{{ $amendment->justification }}</span>
                        </div>

                        @if ($amendment->review_remarks)
                            <div class="p-2.5 rounded-xl {{ $amendment->status === 'rejected' ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-emerald-50 border-emerald-200 text-emerald-900' }} border">
                                <span class="font-bold">Review Remarks:</span>
                                <span>{{ $amendment->review_remarks }}</span>
                            </div>
                        @endif

                        <!-- Side-by-side v1 vs v2 comparison -->
                        <div class="overflow-x-auto border border-slate-200 rounded-xl">
                            <table class="w-full text-[11px] border-collapse">
                                <thead>
                                    <tr class="bg-slate-100/90 text-slate-600 font-extrabold uppercase text-[9.5px]">
                                        <th class="py-1.5 px-2.5 text-left border-b border-r border-slate-200">Version</th>
                                        <th class="py-1.5 px-2.5 text-center border-b border-r border-slate-200">Mode</th>
                                        <th class="py-1.5 px-2.5 text-right border-b border-r border-slate-200">Annual</th>
                                        @foreach (['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'] as $mName)
                                            <th class="py-1.5 px-1.5 text-center border-b border-r last:border-r-0 border-slate-200">{{ $mName }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="bg-white text-slate-600 border-b border-slate-100">
                                        <td class="py-1.5 px-2.5 font-extrabold border-r border-slate-200 whitespace-nowrap">
                                            Baseline v{{ $amendment->from_version }}
                                        </td>
                                        <td class="py-1.5 px-2.5 text-center border-r border-slate-200 uppercase text-[10px]">
                                            {{ $prev['target_mode'] ?? 'cumulative' }}
                                        </td>
                                        <td class="py-1.5 px-2.5 text-right font-mono font-bold border-r border-slate-200">
                                            {{ number_format((float) ($prev['annual_target'] ?? 0), 2) }}
                                        </td>
                                        @for ($m = 1; $m <= 12; $m++)
                                            <td class="py-1.5 px-1.5 text-center font-mono border-r last:border-r-0 border-slate-200">
                                                {{ number_format((float) ($prev["m{$m}_target"] ?? 0), 0) }}
                                            </td>
                                        @endfor
                                    </tr>
                                    <tr class="bg-indigo-50/40 text-slate-900">
                                        <td class="py-1.5 px-2.5 font-extrabold text-indigo-800 border-r border-slate-200 whitespace-nowrap">
                                            Proposed v{{ $amendment->to_version }}
                                        </td>
                                        <td class="py-1.5 px-2.5 text-center border-r border-slate-200 uppercase text-[10px] font-bold">
                                            {{ $prop['target_mode'] ?? 'cumulative' }}
                                        </td>
                                        <td class="py-1.5 px-2.5 text-right font-mono font-black border-r border-slate-200 whitespace-nowrap">
                                            <span>{{ number_format((float) ($prop['annual_target'] ?? 0), 2) }}</span>
                                            @if (abs($delta) >= 0.01)
                                                <span class="ml-1 text-[9.5px] font-bold {{ $delta > 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                                    ({{ $delta > 0 ? '+' : '' }}{{ number_format($delta, 2) }})
                                                </span>
                                            @endif
                                        </td>
                                        @for ($m = 1; $m <= 12; $m++)
                                            @php
                                                $oldVal = (float) ($prev["m{$m}_target"] ?? 0);
                                                $newVal = (float) ($prop["m{$m}_target"] ?? 0);
                                                $changed = abs($newVal - $oldVal) >= 0.01;
                                            @endphp
                                            <td class="py-1.5 px-1.5 text-center font-mono border-r last:border-r-0 border-slate-200 {{ $changed ? 'bg-amber-100/80 font-extrabold text-amber-950' : '' }}">
                                                {{ number_format($newVal, 0) }}
                                            </td>
                                        @endfor
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-500 text-xs">
                    No BED-2 baseline amendments found for the selected filters.
                </div>
            @endforelse
        </div>

        @if ($amendments->hasPages())
            <div>{{ $amendments->links() }}</div>
        @endif
    </div>

    <!-- Reject Amendment Modal -->
    <div id="rejectAmendmentModal"
        onclick="if (event.target === this) closeRejectAmendmentModal()"
        class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900">Reject Baseline Amendment</h3>
                    <p id="rejectAmendmentSubtitle" class="text-[11px] text-slate-500 mt-0.5"></p>
                </div>
                <button type="button" onclick="closeRejectAmendmentModal()"
                    class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
            </div>
            <form id="rejectAmendmentForm" method="POST" action="" class="p-5 space-y-3 text-xs">
                @csrf
                <div>
                    <label for="rejectAmendmentRemarks" class="block font-bold text-slate-700 mb-1">
                        Rejection Reason <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="rejectAmendmentRemarks" name="review_remarks" required rows="3"
                        placeholder="State why the baseline amendment request cannot be approved..."
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeRejectAmendmentModal()"
                        class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-extrabold transition">
                        Reject Amendment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openRejectAmendmentModal(actionUrl, subtitle) {
            const modal = document.getElementById('rejectAmendmentModal');
            const form = document.getElementById('rejectAmendmentForm');
            const sub = document.getElementById('rejectAmendmentSubtitle');
            if (!modal || !form) return;
            form.action = actionUrl;
            if (sub) sub.textContent = subtitle || '';
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeRejectAmendmentModal() {
            const modal = document.getElementById('rejectAmendmentModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    </script>
@endsection
