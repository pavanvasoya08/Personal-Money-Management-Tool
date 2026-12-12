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
                : 'Tick what members of this role can do in their own workspace. Changes apply at their next page and are audited.')">
        @if ($role && ! $locked && ! $role->is_system)
            @can('admin.roles.delete')
                <x-slot:actions><x-button variant="outline-danger" icon="bi-trash3" data-bs-toggle="modal" data-bs-target="#delete-role">Delete role</x-button></x-slot:actions>
            @endcan
        @endif
    </x-page-header>
    @if ($errors->has('role'))<x-alert tone="danger">{{ $errors->first('role') }}</x-alert>@endif
    <form method="POST" action="{{ $role ? route('admin.roles.update', $role->slug) : route('admin.roles.store') }}" novalidate>
        @csrf
        @if ($role) @method('PUT') @endif
        <fieldset @disabled(! $canEdit)>
            <x-section title="Role details" class="mb-3">
                <div class="row g-3">
                    @if ($role?->is_system)
                        <x-form.input name="name" label="Name" :value="$role->name" readonly col="col-md-6" help="System role names cannot change." />
                    @else
                        <x-form.input name="name" label="Name" :value="$role?->name" :required="true" col="col-md-6" />
                    @endif
                    <x-form.input name="description" label="Description" :value="$role?->description" col="col-md-6" />
                </div>
            </x-section>
            @if ($role?->slug === 'admin')
                <x-alert tone="info">These are the Admins' own-workspace modules. What an Admin can do in Administration is set per Admin under Admin accounts → Manage permissions.</x-alert>
            @endif
            <x-section title="Workspace permissions" subtitle="Profile, security, sessions, login history, My activity, notifications, preferences and Help are always included." body-class="p-0">
                @if ($canEdit)
                    <x-slot:actions>
                        <button type="button" class="btn btn-default btn-sm" data-check-group="role" data-checked="1">Select all</button>
                        <button type="button" class="btn btn-default btn-sm" data-check-group="role" data-checked="0">Clear all</button>
                    </x-slot:actions>
                @endif
                <div class="pmm-table-wrap pmm-matrix-wrap">
                    <table class="pmm-table pmm-matrix compact">
                        <caption class="visually-hidden">Permission matrix</caption>
                        <thead><tr><th scope="col">Module</th><th scope="col">Permissions</th></tr></thead>
                        <tbody>
                            @foreach ($catalogue as $module => $keys)
                                <tr>
                                    <th scope="row" class="fw-medium">{{ \Illuminate\Support\Str::headline($module) }}</th>
                                    <td>
                                        <div class="d-flex flex-wrap gap-3">
                                            @foreach ($keys as $permission)
                                                <div class="form-check m-0">
                                                    <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission['key'] }}" id="p-{{ \Illuminate\Support\Str::slug($permission['key']) }}" data-group="role" @checked(in_array($permission['key'], old('permissions', $selected), true))>
                                                    <label class="form-check-label fs-sm" for="p-{{ \Illuminate\Support\Str::slug($permission['key']) }}" title="{{ $permission['description'] }}">{{ \Illuminate\Support\Str::headline($permission['action']) }}</label>
                                                </div>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-section>
        </fieldset>
        @if ($canEdit)
            <x-form.actions class="mt-3">
                <x-button :href="route('admin.roles.index')" variant="default">Cancel</x-button>
                <x-button type="submit" icon="bi-check2">{{ $role ? 'Save role' : 'Create role' }}</x-button>
            </x-form.actions>
        @endif
    </form>
    @if ($role && ! $locked && ! $role->is_system)
        <x-slot:drawers>
            <x-confirm-modal id="delete-role" :title="'Delete '.$role->name.'?'" :action="route('admin.roles.destroy', $role->slug)" method="DELETE" tone="danger" confirm-label="Delete role">A role can be deleted only when no account holds it.</x-confirm-modal>
        </x-slot:drawers>
    @endif
</x-layouts.app>
