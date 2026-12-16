{{-- From / to date filters for a list (local days, both inclusive). Goes inside <x-table.toolbar>. --}}
@props(['label' => 'Date'])
<label class="visually-hidden" for="filter-from">{{ $label }} from</label>
<input type="date" id="filter-from" name="from" value="{{ request('from') }}" class="form-control w-auto" title="{{ $label }} from">
<label class="visually-hidden" for="filter-to">{{ $label }} to</label>
<input type="date" id="filter-to" name="to" value="{{ request('to') }}" class="form-control w-auto" title="{{ $label }} to">
<x-button type="submit" variant="default" size="sm">Apply</x-button>
