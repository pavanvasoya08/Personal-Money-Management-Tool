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
                    @php
                        $kind = $n->data['kind'] ?? $n->type;
                        [$icon, $tone] = match (true) {
                            $kind === 'goal_achieved' => ['icon-trophy', 'income'],
                            str_ends_with($kind, '_overdue') => ['icon-clock-alert', 'expense'],
                            str_ends_with($kind, '_due') => ['icon-calendar-clock', 'info'],
                            $kind === 'recurring_pending' => ['icon-repeat', 'info'],
                            default => ['icon-chart-pie', 'warning'],
                        };
                    @endphp
                    <li @class(['pmm-notif-item', 'is-unread' => $n->read_at === null])>
                        <span class="pmm-notif-icon tone-{{ $tone }}" aria-hidden="true"><i class="{{ $icon }}"></i></span>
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
