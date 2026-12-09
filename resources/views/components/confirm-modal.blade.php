{{--
    Confirmation dialog that submits a CSRF-protected form.
      - tone="danger" for a delete (moves to the Recycle Bin, 60 days);
      - :phrase="'DELETE'" for a permanent delete or Empty Recycle Bin: the confirm button stays disabled
        until the phrase is typed exactly.
    The server re-checks permission and ownership whatever the dialog shows.
--}}
@props([
    'id',
    'title',
    'action',
    'method' => 'POST',
    'confirmLabel' => 'Confirm',
    'tone' => 'primary',
    'icon' => null,
    'phrase' => null,
    'note' => null,
])
@php
    $icon ??= $tone === 'danger' ? 'bi-trash3' : ($tone === 'warning' ? 'bi-exclamation-triangle' : 'bi-question-circle');
    $iconTone = ['danger' => 'expense', 'warning' => 'warning'][$tone] ?? 'primary';
@endphp
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-desc" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ $action }}">
            @csrf
            @if (strtoupper($method) !== 'POST') @method($method) @endif
            <div class="modal-body p-4">
                <div class="pmm-risk-icon tone-{{ $iconTone }}"><i class="bi {{ $icon }}" aria-hidden="true"></i></div>
                <h2 class="modal-title mb-1" id="{{ $id }}-title">{{ $title }}</h2>
                <p class="text-muted mb-3" id="{{ $id }}-desc">{{ $slot }}</p>
                @if ($note)
                    <x-alert :tone="$tone === 'danger' ? 'danger' : 'warning'">{{ $note }}</x-alert>
                @endif
                @if ($phrase)
                    <label class="form-label" for="{{ $id }}-phrase">Type <span class="mono fw-semibold">{{ $phrase }}</span> to confirm</label>
                    <input id="{{ $id }}-phrase" name="confirmation" class="form-control" autocomplete="off" data-confirm-phrase="{{ $phrase }}">
                @endif
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <button type="button" class="btn btn-default" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-{{ $tone === 'danger' ? 'danger' : 'primary' }}" data-confirm-submit @if ($phrase) data-requires-phrase disabled @endif>{{ $confirmLabel }}</button>
                </div>
            </div>
        </form>
    </div>
</div>
