{{-- Financial summary / balance card. Put the figure in the slot (usually <x-money>); "foot" slot for context. --}}
@props(['label', 'icon' => null, 'tone' => 'primary'])
<div {{ $attributes->class('pmm-card pmm-kpi') }}>
    <div class="pmm-kpi-top">
        <span class="pmm-kpi-label">{{ $label }}</span>
        @if ($icon)<span class="pmm-kpi-icon tone-{{ $tone }}" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>@endif
    </div>
    <div class="pmm-kpi-value">{{ $slot }}</div>
    @isset($foot)<div class="pmm-kpi-foot">{{ $foot }}</div>@endisset
</div>
