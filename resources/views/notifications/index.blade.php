{{-- The signed-in user's own dashboard notifications: budget alerts and goals achieved. Newest first. --}}
<x-layouts.app title="Notifications">
    <x-page-header title="Notifications" subtitle="Budget alerts and goals reached. Email copies can be turned off in Preferences; these stay on.">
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
            <x-state kind="empty" icon="icon-bell" title="No notifications">When a budget reaches its alert level or a goal is reached, it appears here.</x-state>
        @else
            <ul class="list-unstyled mb-0 pmm-notif-list">
                @foreach ($notifications as $n)
                    @php $kind = $n->data['kind'] ?? $n->type; @endphp
                    <li @class(['pmm-notif-item', 'is-unread' => $n->read_at === null])>
                        <span class="pmm-notif-icon tone-{{ $kind === 'goal_achieved' ? 'income' : 'warning' }}" aria-hidden="true"><i class="{{ $kind === 'goal_achieved' ? 'icon-trophy' : 'icon-chart-pie' }}"></i></span>
                        <div class="min-w-0 flex-grow-1">
                            <a class="pmm-cell-title" href="{{ route('notifications.open', $n->id) }}">{{ $n->data['title'] ?? 'Notification' }}</a>
                            <div class="fs-sm text-muted">{{ $n->data['message'] ?? '' }}</div>
                        </div>
                        <div class="text-end text-nowrap fs-sm text-muted">
                            {{ \App\View\Display::dateTime((string) $n->created_at) }}
                            @if ($n->read_at === null)<div><x-badge tone="primary">New</x-badge></div>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3"><x-table.pagination :paginator="$notifications" /></div>
        @endif
    </x-section>
</x-layouts.app>
