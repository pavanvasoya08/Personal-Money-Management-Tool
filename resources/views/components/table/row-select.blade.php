{{-- Row selection checkbox; the value is the record's display reference (never an internal ID in the UI). --}}
@props(['value', 'label' => null, 'name' => 'selected[]'])
<td class="col-check"><input class="form-check-input" type="checkbox" name="{{ $name }}" value="{{ $value }}" data-row-select aria-label="Select {{ $label ?? $value }}"></td>
