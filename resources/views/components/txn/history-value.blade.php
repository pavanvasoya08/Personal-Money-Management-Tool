{{--
    One value in the correction history, as it was saved: dates are stored in UTC and shown in the user's
    timezone, amounts in rupees, split parts as a list. An empty value shows as "—".
--}}
@props(['field', 'value'])
@php
    $labels = ['type' => \App\Enums\TransactionType::tryFrom((string) $value)?->label(), 'status' => \App\Enums\TransactionStatus::tryFrom((string) $value)?->label()];
@endphp
<span {{ $attributes->class('pmm-history-value') }}>
    @if ($value === null || $value === '' || $value === [])
        <span class="text-muted">—</span>
    @elseif ($field === 'occurred_at')
        {{ \App\View\Display::dateTime((string) $value) }}
    @elseif ($field === 'amount')
        {{ \App\Support\Money::format((string) $value) }}
    @elseif ($field === 'splits' && is_array($value))
        @foreach ($value as $part)
            <span class="d-block">{{ $part['category'] ?? '—' }}: {{ \App\Support\Money::format((string) ($part['amount'] ?? '0')) }}@if (! empty($part['note'])) <span class="text-muted">({{ $part['note'] }})</span>@endif</span>
        @endforeach
    @elseif (in_array($field, ['type', 'status'], true))
        {{ $labels[$field] ?? $value }}
    @else
        {{ is_array($value) ? implode(', ', $value) : \Illuminate\Support\Str::limit((string) $value, 200) }}
    @endif
</span>
