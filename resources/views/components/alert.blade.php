{{-- Inline message. tone: info | success | warning | danger | secondary. Danger alerts are announced immediately. --}}
@props(['tone' => 'info', 'icon' => null, 'dismissible' => false])
@php
    $icon ??= ['info' => 'icon-info', 'warning' => 'icon-triangle-alert', 'success' => 'icon-circle-check', 'danger' => 'icon-octagon-x', 'secondary' => 'icon-info'][$tone] ?? 'icon-info';
@endphp
<div {{ $attributes->class(['alert', 'alert-'.$tone, 'alert-dismissible fade show' => $dismissible]) }} role="{{ $tone === 'danger' ? 'alert' : 'status' }}">
    <i class="{{ $icon }} alert-icon" aria-hidden="true"></i>
    <div>{{ $slot }}</div>
    @if ($dismissible)
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    @endif
</div>
