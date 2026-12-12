{{-- The Super Admin's per-Admin administrative grants (N-1). Reserved keys are shown locked; the server refuses them. --}}
<x-layouts.app :title="'Permissions — '.$admin->full_name" workspace="admin">
    <x-page-header :title="'Permissions — '.$admin->full_name"
        :breadcrumbs="[['label' => 'Admin accounts', 'href' => route('admin.admins.index')], ['label' => $admin->reference, 'href' => route('admin.admins.show', $admin->reference)], ['label' => 'Permissions']]"
        subtitle="Choose what this admin can do. Granted user-management permissions act on Regular Users only. Reserved permissions always stay with the Super Admin." />
    @include('admin._privacy')
    @error('permissions')<x-alert tone="danger">{{ $message }}</x-alert>@enderror
    <form method="POST" action="{{ route('admin.admins.permissions.update', $admin->reference) }}">
        @csrf @method('PUT')
        @foreach ($groups as $group => $permissions)
            @php $slug = \Illuminate\Support\Str::slug($group); $grantable = collect($permissions)->where('admin_grantable', 1)->isNotEmpty(); @endphp
            <x-section :title="$group" class="mb-3" body-class="p-0">
                @if ($grantable)
                    <x-slot:actions>
                        <button type="button" class="btn btn-default btn-sm" data-check-group="{{ $slug }}" data-checked="1">Select all</button>
                        <button type="button" class="btn btn-default btn-sm" data-check-group="{{ $slug }}" data-checked="0">Clear</button>
                    </x-slot:actions>
                @endif
                <div class="pmm-table-wrap">
                    <table class="pmm-table">
                        <caption class="visually-hidden">{{ $group }}</caption>
                        <thead><tr><th scope="col" class="col-check"><span class="visually-hidden">Granted</span></th><th scope="col">Permission</th><th scope="col">Key</th><th scope="col">Default for new admins</th></tr></thead>
                        <tbody>
                            @foreach ($permissions as $permission)
                                @php $id = 'perm-'.\Illuminate\Support\Str::slug($permission->key); @endphp
                                <tr @class(['is-disabled' => ! $permission->admin_grantable])>
                                    <td class="col-check">
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="{{ $id }}" name="permissions[]" value="{{ $permission->key }}" data-group="{{ $slug }}"
                                                @checked(in_array($permission->key, old('permissions', $granted), true)) @disabled(! $permission->admin_grantable)>
                                        </div>
                                    </td>
                                    <td><label for="{{ $id }}" class="fw-medium">{{ $permission->description }}</label>
                                        @unless ($permission->admin_grantable)<div class="fs-xs text-muted"><i class="bi bi-lock me-1" aria-hidden="true"></i>Reserved to the Super Admin</div>@endunless</td>
                                    <td><span class="mono fs-xs">{{ $permission->key }}</span></td>
                                    <td>{{ $permission->admin_default ? 'On' : 'Off' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-section>
        @endforeach
        <x-form.actions>
            <x-button :href="route('admin.admins.show', $admin->reference)" variant="default">Cancel</x-button>
            <x-button type="submit" icon="bi-check2">Save permissions</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
