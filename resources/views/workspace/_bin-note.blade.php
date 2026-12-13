{{-- Shown above a list while its Recycle Bin view is open. --}}
@if ($bin)
    <x-alert tone="secondary">Deleted records no longer count anywhere. Restore one to bring it back, or delete it permanently. The full Recycle Bin screen arrives later.</x-alert>
@endif
