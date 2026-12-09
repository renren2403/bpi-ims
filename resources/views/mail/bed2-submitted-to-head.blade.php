<x-mail::message>
# BED-2 Physical Target Plan Awaiting Division Review

{{ $isSinglePlan ? 'A BED-2 Physical Target Plan has been submitted' : "{$planCount} BED-2 Physical Target Plans have been submitted" }} for **{{ $unitLabel }}** (**FY {{ $year }}**) and require your review and endorsement.

<x-mail::panel>
**Submission Details**

- **Operating Unit:** {{ $unitLabel }}
- **Fiscal Year:** FY {{ $year }}
@if (! empty($fundSourceLabel))
- **Funding Source:** {{ $fundSourceLabel }}
@endif
- **Submitted By:** {{ $submittedByName }} ({{ $submittedByEmail }})
- **Indicators Submitted:** {{ $planCount }}
- **Total Annual Target:** {{ $totalAnnualTarget }}
@if ($isSinglePlan && $papLabel)
- **Program / PAP:** {{ $papLabel }}
@endif
@if ($isSinglePlan && $indicatorName)
- **Key Indicator:** {{ $indicatorCode ? "{$indicatorCode} — " : '' }}{{ $indicatorName }}
@endif
- **Submitted On:** {{ $submittedAt }}
</x-mail::panel>

Please review the physical target allocations in the Division Chief Action Center. Once validated, you may endorse the plan(s) to PMO or return them to the encoder for revision.

<x-mail::button :url="$reviewUrl">
Review Submitted BED-2 Plan{{ $isSinglePlan ? '' : 's' }}
</x-mail::button>

Thank you,<br>
Bureau of Plant Industry - Integrated Performance Monitoring System (BPI-IPMS)
</x-mail::message>
