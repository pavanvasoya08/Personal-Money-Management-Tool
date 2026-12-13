{{--
    Budget or goal progress. :value is a percentage computed by the server (whole number); the label states it
    in text. kind="budget" colours by :threshold (alert %) and 100% (over budget). :text replaces the shown
    figure (for example "83.3%", one decimal from the server).
--}}
@props(['value', 'label', 'kind' => 'goal', 'threshold' => 80, 'text' => null])
@php
    $percent = max(0, (int) $value);
    $tone = $kind === 'budget' ? ($percent >= 100 ? 'over' : ($percent >= $threshold ? 'warn' : 'ok')) : 'primary-token';
@endphp
<div {{ $attributes->class('d-flex align-items-center gap-2') }}>
    <div class="progress flex-grow-1" role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
        <div class="progress-bar bg-{{ $tone }}" style="width: {{ min($percent, 100) }}%"></div>
    </div>
    <span @class(['fs-xs fw-semibold', 'text-expense' => $kind === 'budget' && $percent >= 100]) style="min-width:3.6em;text-align:right">{{ $text ?? $percent.'%' }}</span>
</div>
