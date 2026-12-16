{{-- Personal preferences (D-12, D-13, D-14). Dashboard Notifications and security emails are always on. --}}
<x-layouts.app title="Preferences">
    <x-page-header title="My account" subtitle="Your details and how the app works for you." />
    <x-account.tabs />
    <form method="POST" action="{{ route('settings.preferences.update') }}" novalidate>
        @csrf @method('PUT')
        <div class="row g-3">
            <div class="col-xl-6">
                <x-section title="Regional">
                    <x-form.select name="timezone" label="Timezone" :options="array_combine($timezones, $timezones)" :value="$settings->timezone" :required="true" help="Dates and times are shown in this timezone. Snapshots run at 02:00 on the 5th in this timezone." />
                    <x-form.select name="date_format" label="Date format" :options="$dateFormats" :value="$settings->date_format" :required="true" />
                    <x-form.select name="fy_start_month" label="Financial year starts in" :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Carbon\Carbon::create(2026, $m, 1)->format('F')])->all()" :value="$settings->fy_start_month" :disabled="! $canEditFinancialYear" :help="$canEditFinancialYear ? 'Used by budgets, the Transactions summary and later reports. The default is April (1 April – 31 March). Now: '.(fn ($fy) => $fy->label().', '.$fy->start->format('j M Y').' – '.$fy->end->format('j M Y'))(\App\Support\FinancialYear::containing(new \DateTimeImmutable('now', new \DateTimeZone($settings->timezone ?: 'Asia/Kolkata')), (int) $settings->fy_start_month)).'. A change applies to the current and later periods.' : 'Your role does not allow changing this.'" />
                    <x-form.input name="currency" label="Currency" value="Indian Rupee (₹ INR)" readonly help="All amounts are recorded in INR." />
                </x-section>
                <x-section title="Reminder timing" :subtitle="'Leave empty to use the system default ('.\App\Support\AppSettings::int('reminders.lead_days').' days before, every '.\App\Support\AppSettings::int('reminders.overdue_repeat_days').' days while overdue). A single reminder can still have its own timing.'" class="mt-3">
                    <div class="row g-3">
                        <x-form.input name="reminder_lead_days" type="number" label="Remind me before the due date (days)" :value="$settings->reminder_lead_days" min="0" max="60" col="col-sm-6" />
                        <x-form.input name="overdue_repeat_days" type="number" label="Repeat when overdue every (days)" :value="$settings->overdue_repeat_days" min="1" max="60" col="col-sm-6" />
                    </div>
                </x-section>
            </div>
            <div class="col-xl-6">
                <x-section title="Notifications" subtitle="Dashboard notifications are always on, so nothing important is missed." body-class="p-0">
                    <div class="pmm-table-wrap">
                        <table class="pmm-table">
                            <caption class="visually-hidden">Notification channels</caption>
                            <thead><tr><th scope="col">Event</th><th scope="col" class="text-center">Dashboard</th><th scope="col" class="text-center">Email</th></tr></thead>
                            <tbody>
                                @foreach ([['email_budget_alerts', 'Budget alerts', $settings->email_budget_alerts], ['email_goal_achieved', 'Goal achieved', $settings->email_goal_achieved]] as [$field, $label, $on])
                                    <tr>
                                        <td>{{ $label }}</td>
                                        <td class="text-center"><input class="form-check-input" type="checkbox" checked disabled aria-label="{{ $label }}: dashboard (always on)"></td>
                                        <td class="text-center"><div class="form-check form-switch d-inline-block m-0"><input type="hidden" name="{{ $field }}" value="0"><input class="form-check-input" type="checkbox" role="switch" name="{{ $field }}" value="1" @checked(old($field, $on)) aria-label="{{ $label }}: email"></div></td>
                                    </tr>
                                @endforeach
                                @foreach (['Payment reminders', 'Security and account emails'] as $label)
                                    <tr>
                                        <td>{{ $label }} <span class="fs-xs text-muted d-block">Always sent</span></td>
                                        <td class="text-center"><input class="form-check-input" type="checkbox" checked disabled aria-label="{{ $label }}: dashboard (always on)"></td>
                                        <td class="text-center"><input class="form-check-input" type="checkbox" checked disabled aria-label="{{ $label }}: email (always on)"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-section>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button type="submit" icon="icon-check">Save preferences</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
