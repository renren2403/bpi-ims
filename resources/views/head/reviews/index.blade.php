@extends('layouts.app')
@section('title', 'For Review - Division Submissions')

@section('content')
    <div class="space-y-4">

        <!-- 1. COMPACT INBOX HEADER -->
        <div class="flex flex-col lg:flex-row justify-between lg:items-center gap-3">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="px-2 py-0.5 rounded-full text-[9.5px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200/70 uppercase tracking-wider">
                        🏛️ Division Chief For Review
                    </span>
                    @if ($activeCycle)
                        <span class="text-[11px] font-semibold text-slate-500">
                            &bull; {{ $activeCycle->name }}
                        </span>
                    @endif
                </div>
                <h2 class="text-xl font-black text-slate-900 tracking-tight mt-1">
                    For Review &mdash; {{ $operatingUnit?->name ?? 'Operating Unit' }}
                </h2>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Select a submitted BED-2 plan below to inspect its full contents and endorse to PMO or return for revision.
                </p>
            </div>
        </div>

        <!-- 2. STATUS TABS & YEAR FILTER -->
        <div class="bg-white p-3 rounded-xl border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('head.reviews.index', array_merge(request()->query(), ['status' => 'submitted_to_head'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'submitted_to_head' ? 'bg-amber-500 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>Pending My Review</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'submitted_to_head' ? 'bg-amber-600 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['pending'] }}
                    </span>
                </a>

                <a href="{{ route('head.reviews.index', array_merge(request()->query(), ['status' => 'head_approved'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'head_approved' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>Endorsed to PMO</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'head_approved' ? 'bg-indigo-700 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['endorsed'] }}
                    </span>
                </a>

                <a href="{{ route('head.reviews.index', array_merge(request()->query(), ['status' => 'approved'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'approved' ? 'bg-emerald-600 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>Official Baseline</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'approved' ? 'bg-emerald-700 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['approved'] }}
                    </span>
                </a>

                <a href="{{ route('head.reviews.index', array_merge(request()->query(), ['status' => 'returned'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'returned' ? 'bg-rose-600 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>Returned</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'returned' ? 'bg-rose-700 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['returned'] }}
                    </span>
                </a>

                <a href="{{ route('head.reviews.index', array_merge(request()->query(), ['status' => 'all'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'all' ? 'bg-slate-900 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>All Submissions</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'all' ? 'bg-slate-700 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['total'] }}
                    </span>
                </a>
            </div>

            <form action="{{ route('head.reviews.index') }}" method="GET" class="flex items-center gap-1.5">
                <input type="hidden" name="status" value="{{ $statusTab }}">
                <label for="year" class="text-[11px] font-bold text-slate-500">Year:</label>
                <select name="year" id="year" onchange="this.form.submit()"
                    class="rounded-lg border border-slate-200 text-xs font-bold py-1.5 pl-2.5 pr-7 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 bg-slate-50/50">
                    <option value="">All Years</option>
                    @foreach ($availableYears as $yr)
                        <option value="{{ $yr }}" {{ $selectedYear === $yr ? 'selected' : '' }}>FY {{ $yr }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <!-- 3. CLICKABLE BED-2 SUBMISSIONS LIST -->
        <div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider font-extrabold text-[10px] select-none">
                        <tr>
                            <th class="py-2.5 px-4 border-r border-slate-200">BED-2 Submission Document</th>
                            <th class="py-2.5 px-3 text-center border-r border-slate-200 w-[130px]">Scope</th>
                            <th class="py-2.5 px-3 text-right border-r border-slate-200 w-[135px]">Total Target</th>
                            <th class="py-2.5 px-3 border-r border-slate-200 w-[170px]">Submitted By</th>
                            <th class="py-2.5 px-3 text-center border-r border-slate-200 w-[195px]">Status</th>
                            <th class="py-2.5 px-4 text-right w-[140px]">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($submissions as $submission)
                            @php
                                $sameYearCount = $submissions->where('year', $submission->year)->count();
                                $needsFundParam = $sameYearCount > 1 || (int) $submission->fund_source_id !== \App\Models\FundSource::defaultId();
                                $detailUrl = route('head.reviews.show', array_filter([
                                    'year' => $submission->year,
                                    'fund_source_id' => $needsFundParam ? $submission->fund_source_id : null,
                                    'status' => $statusTab,
                                ]));
                            @endphp
                            <tr class="hover:bg-emerald-50/30 transition group">
                                <td class="py-3.5 px-4 border-r border-slate-200">
                                    <a href="{{ $detailUrl }}" class="block group-hover:text-emerald-700 transition">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase tracking-wider bg-purple-100 text-purple-800 border border-purple-200">
                                                BED-2
                                            </span>
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase tracking-wider bg-indigo-100 text-indigo-800 border border-indigo-200">
                                                {{ $submission->fund_source_code }}
                                            </span>
                                            <span class="font-black text-slate-900 text-sm group-hover:text-emerald-700 group-hover:underline">
                                                {{ $submission->title }}
                                            </span>
                                            @if ($submission->unbalanced_count > 0)
                                                <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-amber-100 text-amber-900 border border-amber-200">
                                                    ⚠️ {{ $submission->unbalanced_count }} Unbalanced
                                                </span>
                                            @endif
                                            @if ($submission->comment_count > 0)
                                                <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-rose-100 text-rose-800 border border-rose-200">
                                                    💬 {{ $submission->comment_count }} Comment{{ $submission->comment_count === 1 ? '' : 's' }}
                                                </span>
                                            @endif
                                        </div>
                                        <p class="text-[11px] text-slate-500 mt-1">
                                            {{ $operatingUnit?->name ?? 'Operating Unit' }} ({{ $operatingUnit?->code ?? 'OU' }}) &bull; Click to inspect full hierarchical targets and monthly breakdown.
                                        </p>
                                    </a>
                                </td>

                                <td class="py-3.5 px-3 text-center border-r border-slate-200">
                                    <p class="font-extrabold text-slate-900 text-xs">{{ $submission->indicator_count }} Indicator{{ $submission->indicator_count === 1 ? '' : 's' }}</p>
                                    <p class="text-[10px] text-slate-400 font-semibold">{{ $submission->pap_count }} Program{{ $submission->pap_count === 1 ? '' : 's' }}</p>
                                </td>

                                <td class="py-3.5 px-3 text-right border-r border-slate-200 font-mono font-black text-slate-900 text-xs bg-amber-50/20">
                                    {{ number_format($submission->total_annual_target, 2) }}
                                </td>

                                <td class="py-3.5 px-3 border-r border-slate-200 text-slate-600">
                                    <div class="font-bold text-slate-800 text-[11px] truncate">{{ $submission->submitted_by }}</div>
                                    @if ($submission->updated_at)
                                        <span class="text-[9.5px] text-slate-400">{{ $submission->updated_at->format('M d, Y g:i A') }}</span>
                                    @endif
                                </td>

                                <td class="py-3.5 px-3 text-center border-r border-slate-200 whitespace-nowrap">
                                    <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-extrabold border whitespace-nowrap {{ $submission->status_badge_class }}">
                                        {{ $submission->status_label }}
                                    </span>
                                </td>

                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <a href="{{ $detailUrl }}"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-emerald-600 text-white font-bold text-xs shadow-2xs transition">
                                        <span>Open BED-2</span>
                                        <span>&rarr;</span>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-10 text-center text-slate-500">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-2">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </div>
                                    <h4 class="font-extrabold text-sm text-slate-800">No BED-2 Submissions Here</h4>
                                    <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">
                                        There are currently no submitted BED-2 plans in this status tab awaiting your review.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
