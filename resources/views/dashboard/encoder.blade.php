@extends('layouts.app')
@section('title', 'OU Encoder Workspace')

@section('content')
    @php
        $cycleStart = $activeCycle ? \Illuminate\Support\Carbon::parse($activeCycle->window_start) : null;
        $cycleEnd = $activeCycle ? \Illuminate\Support\Carbon::parse($activeCycle->window_end) : null;
        $submittableCount = $draftCount + $returnedCount;
        $underReviewIndicators = $submittedToHeadCount + $endorsedToPmoCount;
        $pendingBedCount = $pendingBedCount ?? ($submittableCount > 0 ? 1 : 0);
        $underReviewBedCount = $underReviewBedCount ?? ($underReviewIndicators > 0 ? 1 : 0);
        $approvedBedCount = $approvedBedCount ?? (($totalIndicators > 0 && $approvedCount === $totalIndicators) ? 1 : 0);
        $representativePlan = $returnedPlans->first() ?? $draftPlans->first() ?? $myPlans->first();
        $returnedRemarks = $returnedPlans->pluck('remarks')->filter()->unique()->values();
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
                    <span>✍️</span> OU Accomplishment Encoding Desk &bull;
                    {{ $operatingUnit?->name ?? 'Operating Unit' }}
                </div>
                <div
                    class="flex items-center gap-3 bg-white/10 backdrop-blur-md px-3.5 py-1.5 rounded-xl border border-white/10 text-xs">
                    <span class="text-slate-300">Fiscal Period:</span>
                    <span class="font-bold text-emerald-400">FY {{ $currentYear }}</span>
                    <span class="text-slate-400">&bull;</span>
                    @if ($activeCycle && $cycleEnd)
                        <span class="text-white font-medium">Window: Closes {{ $cycleEnd->format('M d') }}</span>
                    @else
                        <span class="text-slate-300 font-medium">Standard Window</span>
                    @endif
                </div>
            </div>

            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 relative z-10 pt-1">
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight">
                        {{ $operatingUnit?->name ?? 'Operating Unit' }} Physical Inputs</h2>
                    <p class="text-xs text-slate-300 mt-1 max-w-2xl">
                        Encode monthly actual physical accomplishments, establish BED-2 annual target baselines, and
                        submit them for Division Chief endorsement.
                    </p>
                </div>

                <div class="flex items-center gap-3 shrink-0">
                    <div class="text-right">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Approved Baselines</p>
                        <p class="text-base font-extrabold text-emerald-400">{{ $approvedCount }} / {{ $totalIndicators }} Indicators</p>
                    </div>
                    <div class="w-px h-8 bg-white/20"></div>
                    <div class="text-right">
                        <p class="text-[10px] uppercase font-bold text-slate-400">Pending Submission</p>
                        <p class="text-base font-extrabold text-amber-400">{{ $pendingBedCount }} BED-2</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Metric Tiles -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Assigned Indicators</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-blue-50 border border-blue-200/60 flex items-center justify-center text-blue-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ $totalIndicators }} <span
                            class="text-sm font-semibold text-slate-400">Indicators</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-blue-700 font-bold bg-blue-50 px-2 py-0.5 rounded-lg">FY {{ $currentYear }}</span>
                        <a href="{{ route('bed2-plans.create', ['year' => $currentYear]) }}" class="text-emerald-700 font-bold hover:underline">
                            {{ $myPlans->isNotEmpty() ? 'Open BED-2 Sheet' : '+ Create BED-2' }}
                        </a>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Pending Submission</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-amber-50 border border-amber-200/60 flex items-center justify-center text-amber-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-amber-600 tracking-tight">{{ $pendingBedCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-amber-700 font-bold bg-amber-50 px-2 py-0.5 rounded-lg">
                            @if ($returnedCount > 0)
                                {{ $returnedCount }} Returned Indicator(s)
                            @elseif ($draftCount > 0)
                                {{ $draftCount }} Draft Indicator(s)
                            @else
                                Awaiting Chief Submission
                            @endif
                        </span>
                        <span class="text-slate-400 font-medium">{{ $submittableCount > 0 ? 'Ready to Submit' : 'None Pending' }}</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Under Review</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-indigo-50 border border-indigo-200/60 flex items-center justify-center text-indigo-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-slate-900 tracking-tight">{{ $underReviewBedCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-indigo-700 font-bold bg-indigo-50 px-2 py-0.5 rounded-lg">{{ $submittedToHeadBedCount ?? ($submittedToHeadCount > 0 ? 1 : 0) }} Chief / {{ $endorsedToPmoBedCount ?? ($endorsedToPmoCount > 0 ? 1 : 0) }} PMO</span>
                        <span class="text-slate-400 font-medium">Locked</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Approved Baselines</span>
                    <div
                        class="w-11 h-11 rounded-xl bg-emerald-50 border border-emerald-200/60 flex items-center justify-center text-emerald-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="text-3xl font-extrabold text-emerald-600 tracking-tight">{{ $approvedBedCount }} <span
                            class="text-sm font-semibold text-slate-400">BED-2</span></h3>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded-lg">Official Baseline</span>
                        <span class="text-slate-400 font-medium">Locked</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Live Monthly Accomplishment Quick Card -->
        @if ($approvedBedCount > 0)
            @php
                $encMonthLabel = $activeCycle?->name ?? (\Carbon\Carbon::create()->month($currentMonthNumber)->format('F') . " {$currentYear}");
                $encPeriodOpen = $activeCycle && $activeCycle->isCurrentlyOpen();
                $monthlyFundEntries = collect($approvedFundSourcesForMonthly ?? []);
                $firstMonthlyEntry = $monthlyFundEntries->first();
                $primaryMonthlyFsId = $firstMonthlyEntry['fund_source']->id ?? $currentMonthlyReport?->fund_source_id;
                $encReportStatus = $firstMonthlyEntry['status'] ?? ($currentMonthlyReport?->status ?? 'draft');
            @endphp
            <div class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs overflow-hidden">
                <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl {{ $encPeriodOpen ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }} flex items-center justify-center shrink-0">
                            📊
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h4 class="font-extrabold text-sm text-slate-900">Monthly Physical Accomplishment ({{ $encMonthLabel }})</h4>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase {{ $encPeriodOpen ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $encPeriodOpen ? 'Window Open' : 'Window Closed' }}
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-blue-50 text-blue-800 border border-blue-200/70">
                                    Report: {{ str_replace('_', ' ', $encReportStatus) }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">
                                @if ($encReportStatus === 'returned' && ($firstMonthlyEntry['report']?->remarks ?? $currentMonthlyReport?->remarks))
                                    Revision requested: {{ $firstMonthlyEntry['report']?->remarks ?? $currentMonthlyReport?->remarks }}
                                @elseif ($encPeriodOpen)
                                    Your FY {{ $currentYear }} BED-2 baseline is approved. Encode actual monthly outputs and Root Cause Analysis if below 100%.
                                @else
                                    Reporting period is currently closed. Request an unlock if late revisions are needed.
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        @if (! $encPeriodOpen)
                            <a href="{{ route('unlock-requests.index', array_filter(['year' => $currentYear, 'month' => $currentMonthNumber, 'fund_source_id' => $primaryMonthlyFsId])) }}"
                                class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs transition whitespace-nowrap">
                                Request Unlock
                            </a>
                        @endif
                        <a href="{{ route('monthly-reports.index', array_filter(['year' => $currentYear, 'month' => $currentMonthNumber, 'fund_source_id' => $primaryMonthlyFsId])) }}"
                            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-xs transition whitespace-nowrap">
                            Open Monthly Sheet &rarr;
                        </a>
                    </div>
                </div>
                @if ($monthlyFundEntries->isNotEmpty())
                    <div class="px-4 py-2.5 border-t border-slate-100 bg-slate-50/60 flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Monthly Status by Fund Source:</span>
                        @foreach ($monthlyFundEntries as $entry)
                            @php
                                $mFs = $entry['fund_source'];
                                $mStatus = $entry['status'];
                                $mBadgeCls = match ($mStatus) {
                                    'evaluated' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                    'head_approved' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                                    'submitted' => 'bg-amber-100 text-amber-800 border-amber-200',
                                    'returned' => 'bg-rose-100 text-rose-800 border-rose-200',
                                    default => 'bg-slate-100 text-slate-600 border-slate-200',
                                };
                            @endphp
                            <a href="{{ route('monthly-reports.index', ['year' => $currentYear, 'month' => $currentMonthNumber, 'fund_source_id' => $mFs->id]) }}"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-white border border-slate-200 hover:border-emerald-300 text-[11px] shadow-2xs transition">
                                <span class="font-black text-indigo-800">{{ $mFs->code }}</span>
                                <span class="px-1.5 py-0.2 rounded-full text-[9.5px] font-extrabold border {{ $mBadgeCls }}">
                                    {{ ucfirst(str_replace('_', ' ', $mStatus)) }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        @if ($returnedCount > 0 || ($overallComment ?? null))
            <!-- Returned / Review Comment Alert Box -->
            <div class="p-4 rounded-2xl {{ $returnedCount > 0 ? 'bg-rose-50 border-rose-200' : 'bg-indigo-50 border-indigo-200' }} border flex items-start gap-3">
                <div class="w-8 h-8 rounded-xl {{ $returnedCount > 0 ? 'bg-rose-600' : 'bg-indigo-600' }} text-white flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div class="flex-1">
                    @if ($returnedCount > 0)
                        @php $returnedFundCount = max(1, $returnedPlans->pluck('fund_source_id')->unique()->count()); @endphp
                        <h4 class="font-extrabold text-sm text-rose-900">{{ $returnedFundCount }} BED-2 Returned for Revision</h4>
                        <p class="text-xs text-rose-700 mt-0.5">Please open your BED-2 draft to review the Division Chief's remarks or cell comments, make the necessary corrections, and re-submit your FY {{ $currentYear }} BED-2 as one whole submission.</p>
                    @else
                        <h4 class="font-extrabold text-sm text-indigo-900">Division Chief Overall Comment on FY {{ $currentYear }} BED-2</h4>
                    @endif
                    @if ($overallComment ?? null)
                        <div class="mt-2 p-2.5 rounded-xl bg-white/90 border {{ $returnedCount > 0 ? 'border-rose-200/80' : 'border-indigo-200/80' }} text-xs text-slate-800">
                            <span class="font-extrabold text-indigo-700">Overall Comment:</span>
                            <span class="font-semibold">{{ $overallComment->comment }}</span>
                        </div>
                    @endif
                    @if ($returnedRemarks->isNotEmpty())
                        <div class="mt-2 space-y-1">
                            @foreach ($returnedRemarks as $remarkText)
                                @if (! ($overallComment ?? null) || ! str_contains($remarkText, $overallComment->comment))
                                    <p class="text-xs font-semibold text-rose-800 italic">{{ $remarkText }}</p>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <!-- Whole-BED Action Card -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-5 {{ $myPlans->isEmpty() ? 'border-b border-slate-100' : '' }} flex flex-col sm:flex-row justify-between sm:items-center gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="font-extrabold text-base text-slate-900">{{ $operatingUnit?->name }} FY {{ $currentYear }} BED-2</h3>
                        @if ($representativePlan)
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold border {{ $representativePlan->statusBadgeClass() }}">
                                {{ $representativePlan->statusLabel() }}
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-400 mt-0.5">Manage annual physical targets and monthly accomplishment submissions as one BED-2 document for FY {{ $currentYear }}.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($myPlans->isNotEmpty())
                        @php
                            $submittableFundSubmissions = collect($encoderFundSubmissions ?? [])->filter(fn (array $sub): bool => ($sub['submittable_count'] ?? 0) > 0)->values();
                            $singleSubmittableFsId = $submittableFundSubmissions->count() === 1 ? $submittableFundSubmissions->first()['fund_source_id'] : null;
                        @endphp
                        @if ($submittableCount > 0)
                            <a href="{{ route('bed2-plans.create', array_filter(['year' => $currentYear, 'fund_source_id' => $singleSubmittableFsId])) }}"
                                class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-sm transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                                <span>Open BED-2 Draft to Edit</span>
                            </a>
                            @if ($operatingUnit)
                                <form action="{{ route('bed2-plans.batch-submit-head') }}" method="POST"
                                    class="inline-flex flex-wrap items-center gap-2"
                                    data-confirm="Submit your FY {{ $currentYear }} BED-2 to Division Chief for review?"
                                    data-confirm-title="Submit BED-2 to Division Chief"
                                    data-confirm-button="Submit BED-2"
                                    data-confirm-tone="amber">
                                    @csrf
                                    <input type="hidden" name="year" value="{{ $currentYear }}">
                                    <input type="hidden" name="operating_unit_id" value="{{ $operatingUnit->id }}">
                                    @if ($submittableFundSubmissions->count() === 1)
                                        <input type="hidden" name="fund_source_id" value="{{ $singleSubmittableFsId }}">
                                    @elseif ($submittableFundSubmissions->count() > 1)
                                        <select name="fund_source_id" aria-label="Funding Source to Submit"
                                            class="px-2.5 py-2 rounded-xl border border-amber-300 bg-amber-50/70 text-amber-950 font-bold text-xs focus:outline-none focus:ring-2 focus:ring-amber-500">
                                            @foreach ($submittableFundSubmissions as $subFs)
                                                @php $subFsModel = $subFs['fund_source']; @endphp
                                                <option value="{{ $subFs['fund_source_id'] }}">
                                                    [{{ $subFsModel?->code ?? 'GAA' }}] {{ $subFsModel?->name ?? 'Regular / GAA' }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @endif
                                    <button type="submit"
                                        class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-extrabold text-xs shadow-sm transition flex items-center gap-1.5">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                                        </svg>
                                        <span>Submit BED-2 to Head</span>
                                    </button>
                                </form>
                            @endif
                        @else
                            <a href="{{ route('bed2-plans.index', ['year' => $currentYear]) }}"
                                class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-extrabold text-xs shadow-2xs transition flex items-center gap-1.5">
                                <span>View BED-2 Submission</span>
                            </a>
                        @endif
                    @else
                        <a href="{{ route('bed2-plans.create', ['year' => $currentYear]) }}"
                            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-sm transition flex items-center gap-1.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Create BED-2 Draft</span>
                        </a>
                    @endif
                </div>
            </div>

            @if (! empty($encoderFundSubmissions) && $encoderFundSubmissions->isNotEmpty())
                <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/60 flex flex-wrap items-center gap-2.5">
                    <span class="text-[10.5px] font-black uppercase tracking-wider text-slate-400">BED-2 by Fund Source:</span>
                    @foreach ($encoderFundSubmissions as $fsSub)
                        @php $fsModel = $fsSub['fund_source']; $fsRep = $fsSub['representative']; @endphp
                        <a href="{{ route('bed2-plans.index', ['year' => $currentYear, 'fund_source_id' => $fsSub['fund_source_id']]) }}"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-white border border-slate-200 hover:border-emerald-300 text-xs shadow-2xs transition">
                            <span class="font-black text-indigo-800">{{ $fsModel?->code ?? 'GAA' }}</span>
                            <span class="text-slate-500 text-[11px]">{{ $fsSub['indicator_count'] }} ind.</span>
                            @if ($fsRep)
                                <span class="px-1.5 py-0.2 rounded-full text-[9.5px] font-extrabold border {{ $fsRep->statusBadgeClass() }}">
                                    {{ $fsRep->statusLabel() }}
                                </span>
                            @endif
                        </a>
                    @endforeach
                    <a href="{{ route('bed2-plans.create', ['year' => $currentYear]) }}"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold text-[11px] transition ml-auto">
                        <span>+ Create Another Fund Source BED-2</span>
                    </a>
                </div>
            @endif

            @if ($myPlans->isEmpty())
                <div class="p-5">
                    <div class="py-10 text-center">
                        <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-2">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 4v16m8-8H4" />
                            </svg>
                        </div>
                        <h4 class="text-xs font-extrabold text-slate-800">No BED-2 Encoded Yet for {{ $operatingUnit?->name ?? 'Your Operating Unit' }}</h4>
                        <p class="text-[11px] text-slate-400 mt-1 max-w-sm mx-auto">
                            Create your division's BED-2 physical plan commitments for FY {{ $currentYear }}.
                        </p>
                        <a href="{{ route('bed2-plans.create', ['year' => $currentYear]) }}"
                            class="inline-flex items-center gap-1.5 mt-3 px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition shadow-sm">
                            <span>Create BED-2 Draft</span> &rarr;
                        </a>
                    </div>
                </div>
            @endif
        </div>

        @include('dashboard.partials._division-charts')

    </div>
@endsection
