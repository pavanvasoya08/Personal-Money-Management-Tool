{{-- Definition list of label/value pairs (profile and account details). Pass ['Label' => 'value', …]. --}}
@props(['items' => []])
<dl {{ $attributes->class('pmm-kv mb-0') }}>
    @foreach ($items as $label => $value)
        <dt>{{ $label }}</dt>
        <dd>{{ $value === null || $value === '' ? '—' : $value }}</dd>
    @endforeach
</dl>
