{{--
    Summary figure card, as on the owner-approved design canvas: label, figure, optional "foot" line. Put the
    figure in the slot (usually <x-money>). tone colours the figure: income (green), expense (red), warning
    (amber); any other tone leaves it in the text colour.
--}}
@props(['label', 'tone' => null])
<div {{ $attributes->class(['pmm-card', 'pmm-kpi', 'is-'.$tone => in_array($tone, ['income', 'expense', 'warning'], true)]) }}>
    <div class="pmm-kpi-label">{{ $label }}</div>
    <div class="pmm-kpi-value">{{ $slot }}</div>
    @isset($foot)<div class="pmm-kpi-foot">{{ $foot }}</div>@endisset
</div>
