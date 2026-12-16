{{-- Live Data vs Frozen Snapshot indicator (U-1, N-10). The text states the mode; never colour alone. --}}
@props(['mode', 'detail' => null])
@if ($mode === 'frozen')
    <x-badge tone="frozen" icon="icon-snowflake">Frozen snapshot</x-badge><x-term name="frozen_snapshot" />
@else
    <x-badge tone="live" icon="icon-radio">Live Data — not yet frozen</x-badge><x-term name="live_data" />
@endif
@if ($detail)<span class="fs-xs text-muted">{{ $detail }}</span>@endif
