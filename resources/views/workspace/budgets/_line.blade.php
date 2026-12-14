{{-- One budget line: an expense category and its limit. $i is the row index, or __INDEX__ in the template. --}}
@php
    $categoryError = is_int($i) ? $errors->first('lines.'.$i.'.category_id') : null;
    $amountError = is_int($i) ? $errors->first('lines.'.$i.'.limit_amount') : null;
@endphp
<div class="pmm-split-row pmm-line-row" data-repeater-row>
    <div class="pmm-split-category">
        <label class="visually-hidden" for="line-{{ $i }}-category">Category</label>
        <select id="line-{{ $i }}-category" name="lines[{{ $i }}][category_id]" class="form-select @if ($categoryError) is-invalid @endif">
            <option value="">Category</option>
            @foreach ($categoryOptions as $option)
                <option value="{{ $option['value'] }}" @selected(($row['category_id'] ?? null) === $option['value'])>{{ $option['label'] }}</option>
            @endforeach
        </select>
    </div>
    <div class="pmm-split-amount">
        <label class="visually-hidden" for="line-{{ $i }}-limit">Limit</label>
        <div class="input-group">
            <span class="input-group-text" aria-hidden="true">₹</span>
            <input id="line-{{ $i }}-limit" name="lines[{{ $i }}][limit_amount]" type="text" inputmode="decimal" autocomplete="off" placeholder="Limit"
                class="form-control text-end @if ($amountError) is-invalid @endif" value="{{ $row['limit_amount'] ?? '' }}" data-currency data-line-limit>
        </div>
    </div>
    <button type="button" class="btn btn-plain btn-icon pmm-split-remove" data-repeater-remove title="Remove this category">
        <i class="icon-x" aria-hidden="true"></i><span class="visually-hidden">Remove this category</span>
    </button>
    @foreach (array_filter([$categoryError, $amountError]) as $message)
        <div class="invalid-feedback d-block pmm-split-error"><i class="icon-circle-alert me-1" aria-hidden="true"></i>{{ $message }}</div>
    @endforeach
</div>
