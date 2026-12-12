{{--
    Empty, no-results, error or access-denied state. kind: empty | no-results | error | denied (sets the
    default icon, tone and title); the slot holds the explanation, "action" slot an optional button.
--}}
@props(['kind' => 'empty', 'title' => null, 'icon' => null, 'tone' => null])
@php
    $defaults = [
        'empty' => ['icon-inbox', null, 'Nothing here yet'],
        'no-results' => ['icon-search', null, 'No results'],
        'error' => ['icon-octagon-alert', 'expense', 'Something went wrong'],
        'denied' => ['icon-ban', 'expense', 'Access denied'],
    ][$kind] ?? ['icon-inbox', null, 'Nothing here yet'];
@endphp
<div {{ $attributes->class('pmm-state') }} role="{{ $kind === 'error' ? 'alert' : 'status' }}">
    <div @class(['pmm-state-icon', 'tone-'.($tone ?? $defaults[1]) => $tone ?? $defaults[1]])><i class="{{ $icon ?? $defaults[0] }}" aria-hidden="true"></i></div>
    <div class="pmm-state-title">{{ $title ?? $defaults[2] }}</div>
    <p class="mb-3 fs-sm">{{ $slot }}</p>
    {{ $action ?? '' }}
</div>
