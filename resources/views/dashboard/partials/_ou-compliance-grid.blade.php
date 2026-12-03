@php
    $ba = $bureauAnalytics ?? [];
    $monthNames = $ba['month_names'] ?? [];
    $periodsByMonth = $ba['periods_by_month'] ?? collect();
    $complianceRows = $ba['compliance_rows'] ?? [];
    $monthEvaluatedTotals = $ba['month_evaluated_totals'] ?? [];
    $expectedOuCount = (int) ($ba['expected_ou_count'] ?? 0);
@endphp

<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-100 flex flex-col lg:flex-row justify-between lg:items-center gap-3">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="font-extrabold text-base text-slate-900">Operating Units &times; Monthly Submission Compliance Matrix</h3>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200">
                    {{ count($complianceRows) }} OUs &times; 12 Months (FY {{ $currentYear }})
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">
                Click any unit-month cell to jump directly to its Monthly Accomplishment Report sheet.
            </p>
        </div>

        <!-- Status Legend -->
        <div class="flex flex-wrap items-center gap-2 text-[10px] font-extrabold">
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 border border-emerald-200">✓ Evaluated</span>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-100 text-indigo-800 border border-indigo-200">PMO Review</span>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 border border-amber-200">Chief Review</span>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-rose-100 text-rose-800 border border-rose-200">Returned</span>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-sky-100 text-sky-800 border border-sky-200">Draft</span>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-300 border-dashed">Open</span>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs border-collapse">
            <thead class="bg-slate-50 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="py-2.5 px-4 border-r border-slate-200 min-w-[185px] sticky left-0 bg-slate-50 z-10">Operating Unit</th>
                    @foreach ($monthNames as $mNum => $mShort)
                        @php
                            $period = $periodsByMonth->get($mNum);
                            $isOpenPeriod = $period && $period->isCurrentlyOpen();
                        @endphp
                        <th class="py-2.5 px-1.5 text-center border-r border-slate-100 min-w-[54px] {{ $isOpenPeriod ? 'bg-emerald-50/70 text-emerald-800' : '' }}">
                            <div>{{ $mShort }}</div>
                            @if ($isOpenPeriod)
                                <div class="text-[8px] font-extrabold text-emerald-600">● OPEN</div>
                            @endif
                        </th>
                    @endforeach
                    <th class="py-2.5 px-3 text-center min-w-[78px]">Evaluated</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($complianceRows as $row)
                    @php
                        $ou = $row['unit'];
                        $evalMonths = $row['evaluated_months'];
                    @endphp
                    <tr class="hover:bg-slate-50/70 transition">
                        <td class="py-2.5 px-4 border-r border-slate-200 sticky left-0 bg-white z-10">
                            <div class="flex items-center gap-2">
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-black bg-slate-100 text-slate-800 border border-slate-200 shrink-0">
                                    {{ $ou->code }}
                                </span>
                                <span class="font-bold text-slate-800 text-[11px] truncate max-w-[145px]" title="{{ $ou->name }}">
                                    {{ $ou->name }}
                                </span>
                            </div>
                        </td>
                        @foreach ($monthNames as $mNum => $mShort)
                            @php
                                $cell = $row['cells'][$mNum];
                                $pillClass = match ($cell['state']) {
                                    'evaluated' => 'bg-emerald-100 text-emerald-800 border-emerald-200 hover:bg-emerald-200',
                                    'head_approved' => 'bg-indigo-100 text-indigo-800 border-indigo-200 hover:bg-indigo-200',
                                    'submitted' => 'bg-amber-100 text-amber-800 border-amber-200 hover:bg-amber-200',
                                    'returned' => 'bg-rose-100 text-rose-800 border-rose-200 hover:bg-rose-200',
                                    'draft' => 'bg-sky-100 text-sky-800 border-sky-200 hover:bg-sky-200',
                                    'due' => 'bg-emerald-50 text-emerald-700 border-emerald-300 border-dashed hover:bg-emerald-100',
                                    'missing' => 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100',
                                    default => 'bg-slate-50/40 text-slate-300 border-slate-100',
                                };
                            @endphp
                            <td class="py-2 px-1 text-center border-r border-slate-100">
                                <a href="{{ $cell['url'] }}"
                                    title="{{ $ou->code }} &bull; {{ $mShort }} {{ $currentYear }}: {{ ucfirst(str_replace('_', ' ', $cell['state'])) }}"
                                    class="inline-flex items-center justify-center w-full py-1 px-1 rounded-md border text-[10px] font-extrabold transition {{ $pillClass }}">
                                    {{ $cell['label'] }}
                                </a>
                            </td>
                        @endforeach
                        <td class="py-2.5 px-3 text-center font-mono font-black text-xs {{ $evalMonths >= 11 ? 'text-emerald-700' : ($evalMonths > 0 ? 'text-slate-800' : 'text-slate-400') }}">
                            {{ $evalMonths }}/12
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="14" class="py-8 text-center text-slate-400 text-xs">
                            No active operating units configured.
                        </td>
                    </tr>
                @endforelse
            </tbody>
            @if (! empty($complianceRows))
                <tfoot class="bg-slate-50 border-t border-slate-200 text-[10px] font-black text-slate-600">
                    <tr>
                        <td class="py-2.5 px-4 border-r border-slate-200 sticky left-0 bg-slate-50 z-10">
                            Evaluated Units
                        </td>
                        @foreach ($monthNames as $mNum => $mShort)
                            @php $mTotal = (int) ($monthEvaluatedTotals[$mNum] ?? 0); @endphp
                            <td class="py-2.5 px-1 text-center border-r border-slate-100 font-mono {{ $mTotal > 0 ? 'text-emerald-700' : 'text-slate-400' }}">
                                {{ $mTotal }}/{{ $expectedOuCount }}
                            </td>
                        @endforeach
                        <td class="py-2.5 px-3 text-center font-mono text-slate-700">
                            {{ $ba['reports_evaluated'] ?? 0 }}/{{ $ba['reports_total'] ?? 0 }}
                        </td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
