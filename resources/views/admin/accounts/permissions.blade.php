{{--
    The Super Admin's per-Admin administrative grants (N-1). The five view keys that come with the Admin role are
    shown on and locked (owner decision, 17 Dec 2026); Reserved keys are shown locked. The server refuses both.
--}}
<x-layouts.app :title="'Permissions — '.$admin->full_name" workspace="admin">
    <x-page-header :title="'Permissions — '.$admin->full_name"
        :breadcrumbs="[['label' => 'Admin accounts', 'href' => route('admin.admins.index')], ['label' => $admin->reference, 'href' => route('admin.admins.show', $admin->reference)], ['label' => 'Permissions']]" />
    @include('admin._privacy')
    @error('permissions')<x-alert tone="danger">{{ $message }}</x-alert>@enderror
    <form method="POST" action="{{ route('admin.admins.permissions.update', $admin->reference) }}">
        @csrf @method('PUT')
        @foreach ($groups as $group => $permissions)
            @php $slug = \Illuminate\Support\Str::slug($group); $grantable = collect($permissions)->contains(fn ($p) => $p->admin_grantable && ! in_array($p->key, $fromRole, true)); @endphp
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
                        <thead><tr><th scope="col" class="col-check"><span class="visually-hidden">Granted</span></th><th scope="col">Permission</th><th scope="col">Key</th><th scope="col">Comes from</th></tr></thead>
                        <tbody>
                            @foreach ($permissions as $permission)
                                @php
                                    $id = 'perm-'.\Illuminate\Support\Str::slug($permission->key);
                                    $role = in_array($permission->key, $fromRole, true);
                                    $locked = $role || ! $permission->admin_grantable;
                                @endphp
                                <tr @class(['is-disabled' => $locked])>
                                    <td class="col-check">
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="{{ $id }}" @unless ($locked) name="permissions[]" data-group="{{ $slug }}" @endunless value="{{ $permission->key }}"
                                                @checked($role || in_array($permission->key, old('permissions', $granted), true)) @disabled($locked)>
                                        </div>
                                    </td>
                                    <td><label for="{{ $id }}" class="fw-medium">{{ $permission->description }}</label>
                                        @if ($role)<div class="fs-xs text-muted"><i class="icon-lock me-1" aria-hidden="true"></i>Every Admin has this through the Admin role</div>
                                        @elseif (! $permission->admin_grantable)<div class="fs-xs text-muted"><i class="icon-lock me-1" aria-hidden="true"></i>Reserved to the Super Admin</div>@endif</td>
                                    <td><span class="mono fs-xs">{{ $permission->key }}</span></td>
                                    <td>{{ $role ? 'Admin role' : ($permission->admin_grantable ? 'This Admin' : 'Super Admin only') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-section>
        @endforeach
        <x-form.actions>
            <x-button :href="route('admin.admins.show', $admin->reference)" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">Save permissions</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
