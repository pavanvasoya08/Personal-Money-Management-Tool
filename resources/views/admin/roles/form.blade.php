{{--
    Create / edit a custom User role, or edit the Admin / User system role (Super Admin only). Personal
    workspace keys only; self-service modules are always on; view is added for any action; dependencies are
    added on save. The Super Admin role is shown read-only.
--}}
@php $canEdit = ! $locked && ($role ? \Illuminate\Support\Facades\Gate::allows('admin.roles.edit') : \Illuminate\Support\Facades\Gate::allows('admin.roles.create')); @endphp
<x-layouts.app :title="$role ? $role->displayName() : 'Create role'" workspace="admin">
    <x-page-header :title="$role ? $role->displayName() : 'Create role'" :breadcrumbs="[['label' => 'Roles and permissions', 'href' => route('admin.roles.index')], ['label' => $role?->displayName() ?? 'New']]"
        :subtitle="$locked
            ? ($role?->slug === 'super-admin' ? 'The Super Admin role always keeps every permission.' : 'System role: only the Super Admin can change it.')
            : ($role?->is_system
                ? 'System role: changes apply to every account that holds it, from their next page, and are audited.'
                : ($for === 'admin'
                    ? 'A role for Admins: tick what they can do in their own workspace. Changes apply at their next page and are audited.'
                    : 'Tick what members of this role can do in their own workspace. Changes apply at their next page and are audited.'))">
        @if ($role && ! $locked && ! $role->is_system)
            @can('admin.roles.delete')
                <x-slot:actions><x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-role">Delete role</x-button></x-slot:actions>
            @endcan
        @endif
    </x-page-header>
    @if ($errors->has('role'))<x-alert tone="danger">{{ $errors->first('role') }}</x-alert>@endif
    <form method="POST" action="{{ $role ? route('admin.roles.update', $role->slug) : route('admin.roles.store') }}" novalidate>
        @csrf
        @if ($role) @method('PUT') @endif
        <fieldset @disabled(! $canEdit)>
            <x-section class="mb-3" aria-label="Role details">
                <div class="row g-3">
                    @if ($role?->is_system)
                        <x-form.input name="name" label="Role name" :value="$role->name" readonly col="col-md-6" />
                    @else
                        <x-form.input name="name" label="Role name" :value="$role?->name" :required="true" col="col-md-6" />
                    @endif
                    <x-form.input name="description" label="Description" :value="$role?->description" col="col-md-6" />
                    @if (! $role && $canChooseFor)
                        {{-- Roles for Admins (17 Dec 2026): the Super Admin decides which Admins also manage their own finances. --}}
                        <div class="col-md-6">
                            <span class="form-label d-block">This role is for</span>
                            <nav class="pmm-segmented" aria-label="This role is for">
                                <a href="{{ route('admin.roles.create') }}" @class(['btn', 'active' => $for === 'regular']) @if ($for === 'regular') aria-current="page" @endif>Users</a>
                                <a href="{{ route('admin.roles.create', ['for' => 'admin']) }}" @class(['btn', 'active' => $for === 'admin']) @if ($for === 'admin') aria-current="page" @endif>Admins</a>
                            </nav>
                            <input type="hidden" name="for" value="{{ $for }}">
                        </div>
                    @elseif (! $role)
                        <input type="hidden" name="for" value="regular">
                    @endif
                </div>
            </x-section>
            @if ($for === 'admin')
                <x-alert tone="info">These are the own-workspace modules of the Admins who hold this role. Untick every module for Admins who only do administration work. In Administration every Admin can also view the Users list, User profiles and account status, the activity log and login history through this role; everything else in Administration is set per Admin under Admin accounts → Manage permissions.</x-alert>
            @endif
            <x-section title="Workspace permissions" body-class="p-0">
                @if ($canEdit)
                    <x-slot:actions>
                        <button type="button" class="btn btn-default btn-sm" data-check-group="role" data-checked="1">Select all</button>
                        <button type="button" class="btn btn-default btn-sm" data-check-group="role" data-checked="0">Clear all</button>
                    </x-slot:actions>
                @endif
                @php
                    $columns = ['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete', 'restore' => 'Restore', 'perm_delete' => 'Delete permanently', 'export' => 'Export'];
                    $chosen = old('permissions', $selected);
                @endphp
                <div class="pmm-table-wrap pmm-perm-wrap">
                    <table class="pmm-table pmm-perm-table">
                        <caption class="visually-hidden">Workspace permissions by module</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="pmm-perm-module">Module</th>
                                <th scope="col" class="pmm-perm-cell">All</th>
                                @foreach ($columns as $action => $label)
                                    <th scope="col" class="pmm-perm-cell">
                                        @if ($canEdit)
                                            <button type="button" class="pmm-perm-colbtn" data-perm-col="{{ $action }}" title="Tick or clear {{ strtolower($label) }} for every module">{{ $label }}</button>
                                        @else
                                            {{ $label }}
                                        @endif
                                    </th>
                                @endforeach
                                <th scope="col" class="pmm-perm-cell pmm-perm-other">Other</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($catalogue as $module => $keys)
                                @php
                                    $byAction = collect($keys)->keyBy('action');
                                    $others = collect($keys)->reject(fn ($p) => array_key_exists($p['action'], $columns));
                                    $moduleLabel = \Illuminate\Support\Str::headline($module);
                                @endphp
                                <tr data-perm-row>
                                    <th scope="row" class="pmm-perm-module">{{ $moduleLabel }}</th>
                                    <td class="pmm-perm-cell">
                                        <input class="form-check-input pmm-perm-all" type="checkbox" data-perm-all aria-label="All {{ $moduleLabel }} permissions">
                                    </td>
                                    @foreach ($columns as $action => $label)
                                        <td class="pmm-perm-cell">
                                            @if ($permission = $byAction->get($action))
                                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission['key'] }}" data-group="role" data-perm-action="{{ $action }}"
                                                    id="p-{{ \Illuminate\Support\Str::slug($permission['key']) }}" aria-label="{{ $label }} {{ $moduleLabel }}" title="{{ $permission['description'] }}" @checked(in_array($permission['key'], $chosen, true))>
                                            @else
                                                <span class="pmm-perm-na" aria-label="Not available">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="pmm-perm-cell pmm-perm-other">
                                        @forelse ($others as $permission)
                                            <label class="pmm-perm-chip" title="{{ $permission['description'] }}">
                                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission['key'] }}" data-group="role" data-perm-action="{{ $permission['action'] }}" @checked(in_array($permission['key'], $chosen, true))>
                                                {{ \Illuminate\Support\Str::headline($permission['action']) }}
                                            </label>
                                        @empty
                                            <span class="pmm-perm-na" aria-label="Not available">—</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pmm-perm-legend">
                    <span><i class="icon-info" aria-hidden="true"></i> Any action also gives View of that module. Some modules need others (for example Budgets needs Categories); these are added when you save.</span>
                    <span><span class="pmm-perm-na">—</span> not available for that module</span>
                </div>
            </x-section>
        </fieldset>
        @if ($canEdit)
            <x-form.actions class="mt-3">
                <x-button :href="route('admin.roles.index')" variant="default">Cancel</x-button>
                <x-button type="submit" icon="icon-check">{{ $role ? 'Save role' : 'Create role' }}</x-button>
            </x-form.actions>
        @endif
    </form>
    @if ($role && ! $locked && ! $role->is_system)
        <x-slot:drawers>
            <x-confirm-modal id="delete-role" :title="'Delete '.$role->name.'?'" :action="route('admin.roles.destroy', $role->slug)" method="DELETE" tone="danger" confirm-label="Delete role">A role can be deleted only when no account holds it.</x-confirm-modal>
        </x-slot:drawers>
    @endif
</x-layouts.app>
