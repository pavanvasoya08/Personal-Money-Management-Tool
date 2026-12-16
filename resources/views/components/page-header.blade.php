{{--
    Page heading with optional breadcrumbs, subtitle and a page action toolbar (slot "actions"). On pages that have
    a guide (config pmm-help.contextual) a Help link is added when the reader may read that guide (Phase 13).
--}}
@props(['title', 'subtitle' => null, 'breadcrumbs' => []])
@php
    $helpGuide = auth()->check() && \Illuminate\Support\Facades\Route::has('help.show')
        ? app(\App\Services\Help\HelpLibrary::class)->forRoute(auth()->user(), request()->route()?->getName())
        : null;
@endphp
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
    @if (isset($actions) || $helpGuide)
        <x-toolbar>
            @if ($helpGuide)
                <a class="btn btn-default" href="{{ route('help.show', $helpGuide->slug) }}" title="{{ $helpGuide->title }}"><i class="icon-circle-help" aria-hidden="true"></i><span>Help</span></a>
            @endif
            {{ $actions ?? '' }}
        </x-toolbar>
    @endif
</div>
