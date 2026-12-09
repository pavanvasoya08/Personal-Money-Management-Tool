{{-- Notification bell foundation: unread count and a link to the user's own notifications. --}}
@props(['count' => 0, 'href' => null])
@if ($href)
    <a href="{{ $href }}" class="btn btn-plain btn-icon position-relative" aria-label="Notifications, {{ $count }} unread">
        <i class="bi bi-bell fs-5" aria-hidden="true"></i>
        @if ($count > 0)
            <span class="pmm-notif-count" aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span>
        @endif
    </a>
@endif
