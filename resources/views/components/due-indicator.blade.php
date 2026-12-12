{{--
    Due-date indicator for a calendar date (DATE, in the user's timezone): overdue / due today / within 7 days
    / plain date. Pass :today as the user's local date. Presentation only.
--}}
@props(['due', 'today'])
@php
    $dueDate = $due instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($due) : new \DateTimeImmutable((string) $due);
    $todayDate = $today instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($today) : new \DateTimeImmutable((string) $today);
    $days = (int) $todayDate->setTime(0, 0)->diff($dueDate->setTime(0, 0))->format('%r%a');
    $formatted = $dueDate->format(config('pmm.date_format'));
@endphp
@if ($days < 0)
    <x-badge tone="danger" icon="icon-circle-alert">Overdue {{ abs($days) }}d</x-badge> <span class="fs-xs text-muted">{{ $formatted }}</span>
@elseif ($days === 0)
    <x-badge tone="warning" icon="icon-alarm-clock">Due today</x-badge>
@elseif ($days <= 7)
    <x-badge tone="warning" icon="icon-clock">In {{ $days }}d</x-badge> <span class="fs-xs text-muted">{{ $formatted }}</span>
@else
    <span class="fs-sm">{{ $formatted }}</span>
@endif
