{{-- Application settings: sign-in codes, passwords and lockout, defaults for new accounts, reminder timing and the attachment limit. Audited. --}}
@php $canEdit = \Illuminate\Support\Facades\Gate::allows('admin.settings.edit'); $f = fn ($k) => str_replace('.', '__', $k); @endphp
<x-layouts.app title="Application settings" workspace="admin">
    <x-page-header title="Application settings" subtitle="System-wide values. Every change is recorded in the audit log." />
    @if ($errors->any())<x-alert tone="danger">Please fix the highlighted fields.</x-alert>@endif
    <form method="POST" action="{{ route('admin.settings.update') }}" novalidate>
        @csrf @method('PUT')
        <fieldset @disabled(! $canEdit)>
            <div class="row g-3">
                <div class="col-xl-6">
                    <x-section title="Sign-in codes" subtitle="Two-step verification by email code (R-4).">
                        <div class="row g-3">
                            <x-form.input name="code_length" label="Code length" :value="$values['otp.code_length']" readonly col="col-sm-6" help="Fixed at 6 digits." />
                            <x-form.input :name="$f('otp.validity_minutes')" type="number" label="Code valid for (minutes)" :value="$values['otp.validity_minutes']" min="1" max="60" :required="true" col="col-sm-6" />
                            <x-form.input :name="$f('otp.max_attempts')" type="number" label="Wrong attempts per code" :value="$values['otp.max_attempts']" min="1" max="10" :required="true" col="col-sm-6" help="The code stops working after this; the account is not locked." />
                            <x-form.input :name="$f('otp.resend_limit')" type="number" label="Resends allowed" :value="$values['otp.resend_limit']" min="0" max="10" :required="true" col="col-sm-6" help="The first code is not counted." />
                            <x-form.input :name="$f('otp.resend_window_minutes')" type="number" label="Resend window (minutes)" :value="$values['otp.resend_window_minutes']" min="5" max="120" :required="true" col="col-sm-6" help="Rolling window for the resend limit." />
                        </div>
                    </x-section>
                </div>
                <div class="col-xl-6">
                    <x-section title="Passwords and lockout">
                        <div class="row g-3">
                            <x-form.input :name="$f('password.min_length')" type="number" label="Minimum length" :value="$values['password.min_length']" min="8" max="64" :required="true" col="col-sm-4" help="Letters and numbers required." />
                            <x-form.input :name="$f('password.lock_after')" type="number" label="Lock after wrong passwords" :value="$values['password.lock_after']" min="3" max="20" :required="true" col="col-sm-4" />
                            <x-form.input :name="$f('password.lock_minutes')" type="number" label="Lock duration (minutes)" :value="$values['password.lock_minutes']" min="1" max="1440" :required="true" col="col-sm-4" />
                        </div>
                    </x-section>
                    <x-section title="Sessions" class="mt-3">
                        <x-form.input :name="$f('session.lifetime_minutes')" type="number" label="Sign out after inactivity (minutes)" :value="$values['session.lifetime_minutes']" min="5" max="1440" :required="true" help="Applies from the next request." />
                        <x-form.input :name="$f('session.remember_days')" type="number" label="Keep me signed in for (days)" :value="$values['session.remember_days']" min="1" max="400" :required="true" help="For new sign-ins with Keep me signed in ticked. Signing out, changing the password or Sign out all devices still ends it at once." />
                    </x-section>
                    <x-section title="Defaults for new accounts" class="mt-3">
                        <x-form.select :name="$f('default_timezone')" label="Default timezone" :options="array_combine($timezones, $timezones)" :value="$values['default_timezone']" :required="true" help="Copied into each new account's preferences. Storage is always UTC." />
                        <x-form.select :name="$f('financial_year.default_start_month')" label="Default financial year start" :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Carbon\Carbon::create(2026, $m, 1)->format('F')])->all()" :value="$values['financial_year.default_start_month']" :required="true" />
                        <x-form.input name="currency" label="Currency" value="Indian Rupee (₹ INR)" readonly help="INR only in this release." />
                    </x-section>
                    <x-section title="Reminders and attachments" subtitle="System defaults. A user's own setting, and then a single reminder's setting, take priority (D-14)." class="mt-3">
                        <div class="row g-3">
                            <x-form.input :name="$f('reminders.lead_days')" type="number" label="Remind before the due date (days)" :value="$values['reminders.lead_days']" min="0" max="60" :required="true" col="col-sm-6" />
                            <x-form.input :name="$f('reminders.overdue_repeat_days')" type="number" label="Repeat overdue reminders every (days)" :value="$values['reminders.overdue_repeat_days']" min="1" max="60" :required="true" col="col-sm-6" />
                            <x-form.input :name="$f('documents.max_size_kb')" type="number" label="Largest attachment (KB)" :value="$values['documents.max_size_kb']" min="256" max="20480" :required="true" col="col-sm-6" help="PDF, JPEG, PNG and WebP files. Keep it below the server's upload_max_filesize." />
                        </div>
                    </x-section>
                </div>
            </div>
        </fieldset>
        @if ($canEdit)
            <x-form.actions class="mt-3"><x-button type="submit" icon="icon-check">Save settings</x-button></x-form.actions>
        @endif
    </form>
</x-layouts.app>
