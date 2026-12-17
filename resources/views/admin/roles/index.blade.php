{{-- Roles (I-1). The Super Admin can change the Admin and User system roles; custom roles switch personal modules off. --}}
<x-layouts.app title="Roles and permissions" workspace="admin">
    <x-page-header title="Roles and permissions">
        @can('admin.roles.create')
            <x-slot:actions>
                @if (auth()->user()->isSuperAdmin())<x-button :href="route('admin.roles.create', ['for' => 'admin'])" variant="default" icon="icon-plus">Role for Admins</x-button>@endif
                <x-button :href="route('admin.roles.create')" icon="icon-plus">{{ auth()->user()->isSuperAdmin() ? 'Role for Users' : 'Create role' }}</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>
    <div class="row g-3">
        @foreach ($roles as $role)
            <div class="col-sm-6 col-xl-3">
                <x-section class="h-100">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="fw-semibold">{{ $role->displayName() }}</div>
                        @if ($role->is_system)<x-badge icon="icon-lock">System</x-badge>@elseif ($role->user_type->value === 'admin')<x-badge tone="info">For Admins</x-badge>@else<x-badge tone="primary">For Users</x-badge>@endif
                    </div>
                    <p class="fs-sm text-muted mt-2 mb-3">{{ $role->description ?: ($role->user_type->value === 'regular' ? 'A role for Users' : 'A role for Admins') }}</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fs-sm"><i class="icon-users me-1" aria-hidden="true"></i>{{ $role->users_count }} {{ \Illuminate\Support\Str::plural('account', $role->users_count) }}</span>
                        <a class="btn btn-plain btn-sm" href="{{ route('admin.roles.edit', $role->slug) }}">{{ isset($editable[$role->slug]) && auth()->user()->can('admin.roles.edit') ? 'Edit permissions' : 'View permissions' }}</a>
                    </div>
                </x-section>
            </div>
        @endforeach
    </div>
</x-layouts.app>
