@props(['type'])
@php $type = $type instanceof \App\Enums\TransactionType ? $type : \App\Enums\TransactionType::from($type); @endphp
<x-badge :tone="$type->tone()" :icon="$type->icon()" {{ $attributes }}>{{ $type->label() }}</x-badge>
