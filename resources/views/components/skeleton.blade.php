{{-- Loading placeholder rows (aria-busy). --}}
@props(['rows' => 5, 'label' => 'Loading'])
<div {{ $attributes->class('p-3') }} aria-busy="true" aria-label="{{ $label }}">
    @for ($i = 0; $i < $rows; $i++)
        <div class="d-flex gap-3 align-items-center py-2">
            <span class="pmm-skeleton" style="width:36px;height:36px;border-radius:50%"></span>
            <div class="flex-grow-1">
                <span class="pmm-skeleton mb-2" style="width:{{ 40 + ($i * 7) % 30 }}%"></span>
                <span class="pmm-skeleton" style="width:{{ 20 + ($i * 11) % 25 }}%"></span>
            </div>
            <span class="pmm-skeleton" style="width:80px"></span>
        </div>
    @endfor
</div>
