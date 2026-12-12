{{-- Switch between a module's records and its Recycle Bin view (deleted records, restorable). --}}
@php $params = $params ?? []; @endphp
<ul class="nav nav-pills pmm-bin-switch mb-3" aria-label="Show">
    <li class="nav-item"><a @class(['nav-link', 'active' => ! $bin]) @if (! $bin) aria-current="page" @endif href="{{ route($route, $params) }}">{{ $label }}</a></li>
    @can($module.'.restore')
        <li class="nav-item"><a @class(['nav-link', 'active' => $bin]) @if ($bin) aria-current="page" @endif href="{{ route($route, $params + ['view' => 'deleted']) }}"><i class="bi bi-trash3 me-1" aria-hidden="true"></i>Recycle Bin</a></li>
    @endcan
</ul>
@if ($bin)
    <x-alert tone="secondary">Deleted records no longer count anywhere. Restore one to bring it back, or delete it permanently. The full Recycle Bin screen arrives later.</x-alert>
@endif
