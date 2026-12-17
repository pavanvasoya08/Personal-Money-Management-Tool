@props(['href', 'active' => false, 'badge' => null])
<a href="{{ $href }}" {{ $attributes->class(['pmm-nav-link', 'active' => $active]) }} @if ($active) aria-current="page" @endif>
    <span class="pmm-nav-label">{{ $slot }}</span>
    @if ($badge)
        <span class="pmm-nav-badge">{{ $badge }}<span class="visually-hidden"> pending</span></span>
    @endif
</a>
