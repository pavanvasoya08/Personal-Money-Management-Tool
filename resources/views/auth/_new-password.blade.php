{{-- New password + confirmation fields shared by reset, set-password and change-password forms. --}}
<x-form.input name="password" type="password" label="New password" :required="true" autocomplete="new-password"
    :help="'At least '.\App\Support\AppSettings::int('password.min_length').' characters, with letters and numbers.'" />
<x-form.input name="password_confirmation" type="password" label="Confirm new password" :required="true" autocomplete="new-password" />
