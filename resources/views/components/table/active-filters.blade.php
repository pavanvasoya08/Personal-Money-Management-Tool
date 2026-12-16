{{--
    Active filters as removable chips (UX-008), shown under a table toolbar so a person can see at a glance
    what the list is narrowed by. :chips is a list of [param, label, value]: "value" is the display text.
    Each chip's ✕ link reloads the same page without that one parameter (and back on page 1).
--}}
@props(['chips' => []])
@php $chips = array_values(array_filter($chips, fn ($c) => filled($c[2] ?? null))); @endphp
@if ($chips !== [])
    <div {{ $attributes->class('pmm-active-filters') }} aria-label="Active filters">
        <span class="fs-sm text-muted">Showing only:</span>
        @foreach ($chips as [$param, $label, $value])
            <a class="pmm-filter-chip" href="{{ url()->current().'?'.http_build_query(\Illuminate\Support\Arr::except(request()->query(), [$param, 'page'])) }}"
               aria-label="Remove filter {{ $label }}: {{ $value }}">
                <span><span class="text-muted">{{ $label }}:</span> {{ $value }}</span><i class="icon-x" aria-hidden="true"></i>
            </a>
        @endforeach
    </div>
@endif
