{{-- Error page layout: no navigation, no user data, no technical details. --}}
@props(['code', 'title', 'icon' => 'bi-exclamation-octagon', 'tone' => 'warning'])
<x-layouts.auth :title="$title" :aside="false">
    <div class="pmm-state px-0 text-start" role="status">
        <div class="pmm-state-icon tone-{{ $tone }} ms-0"><i class="bi {{ $icon }}" aria-hidden="true"></i></div>
        <p class="text-muted fs-sm mb-1">Error {{ $code }}</p>
        <h1 class="pmm-auth-title mt-0">{{ $title }}</h1>
        <p class="text-muted">{{ $slot }}</p>
        <x-button :href="url('/')" variant="default" icon="bi-house">Go to the start page</x-button>
    </div>
</x-layouts.auth>
