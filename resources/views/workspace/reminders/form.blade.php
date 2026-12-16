{{-- Add a custom reminder, or edit one: custom reminders change everything; payment reminders change only their timing (D-14). --}}
@php
    $editing = $reminder !== null;
    $custom = ! $editing || \App\Services\Reminders\ReminderEngine::kind($reminder) === 'custom';
    $title = $editing ? ($custom ? 'Edit reminder' : 'Reminder timing') : 'Add reminder';
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="[['label' => 'Reminders', 'href' => route('workspace.reminders.index')], ['label' => $editing ? $reminder->reference : 'New']]" :subtitle="$editing && ! $custom ? $reminder->title : null" />
    <form method="POST" action="{{ $editing ? route('workspace.reminders.update', $reminder->reference) : route('workspace.reminders.store') }}" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        @if ($custom)
            <x-section title="Reminder" class="mb-3">
                <x-form.input name="title" label="Remind me about" :value="$reminder?->title" :required="true" maxlength="200" placeholder="For example Pay the property tax" />
                <div class="row g-3">
                    <x-form.input type="date" name="due_date" label="Due date" :value="$reminder?->due_date?->format('Y-m-d') ?? $today" :required="true" col="col-md-6" />
                    <x-form.currency name="amount_due" label="Amount" :value="$reminder?->amount_due" col="col-md-6" help="Optional. It is shown in the reminder; nothing is paid or recorded." />
                </div>
            </x-section>
        @endif
        <x-section title="Timing" subtitle="Leave empty to use your usual timing ({{ $timing['lead'] }} days before, every {{ $timing['repeat'] }} days while overdue)." class="mb-3">
            <div class="row g-3">
                <x-form.input type="number" name="lead_days" label="Remind me before the due date (days)" :value="$reminder?->lead_days" min="0" max="60" col="col-md-6" />
                <x-form.input type="number" name="overdue_repeat_days" label="Repeat while overdue every (days)" :value="$reminder?->overdue_repeat_days" min="1" max="60" col="col-md-6" />
            </div>
        </x-section>
        <x-form.actions>
            <x-button :href="route('workspace.reminders.index')" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">{{ $editing ? 'Save' : 'Add reminder' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
