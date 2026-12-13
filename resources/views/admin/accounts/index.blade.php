{{--
    Users (type regular) or Admin accounts (type admin). Account details only: reference, name, role,
    created date; email with profile permission; status and last sign-in with status permission. Never any
    financial value, count or total.
--}}
@php
    $regular = $type === 'regular';
    $routes = $regular ? 'admin.users' : 'admin.admins';
@endphp
<x-layouts.app :title="$regular ? 'Users' : 'Admin accounts'" workspace="admin">
    <x-table :label="$regular ? 'Users' : 'Admin accounts'" :empty="$accounts->isEmpty()" :page="true" :title="$regular ? 'Users' : 'Admin accounts'"
        :subtitle="$regular ? 'Accounts are created by administrators. There is no public sign-up.' : 'Admins manage accounts within the permissions you grant. Every grant change is audited.'">
        @if ($canCreate)
            <x-slot:actions><x-button :href="route($routes.'.create')" icon="icon-user-plus">{{ $regular ? 'Add new' : 'Add admin' }}</x-button></x-slot:actions>
        @endif
        <x-slot:toolbar>
            <x-table.toolbar :placeholder="$canProfile ? 'Search by name, email or reference…' : 'Search by name or reference…'" :keep="['sort', 'dir', 'per_page']">
                @if ($canStatus)
                    <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                        <option value="">Status: All</option>
                        @foreach (['active' => 'Active', 'inactive' => 'Inactive', 'locked' => 'Locked', 'pending' => 'Password not set'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
                @if ($regular && $roles->count() > 1)
                    <select name="role" class="form-select w-auto" aria-label="Role" data-auto-submit>
                        <option value="">Role: All</option>
                        @foreach ($roles as $id => $name)<option value="{{ $id }}" @selected(request('role') === $id)>{{ $name }}</option>@endforeach
                    </select>
                @endif
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <x-table.sort column="name">Account</x-table.sort>
            <th scope="col">Reference</th>
            @if ($regular)<th scope="col">Role</th>@else<th scope="col">Permissions</th>@endif
            @if ($canStatus)<th scope="col">Status</th><x-table.sort column="last_sign_in">Last sign-in</x-table.sort>@endif
            <x-table.sort column="created">Created</x-table.sort>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($accounts as $account)
            <tr>
                <td data-label="Account">
                    <div class="d-flex align-items-center gap-2">
                        <x-avatar :name="$account->full_name" :photo="$account->profile_photo_path && auth()->user()->can('view', $account) ? \App\View\AccountSummary::photoUrl($account) : null" />
                        <div>
                            @can('view', $account)
                                <a class="pmm-cell-title" href="{{ route($routes.'.show', $account->reference) }}">{{ $account->full_name }}</a>
                            @else
                                <span class="pmm-cell-title">{{ $account->full_name }}</span>
                            @endcan
                            @if ($canProfile)<div class="pmm-cell-sub">{{ $account->email }}</div>@endif
                        </div>
                    </div>
                </td>
                <td data-label="Reference"><span class="ref">{{ $account->reference }}</span></td>
                @if ($regular)
                    <td data-label="Role">{{ $account->role?->displayName() }}</td>
                @else
                    <td data-label="Permissions"><a href="{{ route('admin.admins.permissions', $account->reference) }}">{{ $grantCounts[$account->getKey()] ?? 0 }} granted</a></td>
                @endif
                @if ($canStatus)
                    <td data-label="Status"><x-account.status :user="$account" /></td>
                    <td data-label="Last sign-in">{{ \App\View\Display::dateTime($account->last_login_at) }}</td>
                @endif
                <td data-label="Created">{{ \App\View\Display::date($account->created_at) }}</td>
                <td class="col-actions">@include('admin.accounts._actions', ['account' => $account, 'compact' => true])</td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'status', 'role']))
                <x-state kind="no-results">No accounts match your search or filters.</x-state>
            @else
                <x-state kind="empty" icon="icon-users" :title="$regular ? 'No Users yet' : 'No Admin accounts yet'">{{ $canCreate ? 'Create the first account; they will receive a welcome email to set their password.' : 'Accounts created by the Super Admin appear here.' }}</x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$accounts" /></x-slot:footer>
    </x-table>
</x-layouts.app>
