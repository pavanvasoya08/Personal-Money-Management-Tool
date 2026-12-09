@props(['href', 'icon' => 'bi-circle', 'active' => false, 'badge' => null])
<a href="{{ $href }}" {{ $attributes->class(['pmm-nav-link', 'active' => $active]) }} @if ($active) aria-current="page" @endif title="{{ trim(strip_tags($slot)) }}">
    <i class="bi {{ $icon }}" aria-hidden="true"></i>
    <span class="pmm-nav-label">{{ $slot }}</span>
    @if ($badge)
        <span class="pmm-nav-badge">{{ $badge }}<span class="visually-hidden"> pending</span></span>
    @endif
</a>
