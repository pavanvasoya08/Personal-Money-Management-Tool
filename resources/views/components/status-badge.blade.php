{{-- Status badge with a dot. The word always states the status; the tone only reinforces it. --}}
@props(['status', 'tone' => null, 'label' => null])
@php
    $value = $status instanceof \BackedEnum ? $status->value : (string) $status;
    $tone ??= match (strtolower($value)) {
        'completed', 'active', 'paid', 'published', 'achieved', 'settled', 'sent', 'success' => 'success',
        'pending', 'due', 'due_today', 'partially_paid', 'partially_settled', 'in_progress', 'pending_confirmation' => 'warning',
        'upcoming', 'scheduled', 'queued', 'draft' => 'info',
        'failed', 'overdue', 'blocked', 'locked', 'written_off' => 'danger',
        default => 'neutral',
    };
    $label ??= $status instanceof \App\Enums\TransactionStatus ? $status->label() : ucfirst(str_replace('_', ' ', $value));
@endphp
<x-badge :tone="$tone" :dot="true" {{ $attributes }}>{{ $label }}</x-badge>
