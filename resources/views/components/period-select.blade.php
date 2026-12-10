{{-- Financial period selector (GET parameter). Ranges are resolved by the server in the user's timezone. --}}
@props(['name' => 'period', 'value' => 'this_month', 'options' => null])
@php
    $options ??= ['this_month' => 'This month', 'last_month' => 'Last month', 'this_quarter' => 'This quarter', 'this_fy' => 'This financial year', 'last_fy' => 'Last financial year', 'custom' => 'Custom range…'];
@endphp
<select {{ $attributes->merge(['name' => $name])->class('form-select form-select-sm w-auto') }} aria-label="Period">
    @foreach ($options as $key => $text)
        <option value="{{ $key }}" @selected($key === $value)>{{ $text }}</option>
    @endforeach
</select>
