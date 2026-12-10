@props(['sizes' => [10, 25, 50, 100], 'param' => 'per_page', 'current' => 10])
<form method="GET" action="{{ url()->current() }}">
    @foreach (request()->except([$param, 'page']) as $key => $value)
        @if (is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
    @endforeach
    <label class="visually-hidden" for="pmm-page-size">Rows per page</label>
    <select id="pmm-page-size" name="{{ $param }}" class="form-select form-select-sm w-auto" data-auto-submit>
        @foreach ($sizes as $size)
            <option value="{{ $size }}" @selected((int) $current === $size)>{{ $size }} / page</option>
        @endforeach
    </select>
    <noscript><button type="submit" class="btn btn-sm btn-default">Apply</button></noscript>
</form>
