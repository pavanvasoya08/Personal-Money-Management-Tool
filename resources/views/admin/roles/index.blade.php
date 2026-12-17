{{--
    Roles (I-1), as a table on the design canvas: role, who it is for, accounts, workspace permissions and actions.
    The Super Admin can change the Admin and User system roles and the roles for Admins; custom User roles
    switch personal modules off.
--}}
<x-layouts.app title="Roles and permissions" workspace="admin">
    <x-page-header title="Roles and permissions">
        @can('admin.roles.create')
            <x-slot:actions>
                @if (auth()->user()->isSuperAdmin())<x-button :href="route('admin.roles.create', ['for' => 'admin'])" variant="default" icon="icon-plus">Role for Admins</x-button>@endif
                <x-button :href="route('admin.roles.create')" icon="icon-plus">{{ auth()->user()->isSuperAdmin() ? 'Role for Users' : 'Create role' }}</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>

    <x-table label="Roles">
        <x-slot:head>
            <th scope="col">Role</th>
            <th scope="col">For</th>
            <th scope="col" class="text-end">Accounts</th>
            <th scope="col" class="text-end">Workspace permissions</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($roles as $role)
            @php
                $for = $role->user_type->value;
                $canChange = isset($editable[$role->slug]) && auth()->user()->can('admin.roles.edit');
                $canDelete = ! $role->is_system && $role->users_count === 0 && auth()->user()->can('admin.roles.delete') && ($for !== 'admin' || auth()->user()->isSuperAdmin());
                $n = (int) ($counts[$role->id] ?? 0);
            @endphp
            <tr>
                <td data-label="Role">
                    <a class="pmm-cell-title" href="{{ route('admin.roles.edit', $role->slug) }}">{{ $role->displayName() }}</a>
                    <div class="pmm-cell-sub">{{ $role->is_system ? 'Built in' : ($role->description ?: 'Custom role') }}</div>
                </td>
                <td data-label="For">
                    @if ($for === 'super_admin')<x-badge>Super Admin</x-badge>@elseif ($for === 'admin')<x-badge tone="info">Admins</x-badge>@else<x-badge tone="primary">Users</x-badge>@endif
                </td>
                <td data-label="Accounts" class="text-end">{{ $role->users_count }}</td>
                <td data-label="Workspace permissions" class="text-end">{{ $for === 'super_admin' || $n >= $total ? 'All' : ($n === 0 ? 'None' : $n) }}</td>
                <td class="col-actions">
                    <x-dropdown-actions :label="'Actions for '.$role->displayName()">
                        <x-dropdown-item :href="route('admin.roles.edit', $role->slug)" :icon="$canChange ? 'icon-pencil' : 'icon-eye'">{{ $canChange ? 'Edit permissions' : 'View permissions' }}</x-dropdown-item>
                        @if ($canDelete)
                            <x-dropdown-item divider />
                            <x-dropdown-item :modal="'delete-role-'.$role->slug" icon="icon-trash-2" danger>Delete role</x-dropdown-item>
                        @endif
                    </x-dropdown-actions>
                    @if ($canDelete)
                        @push('modals')
                            <x-confirm-modal :id="'delete-role-'.$role->slug" :title="'Delete '.$role->displayName().'?'" :action="route('admin.roles.destroy', $role->slug)" method="DELETE" tone="danger" confirm-label="Delete role">No account holds this role. This cannot be undone.</x-confirm-modal>
                        @endpush
                    @endif
                </td>
            </tr>
        @endforeach
    </x-table>
</x-layouts.app>
