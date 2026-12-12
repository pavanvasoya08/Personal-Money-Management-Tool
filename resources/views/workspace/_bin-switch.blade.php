{{--
    Switch between a module's records and its Recycle Bin view (deleted records, restorable). Shown inside the
    list card, in the toolbar row (<x-slot:tabs> of <x-table>); the Recycle Bin notice is _bin-note.
--}}
@php $params = $params ?? []; @endphp
<ul class="nav nav-pills pmm-bin-switch" aria-label="Show">
    <li class="nav-item"><a @class(['nav-link', 'active' => ! $bin]) @if (! $bin) aria-current="page" @endif href="{{ route($route, $params) }}">{{ $label }}</a></li>
    @can($module.'.restore')
        <li class="nav-item"><a @class(['nav-link', 'active' => $bin]) @if ($bin) aria-current="page" @endif href="{{ route($route, $params + ['view' => 'deleted']) }}"><i class="icon-trash-2 me-1" aria-hidden="true"></i>Recycle Bin</a></li>
    @endcan
</ul>
