{{-- Restore / delete permanently for one record in a Recycle Bin view. $restore and $force are route URLs. --}}
<div class="d-flex gap-1 justify-content-end">
    @can($module.'.restore')
        <form method="POST" action="{{ $restore }}">@csrf<button type="submit" class="btn btn-default btn-sm"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>Restore</span></button></form>
    @endcan
    @can($module.'.perm_delete')
        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#purge-{{ $key }}"><i class="bi bi-x-octagon" aria-hidden="true"></i><span>Delete permanently</span></button>
        @push('modals')
            <x-confirm-modal id="purge-{{ $key }}" :title="'Delete '.$name.' permanently?'" :action="$force" method="DELETE" tone="danger" :phrase="'DELETE'" confirm-label="Delete permanently">This cannot be undone. Its history keeps only the reference, the event and the time.</x-confirm-modal>
        @endpush
    @endcan
</div>
