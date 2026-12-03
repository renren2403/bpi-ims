@extends('layouts.app')
@section('title', "FY {$selectedYear} BED-2 For Review")

@section('content')
    <style>
        .comment-triangle {
            position: absolute;
            top: 0;
            right: 0;
            width: 0;
            height: 0;
            border-top: 9px solid #e11d48;
            border-left: 9px solid transparent;
            pointer-events: none;
        }
    </style>
    <div class="space-y-4">

        <!-- 1. COMPACT WHOLE-BED HEADER & ACTIONS -->
        <div class="flex flex-col lg:flex-row justify-between lg:items-center gap-3">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <a href="{{ route('head.reviews.index', ['status' => $statusTab]) }}"
                        class="text-[11px] font-bold text-slate-600 hover:text-slate-900 px-2.5 py-0.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 transition">
                        &larr; Back to For Review
                    </a>
                    <span class="px-2 py-0.5 rounded-full text-[9.5px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200/70 uppercase tracking-wider">
                        🏛️ FY {{ $selectedYear }} BED-2 Submission
                    </span>
                    @if ($selectedFundSource)
                        <span class="px-2 py-0.5 rounded-full text-[9.5px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200/80 uppercase tracking-wider">
                            [{{ $selectedFundSource->code }}] {{ $selectedFundSource->name }}
                        </span>
                    @endif
                    @if ($activeCycle)
                        <span class="text-[11px] font-semibold text-slate-500">
                            &bull; {{ $activeCycle->name }}
                        </span>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-3 mt-1.5">
                    <h2 class="text-xl font-black text-slate-900 tracking-tight">
                        FY {{ $selectedYear }} BED-2 Physical Target Plan &mdash; {{ $operatingUnit?->name ?? 'Operating Unit' }}
                    </h2>
                    @if (isset($fundSourcesForYear) && $fundSourcesForYear->count() > 1)
                        <select onchange="window.location.href = '{{ route('head.reviews.show', ['year' => $selectedYear, 'status' => $statusTab]) }}&fund_source_id=' + this.value"
                            class="px-2.5 py-1 rounded-lg border border-indigo-200 bg-indigo-50/70 text-indigo-900 font-bold text-xs focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            @foreach ($fundSourcesForYear as $fsOption)
                                <option value="{{ $fsOption->id }}" {{ (int) $selectedFundSourceId === (int) $fsOption->id ? 'selected' : '' }}>
                                    [{{ $fsOption->code }}] {{ $fsOption->name }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </div>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Review all indicators and monthly/quarterly allocations in this submission before endorsing to PMO or returning for revision.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if ($operatingUnit)
                    <a href="{{ route('bed2-plans.export.print', array_filter(['year' => $selectedYear, 'operating_unit_id' => $operatingUnit->id, 'fund_source_id' => $selectedFundSourceId ?? null])) }}"
                        target="_blank"
                        class="px-3 py-1.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl shadow-2xs transition flex items-center gap-1.5"
                        title="Print Official DBM BED Form No. 2">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        <span>Print BED-2</span>
                    </a>
                @endif

                @if ($pendingIndicatorCount > 0)
                    <button type="button" onclick="openWholeBedReturnModal()"
                        class="px-3.5 py-1.5 rounded-xl bg-white border border-rose-200 text-rose-700 hover:bg-rose-50 font-extrabold text-xs shadow-2xs transition flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                        </svg>
                        <span>Return BED-2 for Revision</span>
                    </button>
                @elseif (($metrics['returned'] ?? 0) > 0)
                    <button type="button" disabled
                        class="px-3.5 py-1.5 rounded-xl bg-slate-100 border border-slate-200 text-slate-400 font-bold text-xs cursor-not-allowed opacity-75 flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                        </svg>
                        <span>Returned to Encoder</span>
                    </button>
                @endif

                @if ($pendingIndicatorCount > 0)
                    @php
                        $hasActiveReturnRemarks = (bool) ($hasPendingReturnRemarks ?? false);
                        $hasPendingReviewComments = $pendingCommentCount > 0 || (bool) $overallComment || $hasActiveReturnRemarks;
                        $endorseBlocked = $unbalancedPendingCount > 0 || $hasPendingReviewComments;
                        $endorseLockReason = $unbalancedPendingCount > 0
                            ? "{$unbalancedPendingCount} indicator(s) have unbalanced monthly targets. Return the BED-2 for revision first."
                            : ($hasPendingReviewComments ? 'Review comments are present. Return the BED-2 for revision or clear all comments before endorsing to PMO.' : '');
                    @endphp

                    <form id="form-endorse-entire-bed" action="{{ route('bed2-plans.batch-head-approve') }}" method="POST" class="inline"
                        data-confirm="Endorse the entire FY {{ $selectedYear }} BED-2 plan to PMO?"
                        data-confirm-title="Endorse BED-2 to PMO"
                        data-confirm-button="Endorse BED-2"
                        data-confirm-tone="emerald">
                        @csrf
                        <input type="hidden" name="year" value="{{ $selectedYear }}">
                        @if (! empty($selectedFundSourceId))
                            <input type="hidden" name="fund_source_id" value="{{ $selectedFundSourceId }}">
                        @endif
                        @if ($operatingUnit)
                            <input type="hidden" name="operating_unit_id" value="{{ $operatingUnit->id }}">
                        @endif
                        <button type="submit" id="btn-endorse-entire-bed"
                            @if ($endorseBlocked) disabled title="{{ $endorseLockReason }}" @endif
                            class="px-4 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs shadow-sm transition flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                            </svg>
                            <span>Endorse Entire BED-2</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if ($unbalancedPendingCount > 0)
            <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200/80 text-amber-900 text-xs flex items-center gap-2.5 shadow-2xs">
                <span class="text-sm shrink-0">⚠️</span>
                <p class="font-semibold">
                    <strong>Endorsement Locked:</strong> {{ $unbalancedPendingCount }} submitted indicator(s) have unbalanced monthly allocations. Please return the BED-2 to division encoders or adjust the targets before endorsing to PMO.
                </p>
            </div>
        @endif

        <div id="endorsement-comments-lock-banner"
            class="{{ ($pendingIndicatorCount > 0 && ($pendingCommentCount > 0 || $overallComment || ($hasPendingReturnRemarks ?? false))) ? '' : 'hidden' }} p-3.5 rounded-xl bg-rose-50 border border-rose-200/80 text-rose-900 text-xs flex items-center gap-2.5 shadow-2xs">
            <span class="text-sm shrink-0">💬</span>
            <p id="endorsement-comments-lock-message" class="font-semibold">
                <strong>Endorsement Locked:</strong> Review comments are attached to this BED-2. It cannot be endorsed to PMO while comments exist&mdash;please return it to the encoder for editing or clear all comments first.
            </p>
        </div>

        <!-- Cell Comment Hint Bar -->
        <div class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200/80 flex flex-wrap items-center justify-between gap-2 text-[11px]">
            <div class="flex items-center gap-2 text-slate-600 font-medium">
                <span>💬</span>
                <span>Click any <strong>Program</strong>, <strong>Activity</strong>, <strong>Sub-activity</strong>, <strong>Sub-group</strong>, <strong>Key Indicator</strong>, <strong>Annual Target</strong>, <strong>Monthly (Jan–Dec)</strong>, or <strong>Quarterly (Q1–Q4)</strong> cell to add or edit a comment directly on that cell.</span>
            </div>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black border {{ $pendingCommentCount > 0 ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-white text-slate-500 border-slate-200' }}" id="total-cell-comments-pill">
                <span>💬</span>
                <span id="total-cell-comments">{{ $pendingCommentCount }}</span>
                <span>Cell Comment(s)</span>
            </span>
        </div>

        <!-- Whole-Draft Overall Comment Panel -->
        <div class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-2xs space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="w-6 h-6 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-700 flex items-center justify-center text-xs shrink-0">📝</span>
                    <div>
                        <h3 class="text-xs font-extrabold text-slate-900">Overall Comment for Whole FY {{ $selectedYear }} BED-2 Draft</h3>
                        <p class="text-[10.5px] text-slate-400">Attach a division-wide review note for this entire BED-2 submission (visible when returning or opening the draft).</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span id="overall-comment-saved-badge"
                        class="{{ ($overallComment || ($hasPendingReturnRemarks ?? false)) ? '' : 'hidden' }} px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        @if ($overallComment)
                            Saved{{ $overallComment->updated_at ? ' • ' . $overallComment->updated_at->format('M d, g:i A') : '' }}
                        @elseif ($hasPendingReturnRemarks ?? false)
                            Active Return Note
                        @endif
                    </span>
                </div>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-start gap-2">
                <textarea id="overall-draft-comment-input" rows="2"
                    placeholder="Write an overall review comment for the entire FY {{ $selectedYear }} BED-2 draft..."
                    class="flex-1 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 transition">{{ $overallComment?->comment ?? ($pendingReturnRemarkText ?? '') }}</textarea>
                <div class="flex sm:flex-col items-center sm:items-stretch gap-1.5 shrink-0">
                    <button type="button" id="btn-save-overall-comment" onclick="saveOverallComment()"
                        class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-emerald-600 text-white font-extrabold text-xs transition shadow-2xs whitespace-nowrap">
                        Save Overall Comment
                    </button>
                    <button type="button" id="btn-delete-overall-comment" onclick="deleteOverallComment()"
                        class="{{ ($overallComment || ($hasPendingReturnRemarks ?? false)) ? '' : 'hidden' }} px-3 py-1.5 rounded-xl bg-white border border-rose-200 hover:bg-rose-50 text-rose-600 font-bold text-[11px] transition whitespace-nowrap">
                        Clear Overall
                    </button>
                </div>
            </div>
            <p id="overall-comment-feedback" class="hidden text-[11px] font-semibold"></p>
        </div>

        <!-- 2. STATUS TABS & PAP FILTER BAR -->
        <div class="bg-white p-3 rounded-xl border border-slate-200/80 shadow-2xs flex flex-col xl:flex-row xl:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('head.reviews.show', array_merge(['year' => $selectedYear], request()->query(), ['status' => 'submitted_to_head'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'submitted_to_head' ? 'bg-amber-500 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>Pending My Review</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'submitted_to_head' ? 'bg-amber-600 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['pending'] }}
                    </span>
                </a>

                <a href="{{ route('head.reviews.show', array_merge(['year' => $selectedYear], request()->query(), ['status' => 'head_approved'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'head_approved' ? 'bg-indigo-600 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>Endorsed to PMO</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'head_approved' ? 'bg-indigo-700 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['endorsed'] }}
                    </span>
                </a>

                <a href="{{ route('head.reviews.show', array_merge(['year' => $selectedYear], request()->query(), ['status' => 'approved'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'approved' ? 'bg-emerald-600 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>Official Baseline</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'approved' ? 'bg-emerald-700 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['approved'] }}
                    </span>
                </a>

                <a href="{{ route('head.reviews.show', array_merge(['year' => $selectedYear], request()->query(), ['status' => 'returned'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'returned' ? 'bg-rose-600 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>Returned</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'returned' ? 'bg-rose-700 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['returned'] }}
                    </span>
                </a>

                <a href="{{ route('head.reviews.show', array_merge(['year' => $selectedYear], request()->query(), ['status' => 'all'])) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 {{ $statusTab === 'all' ? 'bg-slate-900 text-white shadow-2xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200/80' }}">
                    <span>Whole BED Sheet</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black {{ $statusTab === 'all' ? 'bg-slate-700 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                        {{ $metrics['total'] }}
                    </span>
                </a>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <!-- PAP Filter -->
                <form action="{{ route('head.reviews.show', ['year' => $selectedYear]) }}" method="GET" class="flex items-center gap-2">
                    <input type="hidden" name="status" value="{{ $statusTab }}">
                    <select name="pap_id" onchange="this.form.submit()"
                        class="rounded-lg border border-slate-200 text-xs font-semibold py-1.5 pl-2.5 pr-8 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 bg-slate-50/50">
                        <option value="">All Programs / PAPs</option>
                        @foreach ($paps as $pap)
                            <option value="{{ $pap->id }}" {{ request('pap_id') == $pap->id ? 'selected' : '' }}>
                                {{ $pap->code }} &bull; {{ \Illuminate\Support\Str::limit($pap->name, 40) }}
                            </option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>

        <!-- 3. WHOLE-BED HIERARCHICAL CONTENTS MATRIX TABLE -->
        <div class="bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider font-extrabold text-[10px] select-none">
                        <tr class="border-b border-slate-200">
                            <th rowspan="2" class="py-2 px-3 border-r border-slate-200 min-w-[340px] align-middle">PAP &amp; Key Indicator</th>
                            <th rowspan="2" class="py-2 px-3 text-right border-r border-slate-300 min-w-[105px] w-[105px] bg-amber-50/40 text-amber-950 align-middle">Annual Target</th>
                            @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                <th colspan="4" class="py-1 px-2 text-center tracking-wide font-extrabold text-[10px] {{ $qp['head_bg'] }}">
                                    {{ $qp['label'] }}
                                </th>
                            @endforeach
                            <th rowspan="2" class="py-2 px-3 border-r border-slate-200 min-w-[130px] w-[130px] align-middle">Submitted By</th>
                            <th rowspan="2" class="py-2 px-2.5 text-center border-r border-slate-200 min-w-[125px] w-[125px] align-middle">Status</th>
                            <th rowspan="2" class="py-2 px-3 text-right min-w-[100px] w-[100px] align-middle">Dossier</th>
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
                            $currentCategory = null;
                            $currentActivity = null;
                            $currentSubProgram = null;
                        @endphp

                        @forelse ($plans as $plan)
                            @php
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

                                $cellComments = $plan->commentsByCell();
                                $programComment = $cellComments->get('program');
                                $activityComment = $cellComments->get('activity');
                                $subActivityComment = $cellComments->get('sub_activity');
                                $subGroupComment = $cellComments->get('sub_group');
                                $indComment = $cellComments->get('indicator');
                                $annualComment = $cellComments->get('annual_target');
                                $q1Comment = $cellComments->get('q1_target');
                                $q2Comment = $cellComments->get('q2_target');
                                $q3Comment = $cellComments->get('q3_target');
                                $q4Comment = $cellComments->get('q4_target');
                            @endphp

                            {{-- 1. Program / PAP Hierarchy Row --}}
                            @if ($currentCategory !== $categoryTitle)
                                @php
                                    $currentCategory = $categoryTitle;
                                    $currentActivity = null;
                                    $currentSubProgram = null;
                                    $currentSubGroup = null;
                                @endphp
                                <tr class="bg-slate-100/90 border-t-2 border-b border-slate-300 font-bold select-none">
                                    <td data-plan-id="{{ $plan->id }}" data-cell-key="program" data-cell-label="Program / PAP" data-indicator-label="{{ e($categoryTitle) }}"
                                        onclick="openCellCommentPopover(this, event)"
                                        title="{{ $programComment ? $programComment->comment : 'Click to comment on this Program / PAP' }}"
                                        class="review-cell relative cursor-pointer py-1.5 px-3 border-r border-slate-200 border-l-[3px] border-l-purple-600 align-middle transition hover:ring-2 hover:ring-inset hover:ring-amber-400/80 {{ $programComment ? 'bg-rose-50/40' : '' }}">
                                        <span class="comment-triangle {{ $programComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <div class="flex items-center gap-2">
                                            <span class="w-1.5 h-1.5 rounded-full bg-purple-600 shrink-0"></span>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-purple-100 text-purple-800 border border-purple-200/80 uppercase tracking-wider">
                                                PROGRAM
                                            </span>
                                            <span class="font-black text-slate-900 text-xs tracking-wide uppercase">
                                                {{ $categoryTitle }}
                                            </span>
                                        </div>
                                        <div data-cell-preview class="text-[10px] font-semibold text-rose-800 bg-rose-50 px-2 py-1 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $programComment ? '' : 'hidden' }}">
                                            <span class="shrink-0">💬</span>
                                            <span data-cell-preview-text>{{ $programComment?->comment }}</span>
                                        </div>
                                    </td>
                                    <td class="py-1 px-3 border-r border-slate-300 bg-amber-50/20"></td>
                                    @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                        @foreach ($qp['months'] as $month)
                                            <td class="py-1 px-1.5 {{ $qp['hier_month_bg'] }}"></td>
                                        @endforeach
                                        <td class="py-1 px-2 {{ $qp['hier_quarter_bg'] }}"></td>
                                    @endforeach
                                    <td class="py-1 px-3 border-r border-slate-200 bg-slate-100/60"></td>
                                    <td class="py-1 px-2.5 border-r border-slate-200 bg-slate-100/60"></td>
                                    <td class="py-1 px-3 bg-slate-100/60"></td>
                                </tr>
                            @endif

                            {{-- 2. Activity Hierarchy Row --}}
                            @if (!empty($activity) && $currentActivity !== $activity)
                                @php
                                    $currentActivity = $activity;
                                    $currentSubProgram = null;
                                    $currentSubGroup = null;
                                @endphp
                                <tr class="bg-indigo-50/30 border-b border-indigo-100/80 select-none">
                                    <td data-plan-id="{{ $plan->id }}" data-cell-key="activity" data-cell-label="Activity" data-indicator-label="{{ e($activity) }}"
                                        onclick="openCellCommentPopover(this, event)"
                                        title="{{ $activityComment ? $activityComment->comment : 'Click to comment on this Activity' }}"
                                        class="review-cell relative cursor-pointer py-1.5 px-3 border-r border-slate-200 border-l-[3px] border-l-indigo-500 align-middle transition hover:ring-2 hover:ring-inset hover:ring-amber-400/80 {{ $activityComment ? 'bg-rose-50/40' : '' }}">
                                        <span class="comment-triangle {{ $activityComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <div class="flex items-center gap-2">
                                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200/80 uppercase tracking-wider">
                                                ACTIVITY
                                            </span>
                                            <span class="font-extrabold text-slate-900 text-[11px] tracking-wide">
                                                {{ $activity }}
                                            </span>
                                        </div>
                                        <div data-cell-preview class="text-[10px] font-semibold text-rose-800 bg-rose-50 px-2 py-1 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $activityComment ? '' : 'hidden' }}">
                                            <span class="shrink-0">💬</span>
                                            <span data-cell-preview-text>{{ $activityComment?->comment }}</span>
                                        </div>
                                    </td>
                                    <td class="py-1 px-3 border-r border-slate-300 bg-amber-50/15"></td>
                                    @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                        @foreach ($qp['months'] as $month)
                                            <td class="py-1 px-1.5 {{ $qp['hier_month_bg'] }}"></td>
                                        @endforeach
                                        <td class="py-1 px-2 {{ $qp['hier_quarter_bg'] }}"></td>
                                    @endforeach
                                    <td class="py-1 px-3 border-r border-slate-200 bg-indigo-50/20"></td>
                                    <td class="py-1 px-2.5 border-r border-slate-200 bg-indigo-50/20"></td>
                                    <td class="py-1 px-3 bg-indigo-50/20"></td>
                                </tr>
                            @endif

                            {{-- 3. Sub-Activity Hierarchy Row --}}
                            @if (!empty($subProgram) && $currentSubProgram !== $subProgram)
                                @php
                                    $currentSubProgram = $subProgram;
                                    $currentSubGroup = null;
                                @endphp
                                <tr class="bg-amber-50/25 border-b border-amber-100/70 select-none">
                                    <td data-plan-id="{{ $plan->id }}" data-cell-key="sub_activity" data-cell-label="Sub-activity" data-indicator-label="{{ e($subProgram) }}"
                                        onclick="openCellCommentPopover(this, event)"
                                        title="{{ $subActivityComment ? $subActivityComment->comment : 'Click to comment on this Sub-activity' }}"
                                        class="review-cell relative cursor-pointer py-1 px-3 border-r border-slate-200 border-l-[3px] border-l-amber-500 align-middle transition hover:ring-2 hover:ring-inset hover:ring-amber-400/80 {{ $subActivityComment ? 'bg-rose-50/40' : '' }}">
                                        <span class="comment-triangle {{ $subActivityComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <div class="flex items-center gap-2">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-amber-100 text-amber-800 border border-amber-200/80 uppercase tracking-wider">
                                                SUB-ACTIVITY
                                            </span>
                                            <span class="font-bold text-slate-800 text-[11px] tracking-wide">
                                                {{ $subProgram }}
                                            </span>
                                        </div>
                                        <div data-cell-preview class="text-[10px] font-semibold text-rose-800 bg-rose-50 px-2 py-1 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $subActivityComment ? '' : 'hidden' }}">
                                            <span class="shrink-0">💬</span>
                                            <span data-cell-preview-text>{{ $subActivityComment?->comment }}</span>
                                        </div>
                                    </td>
                                    <td class="py-1 px-3 border-r border-slate-300 bg-amber-50/10"></td>
                                    @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                        @foreach ($qp['months'] as $month)
                                            <td class="py-1 px-1.5 {{ $qp['hier_month_bg'] }}"></td>
                                        @endforeach
                                        <td class="py-1 px-2 {{ $qp['hier_quarter_bg'] }}"></td>
                                    @endforeach
                                    <td class="py-1 px-3 border-r border-slate-200 bg-amber-50/15"></td>
                                    <td class="py-1 px-2.5 border-r border-slate-200 bg-amber-50/15"></td>
                                    <td class="py-1 px-3 bg-amber-50/15"></td>
                                </tr>
                            @endif

                            {{-- 3b. Sub-Group Hierarchy Row --}}
                            @if (!empty($subGroup) && ($currentSubGroup ?? null) !== $subGroup)
                                @php
                                    $currentSubGroup = $subGroup;
                                @endphp
                                <tr class="bg-teal-50/25 border-b border-teal-100/70 select-none">
                                    <td data-plan-id="{{ $plan->id }}" data-cell-key="sub_group" data-cell-label="Sub-group" data-indicator-label="{{ e($subGroup) }}"
                                        onclick="openCellCommentPopover(this, event)"
                                        title="{{ $subGroupComment ? $subGroupComment->comment : 'Click to comment on this Sub-group' }}"
                                        class="review-cell relative cursor-pointer py-1 pl-6 pr-3 border-r border-slate-200 border-l-[3px] border-l-teal-500 align-middle transition hover:ring-2 hover:ring-inset hover:ring-amber-400/80 {{ $subGroupComment ? 'bg-rose-50/40' : '' }}">
                                        <span class="comment-triangle {{ $subGroupComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <div class="flex items-center gap-2">
                                            <span class="w-1.5 h-1.5 rounded-full bg-teal-500 shrink-0"></span>
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-teal-100 text-teal-800 border border-teal-200/80 uppercase tracking-wider">
                                                SUB-GROUP
                                            </span>
                                            <span class="font-bold text-teal-950 text-[11px] tracking-wide">
                                                {{ $subGroup }}
                                            </span>
                                        </div>
                                        <div data-cell-preview class="text-[10px] font-semibold text-rose-800 bg-rose-50 px-2 py-1 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $subGroupComment ? '' : 'hidden' }}">
                                            <span class="shrink-0">💬</span>
                                            <span data-cell-preview-text>{{ $subGroupComment?->comment }}</span>
                                        </div>
                                    </td>
                                    <td class="py-1 px-3 border-r border-slate-300 bg-teal-50/10"></td>
                                    @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                        @foreach ($qp['months'] as $month)
                                            <td class="py-1 px-1.5 {{ $qp['hier_month_bg'] }}"></td>
                                        @endforeach
                                        <td class="py-1 px-2 {{ $qp['hier_quarter_bg'] }}"></td>
                                    @endforeach
                                    <td class="py-1 px-3 border-r border-slate-200 bg-teal-50/15"></td>
                                    <td class="py-1 px-2.5 border-r border-slate-200 bg-teal-50/15"></td>
                                    <td class="py-1 px-3 bg-teal-50/15"></td>
                                </tr>
                            @elseif (empty($subGroup))
                                @php $currentSubGroup = null; @endphp
                            @endif

                            {{-- 4. Indicator Row (Interactive cell commenting inside whole-BED review) --}}
                            <tr class="hover:bg-slate-50/75 transition border-b border-slate-100 {{ $plan->status === 'returned' ? 'bg-rose-50/20' : '' }}">
                                <td data-plan-id="{{ $plan->id }}" data-cell-key="indicator" data-cell-label="Key Indicator" data-indicator-label="{{ e($displayName) }}"
                                    onclick="openCellCommentPopover(this, event)"
                                    title="{{ $indComment ? $indComment->comment : 'Click to comment on this Key Indicator' }}"
                                    class="review-cell relative cursor-pointer py-2.5 px-3 max-w-sm align-middle border-r border-slate-200 transition hover:ring-2 hover:ring-inset hover:ring-amber-400/80 {{ $indComment ? 'bg-rose-50/40' : '' }}">
                                    <span class="comment-triangle {{ $indComment ? '' : 'hidden' }}" data-cell-marker></span>
                                    <div class="flex items-center gap-1.5 mb-1 flex-wrap">
                                        <span class="px-1.5 py-0.2 rounded text-[8.5px] font-black uppercase tracking-wider {{ $plan->performanceIndicator?->type === 'outcome' ? 'bg-purple-100 text-purple-800 border border-purple-200' : 'bg-sky-100 text-sky-800 border border-sky-200' }}">
                                            {{ $plan->performanceIndicator?->type ?? 'Output' }}
                                        </span>
                                        @if ($plan->performanceIndicator?->code)
                                            <span class="font-mono text-[9.5px] text-slate-400 font-semibold">
                                                {{ $plan->performanceIndicator?->code }}
                                            </span>
                                        @endif
                                        @if (! $plan->isBalanced())
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-amber-100 text-amber-900 border border-amber-200">
                                                ⚠️ Unbalanced
                                            </span>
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

                                    <div data-cell-preview class="text-[10px] text-rose-800 bg-rose-50 px-2 py-1 rounded-lg border border-rose-200 mt-1 flex items-start gap-1 {{ $indComment ? '' : 'hidden' }}">
                                        <span class="shrink-0">💬</span>
                                        <span class="font-semibold" data-cell-preview-text>{{ $indComment?->comment }}</span>
                                    </div>

                                    @if ($plan->remarks)
                                        @php
                                            $isDivReturnRemark = str_starts_with(trim((string) $plan->remarks), 'Returned by Division Chief:');
                                        @endphp
                                        <div class="{{ $isDivReturnRemark ? 'division-return-remark-badge ' : '' }}text-[10px] text-slate-600 bg-slate-100 px-2 py-1 rounded-lg border border-slate-200/70 mt-1 flex items-start gap-1">
                                            <span class="shrink-0">📝</span>
                                            <span class="italic font-medium">{{ $plan->remarks }}</span>
                                        </div>
                                    @endif
                                </td>

                                <td data-plan-id="{{ $plan->id }}" data-cell-key="annual_target" data-cell-label="Annual Target" data-default-bg="bg-amber-50/30" data-indicator-label="{{ e($displayName) }}"
                                    onclick="openCellCommentPopover(this, event)"
                                    title="{{ $annualComment ? $annualComment->comment : 'Click to comment on Annual Target' }}"
                                    class="review-cell relative cursor-pointer py-2.5 px-3 text-right align-middle whitespace-nowrap border-r border-slate-300 font-mono font-black text-slate-900 text-xs transition hover:ring-2 hover:ring-inset hover:ring-amber-400/80 {{ $annualComment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : 'bg-amber-50/30' }}">
                                    <span class="comment-triangle {{ $annualComment ? '' : 'hidden' }}" data-cell-marker></span>
                                    <span>{{ number_format($plan->annual_target, 2) }}</span>
                                    <span data-cell-badge class="{{ $annualComment ? 'block' : 'hidden' }} text-[9px] font-sans font-bold text-rose-700 truncate max-w-[95px]">{{ $annualComment ? '💬 '.$annualComment->comment : '' }}</span>
                                </td>

                                @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                    @foreach ($qp['months'] as $month)
                                        @php
                                            $mKey = $month['key'];
                                            $mComment = $cellComments->get($mKey);
                                        @endphp
                                        <td data-plan-id="{{ $plan->id }}" data-cell-key="{{ $mKey }}" data-cell-label="{{ $month['label'] }}" data-default-bg="{{ $qp['month_cell_bg'] }}" data-indicator-label="{{ e($displayName) }}"
                                            onclick="openCellCommentPopover(this, event)"
                                            title="{{ $mComment ? $mComment->comment : 'Click to comment on ' . $month['label'] }}"
                                            class="review-cell relative cursor-pointer py-2.5 px-1.5 text-center align-middle whitespace-nowrap border-r border-slate-200 font-mono text-slate-700 text-xs transition hover:ring-2 hover:ring-inset hover:ring-amber-400/80 {{ $mComment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300 font-bold' : $qp['month_cell_bg'] }}">
                                            <span class="comment-triangle {{ $mComment ? '' : 'hidden' }}" data-cell-marker></span>
                                            <span>{{ number_format((float) $plan->{$mKey}, 0) }}</span>
                                            <span data-cell-badge class="{{ $mComment ? 'block' : 'hidden' }} text-[8.5px] font-sans font-bold text-rose-700 truncate max-w-[52px]">{{ $mComment ? '💬 '.$mComment->comment : '' }}</span>
                                        </td>
                                    @endforeach
                                    @php
                                        $qKey = $qp['quarter_key'];
                                        $qComment = $cellComments->get($qKey);
                                    @endphp
                                    <td data-plan-id="{{ $plan->id }}" data-cell-key="{{ $qKey }}" data-cell-label="{{ $qp['quarter_label'] }}" data-default-bg="{{ $qp['quarter_cell_bg'] }}" data-indicator-label="{{ e($displayName) }}"
                                        onclick="openCellCommentPopover(this, event)"
                                        title="{{ $qComment ? $qComment->comment : 'Click to comment on ' . $qp['quarter_short'] }}"
                                        class="review-cell relative cursor-pointer py-2.5 px-2 text-center align-middle whitespace-nowrap {{ $qp['quarter_border'] }} font-mono font-extrabold text-slate-900 text-xs transition hover:ring-2 hover:ring-inset hover:ring-amber-400/80 {{ $qComment ? 'bg-rose-50/70 ring-1 ring-inset ring-rose-300' : $qp['quarter_cell_bg'] }}">
                                        <span class="comment-triangle {{ $qComment ? '' : 'hidden' }}" data-cell-marker></span>
                                        <span>{{ number_format((float) $plan->{$qKey}, 0) }}</span>
                                        <span data-cell-badge class="{{ $qComment ? 'block' : 'hidden' }} text-[8.5px] font-sans font-bold text-rose-700 truncate max-w-[56px]">{{ $qComment ? '💬 '.$qComment->comment : '' }}</span>
                                    </td>
                                @endforeach

                                <td class="py-2.5 px-3 align-middle border-r border-slate-200 text-slate-600">
                                    <div class="font-bold text-slate-800 text-[11px] truncate">{{ $plan->submittedBy?->name ?? 'Staff Encoder' }}</div>
                                    <span class="text-[9.5px] text-slate-400">{{ $plan->updated_at->format('M d, Y g:i A') }}</span>
                                </td>

                                <td class="py-2.5 px-2.5 text-center align-middle whitespace-nowrap border-r border-slate-200">
                                    <span class="px-2 py-0.5 rounded-full text-[9.5px] font-extrabold border {{ $plan->statusBadgeClass() }}">
                                        {{ $plan->statusLabel() }}
                                    </span>
                                </td>

                                <td class="py-2.5 px-3 text-right align-middle whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <a href="{{ route('bed2-plans.show', $plan) }}"
                                            class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[10.5px] transition"
                                            title="Inspect monthly breakdown">
                                            View
                                        </a>
                                        @if ($plan->isEditable() || auth()->user()->hasAnyRole(['superadmin', 'admin']))
                                            <a href="{{ route('bed2-plans.edit', $plan) }}"
                                                class="px-2 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-[10.5px] transition"
                                                title="Edit target figures">
                                                Edit
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="21" class="p-10 text-center text-slate-500">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-2">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </div>
                                    <h4 class="font-extrabold text-sm text-slate-800">All Caught Up!</h4>
                                    <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">
                                        There are currently no BED-2 indicators in this status tab awaiting your action.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>

                    @if ($plans->count() > 0)
                        <tfoot class="bg-slate-50 border-t-2 border-slate-300 font-black text-slate-900 text-xs">
                            <tr>
                                <td class="py-2 px-3 border-r border-slate-200 uppercase tracking-wider text-[10px] text-slate-600">
                                    Total Shown ({{ $plans->count() }} Indicator{{ $plans->count() === 1 ? '' : 's' }})
                                </td>
                                <td class="py-2 px-3 text-right border-r border-slate-300 font-mono bg-amber-50/40">
                                    {{ number_format($plans->sum('annual_target'), 2) }}
                                </td>
                                @foreach (\App\Models\Bed2PlanComment::QUARTER_PERIODS as $qp)
                                    @foreach ($qp['months'] as $month)
                                        <td class="py-2 px-1.5 text-center border-r border-slate-200 font-mono bg-slate-50/60 text-[11px]">
                                            {{ number_format($plans->sum($month['key']), 0) }}
                                        </td>
                                    @endforeach
                                    <td class="py-2 px-2 text-center font-mono {{ $qp['foot_quarter_bg'] }}">
                                        {{ number_format($plans->sum($qp['quarter_key']), 0) }}
                                    </td>
                                @endforeach
                                <td colspan="3" class="py-2 px-3 text-right text-[10px] font-semibold text-slate-400">
                                    FY {{ $selectedYear }} &bull; {{ $operatingUnit?->code ?? 'OU' }}
                                </td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>

            @if ($plans->hasPages())
                <div class="p-3 border-t border-slate-100">
                    {{ $plans->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- WHOLE-BED RETURN MODAL -->
    <div id="whole-bed-return-modal" class="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm hidden items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-rose-600"></span>
                    <h3 class="font-extrabold text-slate-900 text-sm">Return BED-2 Plan for Revision</h3>
                </div>
                <button type="button" onclick="closeWholeBedReturnModal()" class="text-slate-400 hover:text-slate-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <form action="{{ route('bed2-plans.batch-return') }}" method="POST">
                @csrf
                <input type="hidden" name="year" value="{{ $selectedYear }}">
                @if (! empty($selectedFundSourceId))
                    <input type="hidden" name="fund_source_id" value="{{ $selectedFundSourceId }}">
                @endif
                @if ($operatingUnit)
                    <input type="hidden" name="operating_unit_id" value="{{ $operatingUnit->id }}">
                @endif
                <div class="p-5 space-y-3">
                    <p class="text-xs text-slate-600">
                        This will return the entire FY <strong>{{ $selectedYear }}</strong> BED-2 submission to division staff for revision.
                    </p>
                    <div id="return-modal-cell-comment-info" class="{{ $pendingCommentCount > 0 ? '' : 'hidden' }} p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-800 font-semibold">
                        💬 <span id="return-modal-cell-comment-count">{{ $pendingCommentCount }}</span> cell comment(s) attached and will be sent back with this BED-2.
                    </div>
                    <div id="return-modal-overall-comment-info" class="{{ $overallComment ? '' : 'hidden' }} p-2.5 rounded-xl bg-indigo-50 border border-indigo-200 text-[11px] text-indigo-800 font-semibold">
                        📝 Overall draft comment is saved and attached to this BED-2.
                    </div>
                    <div>
                        <label for="whole-bed-return-remarks" class="block text-xs font-bold text-slate-700 mb-1" id="return-remarks-label">
                            General Revision Note @if ($pendingCommentCount === 0) <span class="text-rose-500">*</span> @else <span class="text-slate-400 font-normal">(Optional)</span> @endif
                        </label>
                        <textarea id="whole-bed-return-remarks" name="remarks" rows="3" {{ $pendingCommentCount === 0 ? 'required' : '' }}
                            placeholder="{{ $pendingCommentCount > 0 ? 'Optional summary instructions (your cell comments are already attached)...' : 'Specify adjustments or corrections needed in the BED-2 plan...' }}"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 transition"></textarea>
                    </div>
                </div>
                <div class="p-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" onclick="closeWholeBedReturnModal()"
                        class="px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-50 transition">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-extrabold text-xs shadow-sm transition">
                        Return Entire BED-2
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- EXCEL-STYLE CELL COMMENT POPOVER -->
    <div id="cell-comment-popover" class="hidden fixed z-50 w-80 bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden text-xs">
        <div class="px-4 py-3 bg-slate-50 border-b border-slate-100 flex items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="font-extrabold text-slate-900 flex items-center gap-1.5">
                    <span>💬</span>
                    <span id="popover-cell-label">Cell Comment</span>
                </p>
                <p id="popover-indicator-label" class="text-[10px] text-slate-500 truncate mt-0.5"></p>
            </div>
            <button type="button" onclick="closeCellCommentPopover()" class="text-slate-400 hover:text-slate-600 font-bold text-sm leading-none">&times;</button>
        </div>
        <div class="p-3.5 space-y-2.5">
            <textarea id="cell-comment-input" rows="3"
                placeholder="Write a comment for this specific cell (e.g. target figure too low, revise Q2 allocation)..."
                class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 transition"></textarea>
            <p id="cell-comment-error" class="hidden text-[11px] font-semibold text-rose-600"></p>
            <div class="flex items-center justify-between gap-2 pt-0.5">
                <button type="button" id="btn-delete-cell-comment" onclick="deleteCellComment()"
                    class="hidden px-2.5 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50 font-bold text-[11px] transition">
                    Clear Comment
                </button>
                <div class="flex items-center gap-1.5 ml-auto">
                    <button type="button" onclick="closeCellCommentPopover()"
                        class="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 font-bold text-[11px] transition">
                        Cancel
                    </button>
                    <button type="button" id="btn-save-cell-comment" onclick="saveCellComment()"
                        class="px-3.5 py-1.5 rounded-lg bg-slate-900 hover:bg-emerald-600 text-white font-bold text-[11px] transition shadow-2xs">
                        Save Comment
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        @php
            $initialCommentsMap = [];
            foreach ($plans as $planItem) {
                foreach ($planItem->comments as $c) {
                    $initialCommentsMap["{$planItem->id}:{$c->cell_key}"] = [
                        'bed2_plan_id' => $planItem->id,
                        'cell_key' => $c->cell_key,
                        'comment' => $c->comment,
                        'author' => $c->user?->name ?? 'Division Chief',
                    ];
                }
            }
            foreach (($pendingPlans ?? collect()) as $planItem) {
                foreach ($planItem->comments as $c) {
                    $initialCommentsMap["{$planItem->id}:{$c->cell_key}"] = [
                        'bed2_plan_id' => $planItem->id,
                        'cell_key' => $c->cell_key,
                        'comment' => $c->comment,
                        'author' => $c->user?->name ?? 'Division Chief',
                    ];
                }
            }
        @endphp
        const cellCommentsMap = @json($initialCommentsMap);
        let hasOverallComment = {{ ($overallComment || ($hasPendingReturnRemarks ?? false)) ? 'true' : 'false' }};
        const hasUnbalancedPending = {{ $unbalancedPendingCount > 0 ? 'true' : 'false' }};
        const hasPendingIndicators = {{ $pendingIndicatorCount > 0 ? 'true' : 'false' }};
        let activeCellEl = null;
        let activePlanId = null;
        let activeCellKey = null;

        function hasUnsavedOverallAnyText() {
            const input = document.getElementById('overall-draft-comment-input');
            return Boolean(input && input.value.trim().length > 0);
        }

        function hasUnsavedCellDraftText() {
            const pop = document.getElementById('cell-comment-popover');
            const input = document.getElementById('cell-comment-input');
            return Boolean(pop && !pop.classList.contains('hidden') && input && input.value.trim().length > 0);
        }

        function updateTotalCommentCounters() {
            const count = Object.keys(cellCommentsMap).length;
            const totalEl = document.getElementById('total-cell-comments');
            const totalPill = document.getElementById('total-cell-comments-pill');
            if (totalEl) totalEl.textContent = count;
            if (totalPill) {
                totalPill.className = count > 0
                    ? 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black border bg-rose-50 text-rose-800 border-rose-200'
                    : 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black border bg-white text-slate-500 border-slate-200';
            }

            const hasTypedDraftComment = (!hasOverallComment && hasUnsavedOverallAnyText()) || hasUnsavedCellDraftText();
            const hasAnyBlockingComment = count > 0 || hasOverallComment || hasTypedDraftComment;
            const endorseBtn = document.getElementById('btn-endorse-entire-bed');
            const commentLockBanner = document.getElementById('endorsement-comments-lock-banner');
            const commentLockMsg = document.getElementById('endorsement-comments-lock-message');
            if (endorseBtn) {
                endorseBtn.disabled = hasUnbalancedPending || hasAnyBlockingComment;
                if (hasAnyBlockingComment) {
                    endorseBtn.title = 'Review comments or unsaved comment notes are present. Return the BED-2 for revision or clear all comments before endorsing to PMO.';
                } else if (!hasUnbalancedPending) {
                    endorseBtn.removeAttribute('title');
                }
            }
            if (commentLockBanner && hasPendingIndicators) {
                commentLockBanner.classList.toggle('hidden', !hasAnyBlockingComment);
            }
            if (commentLockMsg) {
                if (hasTypedDraftComment && count === 0 && !hasOverallComment) {
                    commentLockMsg.innerHTML = '<strong>Endorsement Locked:</strong> You have an unsaved review comment typed below. Save it or return the BED-2 to encoders, or clear the box to endorse to PMO.';
                } else {
                    commentLockMsg.innerHTML = '<strong>Endorsement Locked:</strong> Review comments are attached to this BED-2. It cannot be endorsed to PMO while comments exist&mdash;please return it to the encoder for editing or clear all comments first.';
                }
            }
            const modalInfo = document.getElementById('return-modal-cell-comment-info');
            const modalOverallInfo = document.getElementById('return-modal-overall-comment-info');
            const modalCount = document.getElementById('return-modal-cell-comment-count');
            const remarksInput = document.getElementById('whole-bed-return-remarks');
            const remarksLabel = document.getElementById('return-remarks-label');
            const hasModalAttachment = count > 0 || hasOverallComment || hasUnsavedOverallAnyText();
            if (modalCount) modalCount.textContent = count;
            if (modalInfo) modalInfo.classList.toggle('hidden', count === 0);
            if (modalOverallInfo) modalOverallInfo.classList.toggle('hidden', !hasOverallComment);
            if (remarksInput) {
                remarksInput.required = !hasModalAttachment;
                remarksInput.placeholder = hasModalAttachment
                    ? 'Optional additional return note (your comments are already attached)...'
                    : 'Specify adjustments or corrections needed in the BED-2 plan...';
            }
            if (remarksLabel) {
                remarksLabel.innerHTML = hasModalAttachment
                    ? 'General Revision Note <span class="text-slate-400 font-normal">(Optional)</span>'
                    : 'Revision Remarks / Instructions <span class="text-rose-500">*</span>';
            }
        }

        async function saveOverallComment() {
            const input = document.getElementById('overall-draft-comment-input');
            const feedback = document.getElementById('overall-comment-feedback');
            const saveBtn = document.getElementById('btn-save-overall-comment');
            const deleteBtn = document.getElementById('btn-delete-overall-comment');
            const savedBadge = document.getElementById('overall-comment-saved-badge');
            const text = (input?.value || '').trim();

            if (!text) {
                feedback.textContent = 'Please enter an overall comment or click Clear Overall.';
                feedback.className = 'text-[11px] font-semibold text-rose-600';
                return;
            }

            saveBtn.disabled = true;
            try {
                const res = await fetch(`{{ route('head.reviews.overall-comment.store', ['year' => $selectedYear]) }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        comment: text,
                        operating_unit_id: {{ $operatingUnit?->id ?? 'null' }},
                        fund_source_id: {{ $selectedFundSourceId ?? 'null' }},
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Could not save overall comment.');
                }

                hasOverallComment = true;
                if (deleteBtn) deleteBtn.classList.remove('hidden');
                if (savedBadge) {
                    savedBadge.textContent = `Saved • ${data.overall_comment.updated_at || 'Just now'}`;
                    savedBadge.classList.remove('hidden');
                }
                feedback.textContent = 'Overall draft comment saved.';
                feedback.className = 'text-[11px] font-semibold text-emerald-700';
                updateTotalCommentCounters();
            } catch (err) {
                feedback.textContent = err.message || 'Error saving overall comment.';
                feedback.className = 'text-[11px] font-semibold text-rose-600';
            } finally {
                saveBtn.disabled = false;
            }
        }

        async function deleteOverallComment() {
            const input = document.getElementById('overall-draft-comment-input');
            const feedback = document.getElementById('overall-comment-feedback');
            const deleteBtn = document.getElementById('btn-delete-overall-comment');
            const savedBadge = document.getElementById('overall-comment-saved-badge');

            try {
                const res = await fetch(`{{ route('head.reviews.overall-comment.destroy', ['year' => $selectedYear]) }}`, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        operating_unit_id: {{ $operatingUnit?->id ?? 'null' }},
                        fund_source_id: {{ $selectedFundSourceId ?? 'null' }},
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Could not clear overall comment.');
                }

                hasOverallComment = false;
                if (input) input.value = '';
                if (deleteBtn) deleteBtn.classList.add('hidden');
                if (savedBadge) savedBadge.classList.add('hidden');
                document.querySelectorAll('.division-return-remark-badge').forEach(el => el.classList.add('hidden'));
                feedback.textContent = 'Overall draft comment cleared.';
                feedback.className = 'text-[11px] font-semibold text-slate-600';
                updateTotalCommentCounters();
            } catch (err) {
                feedback.textContent = err.message || 'Error clearing overall comment.';
                feedback.className = 'text-[11px] font-semibold text-rose-600';
            }
        }

        function openCellCommentPopover(cellEl, event) {
            if (event) event.stopPropagation();

            activeCellEl = cellEl;
            activePlanId = cellEl.dataset.planId;
            activeCellKey = cellEl.dataset.cellKey;

            const key = `${activePlanId}:${activeCellKey}`;
            const existing = cellCommentsMap[key];

            document.getElementById('popover-cell-label').textContent = cellEl.dataset.cellLabel || 'Cell Comment';
            document.getElementById('popover-indicator-label').textContent = cellEl.dataset.indicatorLabel || '';
            const input = document.getElementById('cell-comment-input');
            input.value = existing ? existing.comment : '';
            document.getElementById('cell-comment-error').classList.add('hidden');
            document.getElementById('btn-delete-cell-comment').classList.toggle('hidden', !existing);

            const popover = document.getElementById('cell-comment-popover');
            popover.classList.remove('hidden');

            const rect = cellEl.getBoundingClientRect();
            const popWidth = 320;
            const popHeight = popover.offsetHeight || 190;
            let left = rect.left + (rect.width / 2) - (popWidth / 2);
            left = Math.max(12, Math.min(left, window.innerWidth - popWidth - 12));

            let top = rect.bottom + 6;
            if (top + popHeight > window.innerHeight - 12 && rect.top - popHeight - 6 > 12) {
                top = rect.top - popHeight - 6;
            }
            popover.style.left = `${left}px`;
            popover.style.top = `${top}px`;

            setTimeout(() => input.focus(), 20);
        }

        function closeCellCommentPopover() {
            document.getElementById('cell-comment-popover').classList.add('hidden');
            activeCellEl = null;
            activePlanId = null;
            activeCellKey = null;
            updateTotalCommentCounters();
        }

        function applyCellVisualState(cellEl, cellKey, commentText) {
            const marker = cellEl.querySelector('[data-cell-marker]');
            if (marker) marker.classList.toggle('hidden', !commentText);

            if (['program', 'activity', 'sub_activity', 'sub_group', 'indicator'].includes(cellKey)) {
                cellEl.classList.toggle('bg-rose-50/40', Boolean(commentText));
                const preview = cellEl.querySelector('[data-cell-preview]');
                const previewText = cellEl.querySelector('[data-cell-preview-text]');
                if (preview && previewText) {
                    previewText.textContent = commentText || '';
                    preview.classList.toggle('hidden', !commentText);
                }
            } else {
                const defaultBg = cellEl.dataset.defaultBg || '';

                if (commentText) {
                    if (defaultBg) cellEl.classList.remove(defaultBg);
                    cellEl.classList.add('bg-rose-50/70', 'ring-1', 'ring-inset', 'ring-rose-300');
                } else {
                    cellEl.classList.remove('bg-rose-50/70', 'ring-1', 'ring-inset', 'ring-rose-300');
                    if (defaultBg) cellEl.classList.add(defaultBg);
                }

                const badge = cellEl.querySelector('[data-cell-badge]');
                if (badge) {
                    badge.textContent = commentText ? `💬 ${commentText}` : '';
                    badge.classList.toggle('hidden', !commentText);
                    badge.classList.toggle('block', Boolean(commentText));
                }
            }

            cellEl.title = commentText || `Click to comment on ${cellEl.dataset.cellLabel || 'cell'}`;
        }

        async function saveCellComment() {
            if (!activePlanId || !activeCellKey || !activeCellEl) return;
            const input = document.getElementById('cell-comment-input');
            const errEl = document.getElementById('cell-comment-error');
            const text = input.value.trim();
            if (!text) {
                errEl.textContent = 'Please enter a comment or click Clear Comment.';
                errEl.classList.remove('hidden');
                return;
            }

            const saveBtn = document.getElementById('btn-save-cell-comment');
            saveBtn.disabled = true;
            try {
                const res = await fetch(`{{ url('head/for-review/plans') }}/${activePlanId}/comments`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        cell_key: activeCellKey,
                        comment: text,
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Could not save comment.');
                }

                cellCommentsMap[`${activePlanId}:${activeCellKey}`] = data.comment;
                applyCellVisualState(activeCellEl, activeCellKey, data.comment.comment);
                updateTotalCommentCounters();
                closeCellCommentPopover();
            } catch (err) {
                errEl.textContent = err.message || 'Error saving comment.';
                errEl.classList.remove('hidden');
            } finally {
                saveBtn.disabled = false;
            }
        }

        async function deleteCellComment() {
            if (!activePlanId || !activeCellKey || !activeCellEl) return;
            try {
                const res = await fetch(`{{ url('head/for-review/plans') }}/${activePlanId}/comments/${activeCellKey}`, {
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

                delete cellCommentsMap[`${activePlanId}:${activeCellKey}`];
                applyCellVisualState(activeCellEl, activeCellKey, null);
                updateTotalCommentCounters();
                closeCellCommentPopover();
            } catch (err) {
                const errEl = document.getElementById('cell-comment-error');
                errEl.textContent = err.message || 'Error clearing comment.';
                errEl.classList.remove('hidden');
            }
        }

        document.addEventListener('click', function(e) {
            const popover = document.getElementById('cell-comment-popover');
            if (!popover.classList.contains('hidden') && !e.target.closest('#cell-comment-popover') && !e.target.closest('.review-cell')) {
                closeCellCommentPopover();
            }
        });

        function openWholeBedReturnModal() {
            const overallInput = document.getElementById('overall-draft-comment-input');
            const remarksInput = document.getElementById('whole-bed-return-remarks');
            if (overallInput && remarksInput && !remarksInput.value.trim() && overallInput.value.trim()) {
                remarksInput.value = overallInput.value.trim();
            }
            updateTotalCommentCounters();
            const modal = document.getElementById('whole-bed-return-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeWholeBedReturnModal() {
            const modal = document.getElementById('whole-bed-return-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        document.addEventListener('DOMContentLoaded', function() {
            const overallInput = document.getElementById('overall-draft-comment-input');
            const cellInput = document.getElementById('cell-comment-input');
            const endorseForm = document.getElementById('form-endorse-entire-bed');

            if (overallInput) {
                overallInput.addEventListener('input', updateTotalCommentCounters);
            }
            if (cellInput) {
                cellInput.addEventListener('input', updateTotalCommentCounters);
            }
            if (endorseForm) {
                endorseForm.addEventListener('submit', function(e) {
                    updateTotalCommentCounters();
                    const count = Object.keys(cellCommentsMap).length;
                    const hasTypedDraftComment = (!hasOverallComment && hasUnsavedOverallAnyText()) || hasUnsavedCellDraftText();
                    const hasBlocking = hasUnbalancedPending || count > 0 || hasOverallComment || hasTypedDraftComment;
                    if (hasBlocking) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        const msg = hasUnbalancedPending
                            ? 'Monthly targets are unbalanced. Please return the BED-2 to division encoders first.'
                            : 'Review comments or unsaved comment notes are present. Please clear all comments or return the BED-2 to division encoders instead of endorsing to PMO.';
                        if (typeof window.appAlert === 'function') {
                            window.appAlert(msg, 'Endorsement Blocked', 'rose');
                        }
                    }
                });
            }

            updateTotalCommentCounters();
        });
    </script>
@endsection
