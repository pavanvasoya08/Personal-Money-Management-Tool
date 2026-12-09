{{--
    One dropdown entry: a link (href), a form submission (action + method, CSRF protected), a dialog
    trigger (modal = target id), or a divider (divider).
--}}
@props(['href' => null, 'action' => null, 'method' => 'POST', 'modal' => null, 'icon' => null, 'danger' => false, 'divider' => false])
@if ($divider)
    <li><hr class="dropdown-divider"></li>
@else
    <li>
        @if ($href)
            <a href="{{ $href }}" {{ $attributes->class(['dropdown-item', 'text-danger' => $danger]) }}>@if ($icon)<i class="bi {{ $icon }}" aria-hidden="true"></i>@endif{{ $slot }}</a>
        @elseif ($action)
            <form method="POST" action="{{ $action }}">
                @csrf
                @if (strtoupper($method) !== 'POST') @method($method) @endif
                <button type="submit" {{ $attributes->class(['dropdown-item', 'text-danger' => $danger]) }}>@if ($icon)<i class="bi {{ $icon }}" aria-hidden="true"></i>@endif{{ $slot }}</button>
            </form>
        @else
            <button type="button" {{ $attributes->class(['dropdown-item', 'text-danger' => $danger]) }} @if ($modal) data-bs-toggle="modal" data-bs-target="#{{ $modal }}" @endif>@if ($icon)<i class="bi {{ $icon }}" aria-hidden="true"></i>@endif{{ $slot }}</button>
        @endif
    </li>
@endif
