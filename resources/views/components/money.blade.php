{{--
    INR amount (₹1,12,500.00, Indian grouping). With :type (a TransactionType or its value) it shows the
    direction as a sign plus screen-reader text and a semantic colour — never colour alone. Presentation only:
    pass the stored decimal string; nothing is calculated or rounded here.
--}}
@props(['amount', 'type' => null, 'size' => null, 'signed' => false])
@php
    $type = $type instanceof \App\Enums\TransactionType ? $type : (is_string($type) ? \App\Enums\TransactionType::tryFrom($type) : null);
    $sign = match ($type) {
        \App\Enums\TransactionType::Income, \App\Enums\TransactionType::Refund, \App\Enums\TransactionType::ObligationIn => '+',
        \App\Enums\TransactionType::Expense, \App\Enums\TransactionType::ObligationOut => "\u{2212}",
        default => null,
    };
    $tone = $type?->tone() ?? (\App\Support\Money::isNegative($amount) ? 'expense' : 'neutral');
@endphp
<span {{ $attributes->class(['pmm-amount', 'is-'.$tone, 'pmm-amount-lg' => $size === 'lg']) }}>@if ($sign)<span aria-hidden="true">{{ $sign }}</span><span class="visually-hidden">{{ $type->label() }} </span>@endif{{ \App\Support\Money::format($amount, $signed && ! $sign) }}</span>
