{{-- Drawer (Bootstrap offcanvas) — for example the filter panel. Open with data-bs-toggle="offcanvas" data-bs-target="#id". --}}
@props(['id', 'title', 'placement' => 'end'])
<div {{ $attributes->class('offcanvas offcanvas-'.$placement) }} tabindex="-1" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <div class="offcanvas-header border-bottom">
        <h2 class="offcanvas-title" id="{{ $id }}-title">{{ $title }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body">{{ $slot }}</div>
    @isset($footer)
        <div class="p-3 border-top d-flex gap-2 justify-content-end">{{ $footer }}</div>
    @endisset
</div>
