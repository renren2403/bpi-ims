@extends('layouts.app')
@section('title', 'Reporting Period Unlock Requests')

@section('content')
    <div class="space-y-4">
        <!-- Header & Request Action -->
        <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3">
            <div>
                <h2 class="text-xl font-black text-slate-900 tracking-tight">Unlock Requests</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Formal time-boxed requests to reopen closed or locked monthly accomplishment reporting cycles.
                </p>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('monthly-reports.index') }}"
                    class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs shadow-2xs transition">
                    Monthly Reports
                </a>
                @if ($canCreateRequest)
                    <button type="button" onclick="openCreateUnlockModal()"
                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-xs shadow-emerald-600/20 transition inline-flex items-center gap-1.5">
                        <span>+ Request Unlock</span>
                    </button>
                @endif
            </div>
        </div>

        <!-- KPI Filter Strip -->
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('unlock-requests.index', array_filter(['operating_unit_id' => $ouFilter])) }}"
                class="px-3.5 py-1.5 rounded-xl border text-xs font-bold transition flex items-center gap-2 {{ $statusFilter === '' ? 'bg-white border-emerald-500 ring-2 ring-emerald-500/20 shadow-2xs text-slate-900' : 'bg-white border-slate-200 text-slate-600 hover:border-slate-300' }}">
                <span class="w-2 h-2 rounded-full bg-slate-400"></span>
                <span class="text-[10px] uppercase tracking-wider">All</span>
                <span class="font-mono font-black text-slate-900">{{ $metrics['total'] }}</span>
            </a>

            <a href="{{ route('unlock-requests.index', array_filter(['status' => 'pending', 'operating_unit_id' => $ouFilter])) }}"
                class="px-3.5 py-1.5 rounded-xl border text-xs font-bold transition flex items-center gap-2 {{ $statusFilter === 'pending' ? 'bg-amber-50 border-amber-500 ring-2 ring-amber-500/20 shadow-2xs text-amber-900' : 'bg-white border-slate-200 text-amber-800 hover:border-amber-300' }}">
                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                <span class="text-[10px] uppercase tracking-wider">Pending PMO</span>
                <span class="font-mono font-black">{{ $metrics['pending'] }}</span>
            </a>

            <a href="{{ route('unlock-requests.index', array_filter(['status' => 'approved', 'operating_unit_id' => $ouFilter])) }}"
                class="px-3.5 py-1.5 rounded-xl border text-xs font-bold transition flex items-center gap-2 {{ $statusFilter === 'approved' ? 'bg-emerald-50 border-emerald-500 ring-2 ring-emerald-500/20 shadow-2xs text-emerald-900' : 'bg-white border-slate-200 text-emerald-800 hover:border-emerald-300' }}">
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                <span class="text-[10px] uppercase tracking-wider">Approved</span>
                <span class="font-mono font-black">{{ $metrics['approved'] }}</span>
            </a>

            <a href="{{ route('unlock-requests.index', array_filter(['status' => 'rejected', 'operating_unit_id' => $ouFilter])) }}"
                class="px-3.5 py-1.5 rounded-xl border text-xs font-bold transition flex items-center gap-2 {{ $statusFilter === 'rejected' ? 'bg-rose-50 border-rose-500 ring-2 ring-rose-500/20 shadow-2xs text-rose-900' : 'bg-white border-slate-200 text-rose-800 hover:border-rose-300' }}">
                <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                <span class="text-[10px] uppercase tracking-wider">Declined</span>
                <span class="font-mono font-black">{{ $metrics['rejected'] }}</span>
            </a>

            @if ($canViewAll)
                <form method="GET" action="{{ route('unlock-requests.index') }}" class="ml-auto">
                    @if ($statusFilter !== '')
                        <input type="hidden" name="status" value="{{ $statusFilter }}">
                    @endif
                    <select name="operating_unit_id" onchange="this.form.submit()"
                        class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500">
                        <option value="">All Operating Units</option>
                        @foreach ($operatingUnits as $ou)
                            <option value="{{ $ou->id }}" {{ (int) $ouFilter === (int) $ou->id ? 'selected' : '' }}>
                                {{ $ou->name }} ({{ $ou->code }})
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        <!-- Requests Table -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50/90 text-slate-500 uppercase tracking-wider font-extrabold text-[10px] border-b border-slate-200">
                        <tr>
                            <th class="p-4">Operating Unit</th>
                            <th class="p-4">Reporting Cycle</th>
                            <th class="p-4">Requested By</th>
                            <th class="p-4 min-w-[240px]">Justification / Reason</th>
                            <th class="p-4 text-center">Status &amp; Window</th>
                            <th class="p-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($unlockRequests as $req)
                            @php
                                $report = $req->monthlyReport;
                                $reqMonthLabel = $report ? ($months[$report->month] ?? "Month {$report->month}") . " {$report->year}" : 'Monthly Report';
                                $isExpired = $req->status === 'approved' && $req->expires_at && $req->expires_at->isPast();
                            @endphp
                            <tr class="hover:bg-slate-50/60 transition align-middle">
                                <td class="p-4">
                                    <div class="font-extrabold text-slate-900">{{ $req->operatingUnit?->name }}</div>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600">
                                        {{ $req->operatingUnit?->code }}
                                    </span>
                                </td>
                                <td class="p-4">
                                    <div class="font-extrabold text-slate-900">{{ $reqMonthLabel }}</div>
                                    <div class="flex items-center gap-1.5 mt-0.5 flex-wrap">
                                        @if ($report?->fundSource)
                                            <span class="px-1.5 py-0.2 rounded text-[9.5px] font-black bg-indigo-50 text-indigo-800 border border-indigo-200">
                                                {{ $report->fundSource->code }}
                                            </span>
                                        @endif
                                        <span class="text-[10.5px] text-slate-400">
                                            Report Status: {{ ucfirst(str_replace('_', ' ', $report?->status ?? 'draft')) }}
                                        </span>
                                    </div>
                                </td>
                                <td class="p-4">
                                    <div class="font-bold text-slate-800">{{ $req->requestedBy?->name ?? 'User' }}</div>
                                    <span class="text-[10.5px] text-slate-400">{{ $req->created_at?->format('M d, Y g:i A') }}</span>
                                </td>
                                <td class="p-4 text-slate-700">
                                    <p class="leading-relaxed">{{ $req->reason }}</p>
                                    @if ($req->review_remarks)
                                        <p class="text-[10.5px] text-slate-500 mt-1 italic">
                                            PMO Note: {{ $req->review_remarks }}
                                        </p>
                                    @endif
                                </td>
                                <td class="p-4 text-center">
                                    @if ($req->status === 'pending')
                                        <span class="px-2.5 py-1 rounded-full text-[10.5px] font-extrabold bg-amber-50 text-amber-800 border border-amber-200">
                                            Pending Review
                                        </span>
                                    @elseif ($req->status === 'approved')
                                        <div class="inline-flex flex-col items-center gap-1">
                                            <span class="px-2.5 py-1 rounded-full text-[10.5px] font-extrabold {{ $isExpired ? 'bg-slate-100 text-slate-500 border border-slate-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                                {{ $isExpired ? 'Approved (Expired)' : 'Unlocked' }}
                                            </span>
                                            @if ($req->expires_at)
                                                <span class="text-[10px] text-slate-500">
                                                    Until {{ $req->expires_at->format('M d, g:i A') }}
                                                </span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full text-[10.5px] font-extrabold bg-rose-50 text-rose-700 border border-rose-200">
                                            Declined
                                        </span>
                                    @endif
                                </td>
                                <td class="p-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        @if ($report)
                                            <a href="{{ route('monthly-reports.index', array_filter(['year' => $report->year, 'month' => $report->month, 'operating_unit_id' => $req->operating_unit_id, 'fund_source_id' => $report->fund_source_id])) }}"
                                                class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                                                Open Sheet
                                            </a>
                                        @endif

                                        @if ($isPmoReviewer && $req->status === 'pending')
                                            <button type="button"
                                                onclick="openApproveUnlockModal('{{ route('unlock-requests.approve', $req) }}', '{{ e($req->operatingUnit?->name . ' • ' . $reqMonthLabel) }}')"
                                                class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs transition shadow-2xs">
                                                Approve
                                            </button>
                                            <button type="button"
                                                onclick="openRejectUnlockModal('{{ route('unlock-requests.reject', $req) }}', '{{ e($req->operatingUnit?->name . ' • ' . $reqMonthLabel) }}')"
                                                class="px-3 py-1.5 rounded-xl bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 font-bold text-xs transition">
                                                Decline
                                            </button>
                                        @elseif ($isPmoReviewer && $req->status === 'approved' && ! $isExpired)
                                            <form method="POST" action="{{ route('unlock-requests.revoke', $req) }}" class="inline"
                                                data-confirm="Revoke this active unlock override early? The division will immediately lose edit access on this closed period."
                                                data-confirm-title="Revoke Unlock Override"
                                                data-confirm-button="Revoke Now"
                                                data-confirm-tone="rose">
                                                @csrf
                                                <button type="submit"
                                                    class="px-3 py-1.5 rounded-xl bg-white border border-rose-200 hover:bg-rose-50 text-rose-700 font-bold text-xs transition">
                                                    Revoke Early
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-10 text-center text-slate-500">
                                    <p class="font-extrabold text-xs text-slate-800">No Unlock Requests Found</p>
                                    <p class="text-[11px] text-slate-400 mt-0.5">
                                        Use "+ Request Unlock" when you need to encode or revise a closed or already-locked monthly cycle.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($unlockRequests->hasPages())
                <div class="px-4 py-3 border-t border-slate-100 bg-slate-50/40 text-xs">
                    {{ $unlockRequests->links() }}
                </div>
            @endif
        </div>
    </div>

    @if ($canCreateRequest)
        <!-- Create Unlock Request Modal -->
        <div id="createUnlockModal"
            class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-sm font-extrabold text-slate-900">Request Reporting Period Unlock</h3>
                    <button type="button" onclick="closeModal('createUnlockModal')"
                        class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
                </div>
                <form method="POST" action="{{ route('unlock-requests.store') }}" class="p-5 space-y-3 text-xs">
                    @csrf
                    @if ($canViewAll)
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Operating Unit</label>
                            <select name="operating_unit_id" required
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 font-semibold text-xs">
                                @foreach ($operatingUnits as $ou)
                                    <option value="{{ $ou->id }}" {{ (int) $ouFilter === (int) $ou->id ? 'selected' : '' }}>
                                        {{ $ou->name }} ({{ $ou->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Funding Source</label>
                        <select name="fund_source_id" required
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 font-semibold text-xs">
                            @foreach ($fundSources as $fs)
                                <option value="{{ $fs->id }}" {{ (int) $defaultFundSourceId === (int) $fs->id ? 'selected' : '' }}>
                                    [{{ $fs->code }}] {{ $fs->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Fiscal Year</label>
                            <input type="number" name="year" value="{{ $defaultYear }}" min="2020" max="2099" required
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 font-bold text-xs">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Month</label>
                            <select name="month" required
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 font-bold text-xs">
                                @foreach ($months as $mNum => $mLabel)
                                    <option value="{{ $mNum }}" {{ $defaultMonth === $mNum ? 'selected' : '' }}>
                                        {{ $mLabel }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Reason for Unlock Request <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="3" required minlength="5"
                            placeholder="Explain why the closed/locked reporting cycle needs to be reopened..."
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white text-xs"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" onclick="closeModal('createUnlockModal')"
                            class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold transition">
                            Submit Request
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($isPmoReviewer)
        <!-- Approve Unlock Modal -->
        <div id="approveUnlockModal"
            class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Approve Unlock Request</h3>
                        <p id="approveUnlockSubtitle" class="text-[11px] text-slate-500 mt-0.5"></p>
                    </div>
                    <button type="button" onclick="closeModal('approveUnlockModal')"
                        class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
                </div>
                <form id="approveUnlockForm" method="POST" class="p-5 space-y-3 text-xs">
                    @csrf
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Unlock Duration Window</label>
                        <select name="duration_hours"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 font-bold text-xs">
                            <option value="24">24 Hours (1 Day)</option>
                            <option value="48" selected>48 Hours (2 Days)</option>
                            <option value="72">72 Hours (3 Days)</option>
                            <option value="168">7 Days (1 Week)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Approval Remarks (Optional)</label>
                        <textarea name="review_remarks" rows="2"
                            placeholder="Optional instructions for the division encoder..."
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white text-xs"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" onclick="closeModal('approveUnlockModal')"
                            class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold transition">
                            Grant Unlock
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Reject Unlock Modal -->
        <div id="rejectUnlockModal"
            class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Decline Unlock Request</h3>
                        <p id="rejectUnlockSubtitle" class="text-[11px] text-slate-500 mt-0.5"></p>
                    </div>
                    <button type="button" onclick="closeModal('rejectUnlockModal')"
                        class="text-slate-400 hover:text-slate-600 text-lg font-bold leading-none">&times;</button>
                </div>
                <form id="rejectUnlockForm" method="POST" class="p-5 space-y-3 text-xs">
                    @csrf
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Reason for Declining <span class="text-rose-500">*</span></label>
                        <textarea name="review_remarks" required rows="3"
                            placeholder="Specify why the unlock request was declined..."
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white text-xs"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" onclick="closeModal('rejectUnlockModal')"
                            class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50 transition">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-4 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-extrabold transition">
                            Decline Request
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <script>
        function openCreateUnlockModal() {
            const modal = document.getElementById('createUnlockModal');
            if (!modal) return;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function openApproveUnlockModal(actionUrl, subtitle) {
            const form = document.getElementById('approveUnlockForm');
            const sub = document.getElementById('approveUnlockSubtitle');
            const modal = document.getElementById('approveUnlockModal');
            if (!form || !modal) return;
            form.action = actionUrl;
            if (sub) sub.textContent = subtitle;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function openRejectUnlockModal(actionUrl, subtitle) {
            const form = document.getElementById('rejectUnlockForm');
            const sub = document.getElementById('rejectUnlockSubtitle');
            const modal = document.getElementById('rejectUnlockModal');
            if (!form || !modal) return;
            form.action = actionUrl;
            if (sub) sub.textContent = subtitle;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeModal(id) {
            const modal = document.getElementById(id);
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    </script>
@endsection
