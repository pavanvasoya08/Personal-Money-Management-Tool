{{-- Left navigation, as on the owner-approved design canvas: text links under section labels. Sections and items arrive already filtered by route and permission. --}}
@props(['sections' => [], 'workspace' => 'personal', 'home' => null, 'switcher' => null])
<aside class="pmm-sidebar" id="pmm-sidebar" aria-label="Main navigation">
    <a href="{{ $home ?? url('/') }}" class="pmm-brand">
        <span class="pmm-brand-mark" aria-hidden="true">₹</span>
        <span class="pmm-brand-text">Money Manager</span>
    </a>
    @if ($switcher)
        <x-layout.workspace-switcher :current="$workspace" :personal="$switcher['personal']" :admin="$switcher['admin']" />
    @endif
    <nav class="pmm-nav" aria-label="{{ $workspace === 'admin' ? 'Administration' : 'My finances' }}">
        @foreach ($sections as $section)
            <div class="pmm-nav-section">{{ $section['label'] }}</div>
            @foreach ($section['items'] as $item)
                <x-layout.nav-link :href="$item['href']" :icon="$item['icon'] ?? null" :active="$item['active'] ?? false" :badge="$item['badge'] ?? null">{{ $item['label'] }}</x-layout.nav-link>
            @endforeach
        @endforeach
    </nav>
</aside>
