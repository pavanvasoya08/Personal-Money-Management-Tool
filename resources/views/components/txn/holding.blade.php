{{--
    Where a transaction's money came from or went: an account, a card, a debit card with its linked account, or
    "from → to" for a transfer. Relations must be eager loaded (TransactionsController::relations()); a record
    in the Recycle Bin is still named, marked as deleted.
--}}
@props(['transaction'])
@php
    $name = function ($model) {
        if ($model === null) {
            return '—';
        }
        $label = $model->name.($model instanceof \App\Models\Card && $model->card_last4 ? ' ••'.$model->card_last4 : '');

        return $model->trashed() ? $label.' (deleted)' : $label;
    };
    $t = $transaction;
@endphp
<span {{ $attributes }}>
    @if ($t->type->value === 'transfer')
        {{ $name($t->sourceAccount) }} <i class="icon-arrow-right" aria-hidden="true"></i><span class="visually-hidden">to</span> {{ $t->destinationAccount ? $name($t->destinationAccount) : $name($t->destinationCard) }}
    @elseif ($t->debit_card_id)
        {{ $name($t->debitCard) }} <span class="text-muted">· {{ $name($t->sourceAccount) }}</span>
    @elseif ($t->source_card_id)
        {{ $name($t->sourceCard) }}
    @elseif ($t->funding_emi_id)
        <span class="text-muted">Paid by the lender (EMI plan); no account balance changed</span>
    @elseif ($t->write_off_loan_id)
        <span class="text-muted">Write-off; no account balance changed</span>
    @else
        {{ $name($t->sourceAccount) }}
    @endif
</span>
