{{--
    Workspace switcher for Super Admin and Admin accounts (U-8, N-2): plain links between the administration
    area and the user's own private workspace. It grants nothing; every page checks access on the server.
--}}
@props(['current' => 'personal', 'personal', 'admin'])
<div class="pmm-workspace-switch">
    <div class="dropdown">
        <button id="pmm-ws" class="btn btn-default w-100 justify-content-between" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Switch workspace">
            <span class="pmm-ws-text text-truncate">{{ $current === 'admin' ? 'Administration' : 'My finances' }}</span>
            <i class="icon-chevrons-up-down" aria-hidden="true"></i>
            <span class="visually-hidden">, switch workspace</span>
        </button>
        <ul class="dropdown-menu w-100">
            <li><h6 class="dropdown-header">Switch workspace</h6></li>
            <li><a class="dropdown-item {{ $current === 'admin' ? 'active' : '' }}" href="{{ $admin }}" @if ($current === 'admin') aria-current="true" @endif>Administration</a></li>
            <li><a class="dropdown-item {{ $current !== 'admin' ? 'active' : '' }}" href="{{ $personal }}" @if ($current !== 'admin') aria-current="true" @endif>My finances</a></li>
        </ul>
    </div>
</div>
