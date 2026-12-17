{{--
    A card's main figure: credit → outstanding and available credit (limit − outstanding); prepaid → available
    balance (stored as negative outstanding); debit → it spends from its linked account.
--}}
@php $outstanding = (string) $card->current_outstanding; @endphp
@if ($card->card_type === 'credit')
    <div>
        <div class="pmm-kpi-label">Outstanding<x-term name="outstanding" /></div>
        <div class="pmm-holding-figure"><x-money :amount="$outstanding" /></div>
    </div>
    @if ($card->credit_limit !== null)
        @php $limit = (string) $card->credit_limit; $used = \App\Support\Money::percentOf($outstanding, $limit); @endphp
        <x-progress :value="$used" :label="'Credit used: '.$used.'%'" kind="budget" :threshold="80" />
        <div class="fs-sm text-muted">Limit <x-money :amount="$limit" /> · Available<x-term name="available_credit" />
            <x-money :amount="\App\Support\Money::subtract($limit, $outstanding)" /></div>
    @endif
@elseif ($card->card_type === 'prepaid')
    <div>
        <div class="pmm-kpi-label">Available balance</div>
        <div class="pmm-holding-figure"><x-money :amount="\App\Support\Money::negate($outstanding)" /></div>
    </div>
@else
    <div>
        <div class="pmm-kpi-label">Spends from</div>
        <div class="fw-medium">{{ $card->linkedAccount?->name ?? 'Account in Recycle Bin' }}</div>
    </div>
@endif
