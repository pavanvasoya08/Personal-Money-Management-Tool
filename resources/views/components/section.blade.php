{{-- Content section (card) with optional title, subtitle, header actions and footer. --}}
@props(['title' => null, 'subtitle' => null, 'bodyClass' => 'pmm-card-body'])
<section {{ $attributes->class('pmm-card') }} @if ($title) aria-label="{{ $title }}" @endif>
    @if ($title || isset($actions))
        <div class="pmm-card-header">
            <div class="min-w-0">
                @if ($title)<h2 class="pmm-card-title">{{ $title }}</h2>@endif
                @if ($subtitle)<p class="pmm-card-subtitle">{{ $subtitle }}</p>@endif
            </div>
            @isset($actions)
                <div class="d-flex gap-2 align-items-center flex-wrap">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    <div class="{{ $bodyClass }}">{{ $slot }}</div>
    @isset($footer)
        <div class="pmm-card-footer">{{ $footer }}</div>
    @endisset
</section>
