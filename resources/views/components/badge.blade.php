{{-- Badge. tone: neutral | primary | success | warning | danger | info | income | expense | transfer | refund | obligation | live | frozen. Text always carries the meaning. --}}
@props(['tone' => 'neutral', 'icon' => null, 'dot' => false])
<span {{ $attributes->class(['pmm-badge', 'badge-'.$tone, 'pmm-badge-dot' => $dot]) }}>@if ($icon)<i class="bi {{ $icon }}" aria-hidden="true"></i>@endif{{ $slot }}</span>
