{{--
    One icon action in a table row, with a tooltip on hover and keyboard focus. The label is the accessible name
    and the tooltip text. Give :href for a link, or :action (+ method) for a CSRF-protected form submit.
    The server checks permission again whatever is shown.
--}}
@props(['icon', 'label', 'href' => null, 'action' => null, 'method' => 'POST', 'tone' => null])
@php
    $classes = ['btn', 'btn-plain', 'btn-sm', 'btn-icon', 'pmm-row-action', 'text-danger' => $tone === 'danger'];
    $tip = ['data-bs-toggle' => 'tooltip', 'data-bs-placement' => 'top', 'data-bs-title' => $label, 'aria-label' => $label];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge($tip)->class($classes) }}><i class="bi {{ $icon }}" aria-hidden="true"></i></a>
@else
    <form method="POST" action="{{ $action }}" class="d-inline">
        @csrf
        @if (strtoupper($method) !== 'POST') @method($method) @endif
        <button type="submit" {{ $attributes->merge($tip)->class($classes) }}><i class="bi {{ $icon }}" aria-hidden="true"></i></button>
    </form>
@endif
