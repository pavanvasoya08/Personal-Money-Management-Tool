{{--
    Select. :options is value => label, or group label => [value => label] for option groups (or pass <option>
    elements in the slot). Add data-searchable for long
    lists (searchable select behaviour arrives with the modules that need it).
--}}
@props(['name', 'label' => null, 'options' => [], 'value' => null, 'placeholder' => 'Select…', 'required' => false, 'help' => null, 'id' => null, 'col' => 'mb-3', 'size' => null])
@php
    $id ??= \App\View\FormField::id($name);
    $errorKey = \App\View\FormField::errorKey($name);
    $invalid = $errors->has($errorKey);
    $selected = old($errorKey, $value);
    $describedBy = trim(($invalid ? $id.'-error ' : '').($help ? $id.'-help' : '')) ?: null;
@endphp
<x-form.field :name="$name" :id="$id" :label="$label" :required="$required" :help="$help" :error-key="$errorKey" :col="$col">
    <select {{ $attributes->merge(['id' => $id, 'name' => $name, 'aria-describedby' => $describedBy, 'aria-invalid' => $invalid ? 'true' : null])->class(['form-select', 'form-select-'.$size => $size, 'is-invalid' => $invalid]) }} @required($required)>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            @if (is_array($optionLabel))
                @if ($optionLabel !== [])
                    <optgroup label="{{ $optionValue }}">
                        @foreach ($optionLabel as $groupValue => $groupLabel)
                            <option value="{{ $groupValue }}" @selected((string) $groupValue === (string) $selected)>{{ $groupLabel }}</option>
                        @endforeach
                    </optgroup>
                @endif
            @else
                <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) $selected)>{{ $optionLabel }}</option>
            @endif
        @endforeach
        {{ $slot }}
    </select>
</x-form.field>
