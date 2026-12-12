{{-- Roles for Regular Users (I-1). System roles are read-only; custom roles switch personal modules off. --}}
<x-layouts.app title="Roles and permissions" workspace="admin">
    <x-page-header title="Roles and permissions" subtitle="Roles decide which modules a Regular User can use in their own workspace. They never give access to anyone else's data.">
        @can('admin.roles.create')
            <x-slot:actions><x-button :href="route('admin.roles.create')" icon="bi-plus-lg">Create role</x-button></x-slot:actions>
        @endcan
    </x-page-header>
    <div class="row g-3">
        @foreach ($roles as $role)
            <div class="col-sm-6 col-xl-3">
                <x-section class="h-100">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="fw-semibold">{{ $role->name }}</div>
                        @if ($role->is_system)<x-badge icon="bi-lock">System</x-badge>@else<x-badge tone="primary">Custom</x-badge>@endif
                    </div>
                    <p class="fs-sm text-muted mt-2 mb-3">{{ $role->description ?: ($role->user_type->value === 'regular' ? 'Regular User role' : $role->user_type->label().' role') }}</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fs-sm"><i class="bi bi-people me-1" aria-hidden="true"></i>{{ $role->users_count }} {{ \Illuminate\Support\Str::plural('account', $role->users_count) }}</span>
                        @if ($role->user_type->value === 'regular')
                            <a class="btn btn-plain btn-sm" href="{{ route('admin.roles.edit', $role->slug) }}">{{ $role->is_system ? 'View permissions' : 'Edit permissions' }}</a>
                        @endif
                    </div>
                </x-section>
            </div>
        @endforeach
    </div>
</x-layouts.app>
