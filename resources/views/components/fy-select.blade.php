{{-- Financial year selector. :years is a list of App\Support\FinancialYear (the user's start month, D-13). --}}
@props(['name' => 'fy', 'years' => [], 'value' => null])
<select {{ $attributes->merge(['name' => $name])->class('form-select form-select-sm w-auto') }} aria-label="Financial year">
    @foreach ($years as $year)
        <option value="{{ $year->start->format('Y') }}" @selected((string) $value === $year->start->format('Y'))>{{ $year->label() }}</option>
    @endforeach
</select>
