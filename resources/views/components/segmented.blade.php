{{-- Segmented control bound to a hidden input (works with forms). :options is value => label. --}}
@props(['name', 'options' => [], 'value' => null, 'label'])
@php $id = \App\View\FormField::id($name); $current = old(\App\View\FormField::errorKey($name), $value); @endphp
<div class="pmm-segmented" role="group" aria-label="{{ $label }}" data-input="{{ $id }}">
    @foreach ($options as $optionValue => $optionLabel)
        <button type="button" @class(['btn', 'active' => (string) $optionValue === (string) $current]) aria-pressed="{{ (string) $optionValue === (string) $current ? 'true' : 'false' }}" data-segment="{{ $optionValue }}">{{ $optionLabel }}</button>
    @endforeach
</div>
<input type="hidden" id="{{ $id }}" name="{{ $name }}" value="{{ $current }}">
