{{-- One dashboard notification row (notifications page and dashboard); $n has its data decoded. --}}
@php
    $kind = $n->data['kind'] ?? $n->type;
    [$icon, $tone] = match (true) {
        $kind === 'goal_achieved' => ['icon-trophy', 'income'],
        str_ends_with($kind, '_overdue') => ['icon-clock-alert', 'expense'],
        str_ends_with($kind, '_due') => ['icon-calendar-clock', 'info'],
        $kind === 'recurring_pending' => ['icon-repeat', 'info'],
        $kind === 'export_ready' => ['icon-download', 'info'],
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
