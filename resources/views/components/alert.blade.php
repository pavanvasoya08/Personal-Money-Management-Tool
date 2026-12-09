{{-- Inline message. tone: info | success | warning | danger | secondary. Danger alerts are announced immediately. --}}
@props(['tone' => 'info', 'icon' => null, 'dismissible' => false])
@php
    $icon ??= ['info' => 'bi-info-circle', 'warning' => 'bi-exclamation-triangle', 'success' => 'bi-check-circle', 'danger' => 'bi-x-octagon', 'secondary' => 'bi-info-circle'][$tone] ?? 'bi-info-circle';
@endphp
<div {{ $attributes->class(['alert', 'alert-'.$tone, 'alert-dismissible fade show' => $dismissible]) }} role="{{ $tone === 'danger' ? 'alert' : 'status' }}">
    <i class="bi {{ $icon }} alert-icon" aria-hidden="true"></i>
    <div>{{ $slot }}</div>
    @if ($dismissible)
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    @endif
</div>
