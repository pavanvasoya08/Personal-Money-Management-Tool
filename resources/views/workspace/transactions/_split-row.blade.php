{{-- One part of a split (category, amount, optional note). $i is the row index, or __INDEX__ in the template. --}}
@php
    $base = 'splits['.$i.']';
    $key = 'splits.'.$i;
    $categoryError = is_int($i) ? $errors->first($key.'.category_id') : null;
    $amountError = is_int($i) ? $errors->first($key.'.amount') : null;
    $noteError = is_int($i) ? $errors->first($key.'.note') : null;
@endphp
<div class="pmm-split-row" data-split-row>
    <div class="pmm-split-category">
        <label class="visually-hidden" for="split-{{ $i }}-category">Part {{ is_int($i) ? $i + 1 : '' }} category</label>
        <select id="split-{{ $i }}-category" name="{{ $base }}[category_id]" class="form-select @if ($categoryError) is-invalid @endif" data-category-select>
            <option value="">Category</option>
            @foreach ($categoryOptions as $option)
                <option value="{{ $option['value'] }}" data-kind="{{ $option['kind'] }}" @selected(($row['category_id'] ?? null) === $option['value'])>{{ $option['label'] }}</option>
            @endforeach
        </select>
    </div>
    <div class="pmm-split-amount">
        <label class="visually-hidden" for="split-{{ $i }}-amount">Part {{ is_int($i) ? $i + 1 : '' }} amount</label>
        <div class="input-group">
            <span class="input-group-text" aria-hidden="true">₹</span>
            <input id="split-{{ $i }}-amount" name="{{ $base }}[amount]" type="text" inputmode="decimal" autocomplete="off" placeholder="0.00"
                class="form-control text-end @if ($amountError) is-invalid @endif" value="{{ $row['amount'] ?? '' }}" data-currency data-split-amount>
        </div>
    </div>
    <div class="pmm-split-note">
        <label class="visually-hidden" for="split-{{ $i }}-note">Part {{ is_int($i) ? $i + 1 : '' }} note</label>
        <input id="split-{{ $i }}-note" name="{{ $base }}[note]" type="text" maxlength="255" placeholder="Note (optional)"
            class="form-control @if ($noteError) is-invalid @endif" value="{{ $row['note'] ?? '' }}">
    </div>
    <button type="button" class="btn btn-plain btn-icon pmm-split-remove" data-split-remove title="Remove this part" hidden>
        <i class="icon-x" aria-hidden="true"></i><span class="visually-hidden">Remove this part</span>
    </button>
    @foreach (array_filter([$categoryError, $amountError, $noteError]) as $message)
        <div class="invalid-feedback d-block pmm-split-error"><i class="icon-circle-alert me-1" aria-hidden="true"></i>{{ $message }}</div>
    @endforeach
</div>
