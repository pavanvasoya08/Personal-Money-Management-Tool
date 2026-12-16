{{-- Shown above a list while its Recycle Bin view is open. --}}
@if ($bin)
    <x-alert tone="secondary">Deleted records no longer count anywhere. Restore one to bring it back, or delete it permanently. They are deleted permanently by themselves after 60 days.@can('recycle_bin.view') <a href="{{ route('workspace.recycle-bin') }}">Open the Recycle Bin</a> for everything in one place.@endcan</x-alert>
@endif
