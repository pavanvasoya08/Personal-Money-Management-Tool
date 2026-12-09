{{-- Dialog (Bootstrap modal): focus moves into the dialog, Escape closes it, focus returns to the trigger. --}}
@props(['id', 'title', 'size' => null, 'centered' => true])
<div {{ $attributes->class('modal fade') }} id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true">
    <div @class(['modal-dialog', 'modal-dialog-centered' => $centered, 'modal-'.$size => $size])>
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="{{ $id }}-title">{{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">{{ $slot }}</div>
            @isset($footer)
                <div class="modal-footer">{{ $footer }}</div>
            @endisset
        </div>
    </div>
</div>
