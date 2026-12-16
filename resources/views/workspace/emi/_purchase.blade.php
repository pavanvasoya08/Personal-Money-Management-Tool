{{-- One purchase paid straight to the seller by the lender (D-07): category, amount, description. --}}
<div class="pmm-split-row pmm-purchase-row" data-repeater-row>
    <div>
        <label class="visually-hidden" for="purchases-{{ $i }}-category">Category</label>
        <select id="purchases-{{ $i }}-category" name="purchases[{{ $i }}][category_id]" @class(['form-select', 'is-invalid' => $errors->has('purchases.'.$i.'.category_id')])>
            <option value="">Category…</option>
            @foreach ($categories as $value => $label)
                <option value="{{ $value }}" @selected(($row['category_id'] ?? null) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <x-form.error :name="'purchases.'.$i.'.category_id'" />
    </div>
    <div class="pmm-split-amount">
        <label class="visually-hidden" for="purchases-{{ $i }}-amount">Amount</label>
        <div class="input-group"><span class="input-group-text">₹</span><input id="purchases-{{ $i }}-amount" name="purchases[{{ $i }}][amount]" value="{{ $row['amount'] ?? '' }}" inputmode="decimal" @class(['form-control', 'is-invalid' => $errors->has('purchases.'.$i.'.amount')]) placeholder="0.00" data-money data-purchase-amount></div>
        <x-form.error :name="'purchases.'.$i.'.amount'" />
    </div>
    <div>
        <label class="visually-hidden" for="purchases-{{ $i }}-description">What was bought</label>
        <input id="purchases-{{ $i }}-description" name="purchases[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" class="form-control" maxlength="255" placeholder="What was bought">
    </div>
    <button type="button" class="btn btn-plain btn-icon" data-repeater-remove title="Remove"><i class="icon-x" aria-hidden="true"></i><span class="visually-hidden">Remove</span></button>
</div>
