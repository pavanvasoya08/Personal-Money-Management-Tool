{{--
    Sortable column header. Sorting is server-side: the link toggles ?sort=<column>&dir=asc|desc and keeps the
    other query parameters. Only whitelist sortable columns in the controller.
--}}
@props(['column', 'align' => null])
@php
    $active = request('sort') === $column;
    $dir = $active && request('dir') === 'asc' ? 'desc' : 'asc';
    $state = $active ? (request('dir') === 'asc' ? 'ascending' : 'descending') : 'none';
    $icon = $active ? (request('dir') === 'asc' ? 'icon-arrow-up-narrow-wide' : 'icon-arrow-down-wide-narrow') : 'icon-arrow-up-down';
@endphp
<th scope="col" @class(['text-end' => $align === 'end']) aria-sort="{{ $state }}">
    <a class="pmm-sort" href="{{ request()->fullUrlWithQuery(['sort' => $column, 'dir' => $dir, 'page' => null]) }}">
        {{ $slot }}<i class="{{ $icon }}" aria-hidden="true"></i>
        <span class="visually-hidden">, sort {{ $dir === 'asc' ? 'ascending' : 'descending' }}</span>
    </a>
</th>
