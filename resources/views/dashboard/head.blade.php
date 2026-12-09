@extends('layouts.app')
@section('title', 'Division Chief Workspace')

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
                    <span>🏛️</span> Division Chief Command Desk &bull;
                    {{ $operatingUnit?->name ?? 'Operating Unit' }}
                </div>
                <div
                    class="flex items-center gap-3 bg-white/10 backdrop-blur-md px-3.5 py-1.5 rounded-xl border border-white/10 text-xs">
                    <span class="text-slate-300">Fiscal Year:</span>
                    <span class="font-bold text-emerald-400">FY {{ $currentYear }}</span>
                    <span class="text-slate-400">&bull;</span>
                    @if ($activeCycle)
                        <span class="text-white font-medium">{{ $activeCycle->name }}</span>
                    @else
                        <span class="text-slate-300 font-medium">Standard Window</span>
                    @endif
                </div>
            </div>

            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 relative z-10 pt-1">
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight">
                        {{ $operatingUnit?->name ?? 'Operating Unit' }} Oversight</h2>
                    <p class="text-xs text-slate-300 mt-1 max-w-2xl">
                        Review and endorse encoded annual BED-2 target baselines, track monthly actual accomplishments,
                        and certify reports for PMO validation.
                    </p>
                </div>

                <div class="flex items-center gap-3 shrink-0">
                    <div class="text-right">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Pending Endorsement</p>
                        <p class="text-base font-extrabold text-amber-400">{{ $pendingHeadCount }} BED-2</p>
                    </div>
                    <div class="w-px h-8 bg-white/20"></div>
                    <div class="text-right">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Approved Baseline</p>
                        <p class="text-base font-extrabold text-emerald-400">{{ $approvedCount }} BED-2</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Metric Tiles -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Awaiting Chief Review</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-amber-50 border border-amber-200/60 flex items-center justify-center text-amber-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-amber-600 tracking-tight">{{ $pendingHeadCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-amber-700 font-bold bg-amber-50 px-2 py-0.5 rounded-lg">Encoded by Staff</span>
                        <a href="{{ route('head.reviews.index') }}" class="text-emerald-700 font-bold hover:underline">Review &rarr;</a>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Endorsed to PMO</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-indigo-50 border border-indigo-200/60 flex items-center justify-center text-indigo-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ $endorsedCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-indigo-700 font-bold bg-indigo-50 px-2 py-0.5 rounded-lg">PMO Action Pending</span>
                        <span class="text-slate-400">Certified by You</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Approved Baseline</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-emerald-50 border border-emerald-200/60 flex items-center justify-center text-emerald-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-emerald-600 tracking-tight">{{ $approvedCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded-lg">Official Baseline</span>
                        <span class="text-slate-400">Locked by PMO</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Draft / Returned</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-slate-50 border border-slate-200/60 flex items-center justify-center text-slate-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ $draftOrReturnedCount ?? (($draftCount + $returnedCount) > 0 ? 1 : 0) }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-slate-600 font-bold bg-slate-100 px-2 py-0.5 rounded-lg">{{ $draftCount }} Draft</span>
                        <span class="text-rose-600 font-semibold">{{ $returnedCount }} Returned</span>
                    </div>
                </div>
            </div>
        </div>

        @php
            $pendingMonthlyList = collect($pendingMonthlyHeadReports ?? [])->isNotEmpty()
                ? collect($pendingMonthlyHeadReports)
                : collect([$pendingMonthlyHeadReport ?? null])->filter();
        @endphp
        @if ($pendingMonthlyList->isNotEmpty())
            <div class="space-y-3">
                @foreach ($pendingMonthlyList as $pendingMonthly)
                    <div class="bg-gradient-to-r from-indigo-50 via-white to-sky-50 rounded-2xl border border-indigo-200/80 p-5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="flex items-start gap-3.5">
                            <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h3 class="text-sm font-extrabold text-slate-900">
                                        Monthly Accomplishment Report Pending Your Endorsement
                                    </h3>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-100 text-indigo-800 border border-indigo-200 uppercase">
                                        {{ \Carbon\Carbon::create()->month((int) $pendingMonthly->month)->format('F') }} {{ $pendingMonthly->year }}
                                    </span>
                                    @if ($pendingMonthly->fundSource)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200 uppercase">
                                            {{ $pendingMonthly->fundSource->code }}
                                        </span>
                                    @endif
                                </div>
                                <p class="text-xs text-slate-500 mt-1">
                                    Submitted by {{ $pendingMonthly->submittedBy->name ?? 'Unit Encoder' }}
                                    @if ($pendingMonthly->submitted_at)
                                        on {{ $pendingMonthly->submitted_at->format('M d, Y g:i A') }}
                                    @endif
                                    — review accomplishments, RCA entries, and attached MOVs before forwarding to PMO.
                                </p>
                            </div>
                        </div>
                        <a href="{{ route('monthly-reports.index', array_filter(['year' => $pendingMonthly->year, 'month' => $pendingMonthly->month, 'fund_source_id' => $pendingMonthly->fund_source_id])) }}"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold shadow-sm transition shrink-0">
                            Review &amp; Endorse Monthly Report &rarr;
                        </a>
                    </div>
                @endforeach
            </div>
        @endif

        <!-- Pending Division Endorsement Summary -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-slate-900">BED-2 Submission Awaiting Your Endorsement</h3>
                <p class="text-xs text-slate-400 mt-0.5">Verify division BED-2 commitments submitted by your encoders before forwarding to PMO.</p>
            </div>

            @if ($pendingHeadPlans->isNotEmpty())
                @php
                    $pendingByFundSource = $pendingHeadPlans->groupBy(fn ($plan) => (int) ($plan->fund_source_id ?? \App\Models\FundSource::defaultId()));
                @endphp
                <div class="divide-y divide-amber-200/60">
                    @foreach ($pendingByFundSource as $fsId => $fsGroup)
                        @php
                            $firstPending = $fsGroup->first();
                            $fsObj = $firstPending->fundSource;
                            $pendingTotalTarget = (float) $fsGroup->sum('annual_target');
                            $pendingPapsCount = $fsGroup->pluck('pap_id')->filter()->unique()->count();
                            $needsFundParam = $pendingByFundSource->count() > 1 || (int) $fsId !== \App\Models\FundSource::defaultId();
                            $reviewUrl = route('head.reviews.show', array_filter([
                                'year' => $currentYear,
                                'fund_source_id' => $needsFundParam ? $fsId : null,
                            ]));
                        @endphp
                        <div class="p-5 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-amber-50/30">
                            <div class="flex items-start gap-3.5">
                                <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-700 border border-amber-200 flex items-center justify-center shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                </div>
                                <div class="space-y-1 text-xs">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-extrabold text-sm text-slate-900">
                                            FY {{ $currentYear }} BED-2 Physical Target Plan
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200 uppercase">
                                            {{ $fsObj?->code ?? 'GAA' }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200 uppercase">
                                            Waiting for Chief Endorsement
                                        </span>
                                    </div>
                                    <p class="text-slate-600">
                                        <span class="font-bold text-slate-800">{{ $fsGroup->count() }} {{ \Illuminate\Support\Str::plural('Indicator', $fsGroup->count()) }}</span>
                                        across {{ $pendingPapsCount }} {{ \Illuminate\Support\Str::plural('PAP', $pendingPapsCount) }}
                                        &bull; Total Annual Target: <span class="font-mono font-extrabold text-slate-900">{{ number_format($pendingTotalTarget, 2) }}</span>
                                        &bull; Submitted by <span class="font-semibold text-slate-800">{{ $firstPending->submittedBy?->name ?? 'Staff Encoder' }}</span>
                                    </p>
                                </div>
                            </div>
                            <a href="{{ $reviewUrl }}"
                                class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-sm transition shrink-0">
                                Review &amp; Endorse Whole BED-2 &rarr;
                            </a>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="p-8 text-center text-slate-500">
                    <p class="font-extrabold text-xs text-slate-800">No BED-2 Submissions Currently Awaiting Your Endorsement</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">All staff submissions have been reviewed or are still in draft state.</p>
                </div>
            @endif
        </div>

        <!-- Division Overview & Staff Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="font-extrabold text-base text-slate-900">{{ $operatingUnit?->name }} FY {{ $currentYear }} BED-2 Status</h3>
                        <p class="text-xs text-slate-400">Overall division target baseline overview</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('bed2-plans.create') }}"
                            class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-xs rounded-xl transition">
                            + Add Target
                        </a>
                        <a href="{{ route('bed2-plans.index', ['year' => $currentYear]) }}"
                            class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition">
                            View Full BED-2 &rarr;
                        </a>
                    </div>
                </div>

                @if ($totalIndicators > 0)
                    @php
                        $overallStatusBadge = match (true) {
                            $pendingHeadCount > 0 => ['Pending Division Review', 'bg-amber-50 text-amber-800 border-amber-200'],
                            $returnedCount > 0 => ['Returned for Revision', 'bg-rose-50 text-rose-800 border-rose-200'],
                            $endorsedCount > 0 => ['Endorsed (Pending PMO)', 'bg-indigo-50 text-indigo-800 border-indigo-200'],
                            $approvedCount > 0 => ['Approved Baseline', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                            default => ['Draft Plan', 'bg-slate-100 text-slate-700 border-slate-200'],
                        };
                    @endphp
                    <div class="p-4 rounded-xl border border-slate-200/70 bg-slate-50/60 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="space-y-1 text-xs">
                            <p class="font-extrabold text-sm text-slate-900">
                                FY {{ $currentYear }} Annual BED-2 Baseline
                            </p>
                            <p class="text-slate-500">
                                <span class="font-bold text-slate-800">{{ $totalIndicators }} {{ \Illuminate\Support\Str::plural('Indicator', $totalIndicators) }}</span>
                                &bull; Total Annual Commitment: <span class="font-mono font-extrabold text-slate-900">{{ number_format($totalAnnualTarget, 2) }}</span>
                            </p>
                        </div>
                        <span class="px-3 py-1 rounded-full text-[11px] font-extrabold border shrink-0 self-start sm:self-auto {{ $overallStatusBadge[1] }}">
                            {{ $overallStatusBadge[0] }}
                        </span>
                    </div>
                @else
                    <p class="text-xs text-slate-400 text-center py-6">No BED-2 targets encoded for this division yet.</p>
                @endif
            </div>

            <!-- Division Staff Card -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="font-extrabold text-base text-slate-900">Division Staff</h3>
                        <p class="text-xs text-slate-400">Authorized encoders in this unit</p>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">
                        {{ $staffMembers->count() }} Members
                    </span>
                </div>

                <div class="space-y-2 text-xs">
                    @forelse ($staffMembers as $member)
                        <div class="p-2.5 rounded-xl border border-slate-100 bg-slate-50/50 flex items-center justify-between">
                            <div>
                                <p class="font-bold text-slate-800">{{ $member->name }}</p>
                                <p class="text-[11px] text-slate-400">{{ $member->email }}</p>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-emerald-100 text-emerald-800">Active</span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400 text-center py-4">No other staff members registered yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        @include('dashboard.partials._division-charts')

    </div>
@endsection
