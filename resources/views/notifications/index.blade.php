{{-- The signed-in user's own dashboard notifications: budget alerts and goals achieved. Newest first. --}}
<x-layouts.app title="Notifications">
    <x-page-header title="Notifications" subtitle="Budget alerts, goals reached and payment reminders. Email copies can be turned off in Preferences; these stay on.">
        @can('notifications.edit')
            @if ($notifications->getCollection()->contains(fn ($n) => $n->read_at === null))
                <x-slot:actions>
                    <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<x-button type="submit" variant="default" icon="icon-check-check">Mark all as read</x-button></form>
                </x-slot:actions>
            @endif
        @endcan
    </x-page-header>

    <x-section>
        @if ($notifications->isEmpty())
            <x-state kind="empty" icon="icon-bell" title="No notifications">Budget alerts, goals reached and payment reminders (renewals, installments, loans and recurring entries waiting for you) appear here.</x-state>
        @else
            <ul class="list-unstyled mb-0 pmm-notif-list">
                @foreach ($notifications as $n)
                    @include('notifications._item', ['n' => $n])
                @endforeach
            </ul>
            <div class="mt-3"><x-table.pagination :paginator="$notifications" /></div>
        @endif
    </x-section>
</x-layouts.app>
