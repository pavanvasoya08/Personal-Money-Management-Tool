{{--
    System payment-method list (admin.payment_methods.manage). Shows only whether a method is in use — never
    counts, amounts or whose records use it. A method in use is deactivated, not deleted. Every change is audited.
--}}
<x-layouts.app title="Payment methods" workspace="admin">
    <x-page-header title="Payment methods" subtitle="The list users pick from when they record income or an expense. Deactivated methods stay on existing entries." />

    <x-section title="Add a payment method" class="mb-3">
        <form method="POST" action="{{ route('admin.payment-methods.store') }}" class="d-flex flex-wrap gap-2 align-items-start" novalidate>
            @csrf
            <div class="flex-grow-1" style="min-width: 220px">
                <label class="visually-hidden" for="new-method">Name</label>
                <input id="new-method" name="name" class="form-control @error('name', 'create') is-invalid @enderror" maxlength="60" placeholder="For example: Gift card" value="{{ old('name') }}" required>
                @error('name', 'create')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <x-button type="submit" icon="bi-plus-lg">Add</x-button>
        </form>
    </x-section>

    <x-table label="Payment methods" :empty="$methods->isEmpty()">
        <x-slot:head>
            <th scope="col">Name</th><th scope="col">Code</th><th scope="col">Order</th><th scope="col">Active</th><th scope="col">In use</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($methods as $method)
            @php $bag = 'method-'.$method->id; $form = 'pm-'.$method->id; @endphp
            <tr>
                <td data-label="Name">
                    <input form="{{ $form }}" name="name" class="form-control form-control-sm @error('name', $bag) is-invalid @enderror" maxlength="60" value="{{ $errors->getBag($bag)->any() ? old('name') : $method->name }}" aria-label="Name of {{ $method->name }}">
                    @error('name', $bag)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </td>
                <td data-label="Code"><span class="ref">{{ $method->code }}</span></td>
                <td data-label="Order" style="max-width: 110px"><input form="{{ $form }}" type="number" name="sort_order" min="0" max="9999" class="form-control form-control-sm" value="{{ $method->sort_order }}" aria-label="Order of {{ $method->name }}"></td>
                <td data-label="Active">
                    <input form="{{ $form }}" type="hidden" name="is_active" value="0">
                    <div class="form-check form-switch m-0"><input form="{{ $form }}" class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="active-{{ $method->id }}" @checked($method->is_active) aria-label="{{ $method->name }} active"></div>
                </td>
                <td data-label="In use">{{ isset($used[$method->id]) ? 'Yes' : 'No' }}</td>
                <td class="col-actions">
                    <div class="d-flex gap-1 justify-content-end">
                        <form method="POST" action="{{ route('admin.payment-methods.update', $method->id) }}" id="{{ $form }}">@csrf @method('PUT')<button type="submit" class="btn btn-default btn-sm"><i class="bi bi-check2" aria-hidden="true"></i><span>Save</span></button></form>
                        @unless (isset($used[$method->id]))
                            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#delete-{{ $method->id }}"><i class="bi bi-trash3" aria-hidden="true"></i><span class="visually-hidden">Delete {{ $method->name }}</span></button>
                            @push('modals')
                                <x-confirm-modal :id="'delete-'.$method->id" :title="'Delete '.$method->name.'?'" :action="route('admin.payment-methods.destroy', $method->id)" method="DELETE" tone="danger" confirm-label="Delete">No entry uses this method. It is removed from the list for everyone.</x-confirm-modal>
                            @endpush
                        @endunless
                    </div>
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState><x-state kind="empty" icon="bi-wallet2" title="No payment methods">Add the first one above.</x-state></x-slot:emptyState>
    </x-table>
</x-layouts.app>
