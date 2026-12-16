{{-- SIM-001: the Reports pages as one place, with a tab strip of the pages this user may open. --}}
@php $hubPages = \App\View\Navigation::hub(auth()->user(), 'Reports'); @endphp
@if (count($hubPages) > 1)
    <nav class="pmm-hub-tabs mb-3" aria-label="Reports">
        <ul class="nav nav-pills flex-nowrap overflow-auto">
            @foreach ($hubPages as [$label, $route, $active])
                <li class="nav-item"><a @class(['nav-link text-nowrap', 'active' => $active]) href="{{ route($route) }}" @if ($active) aria-current="page" @endif>{{ $label }}</a></li>
            @endforeach
        </ul>
    </nav>
@endif
