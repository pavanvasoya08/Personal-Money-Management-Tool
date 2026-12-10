{{-- Row / dropdown action menu (keyboard accessible through Bootstrap). Fill with <x-dropdown-item>. --}}
@props(['label' => 'Actions', 'icon' => 'bi-three-dots', 'text' => null, 'align' => 'end'])
<div {{ $attributes->class('dropdown') }}>
    @if ($text)
        <button class="btn btn-default dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">{{ $text }}</button>
    @else
        <button class="btn btn-plain btn-sm btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="{{ $label }}">
            <i class="bi {{ $icon }}" aria-hidden="true"></i><span class="visually-hidden">{{ $label }}</span>
        </button>
    @endif
    <ul class="dropdown-menu dropdown-menu-{{ $align }}">{{ $slot }}</ul>
</div>
