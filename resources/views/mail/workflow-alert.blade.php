<x-mail::message>
# {{ $heading }}

{{ $intro }}

@if (! empty($details))
<x-mail::panel>
@foreach ($details as $label => $value)
- **{{ $label }}:** {{ $value }}
@endforeach
</x-mail::panel>
@endif

{{ $closingText }}

<x-mail::button :url="$actionUrl">
{{ $actionLabel }}
</x-mail::button>

Thank you,<br>
Bureau of Plant Industry - Integrated Performance Monitoring System (BPI-IPMS)
</x-mail::message>
