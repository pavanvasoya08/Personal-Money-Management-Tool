{{-- Page heading with optional breadcrumbs, subtitle and a page action toolbar (slot "actions"). --}}
@props(['title', 'subtitle' => null, 'breadcrumbs' => []])
<div {{ $attributes->class('pmm-page-header') }}>
    <div class="min-w-0">
        @if ($breadcrumbs)
            <x-breadcrumbs :items="$breadcrumbs" />
        @endif
        <h1 class="pmm-page-title">{{ $title }}</h1>
        @if ($subtitle)
            <p class="pmm-page-subtitle">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <x-toolbar>{{ $actions }}</x-toolbar>
    @endisset
</div>
