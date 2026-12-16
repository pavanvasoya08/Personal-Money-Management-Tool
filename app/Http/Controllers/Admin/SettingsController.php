<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Logging\AuditLogger;
use App\Support\AppSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Application settings (admin.settings.view / .edit). Phase 5 covers the sign-in code, password and lockout
 * policy, the session timeout, and the defaults for new accounts; Phase 13 adds the reminder timing defaults (D-14) and
 * the attachment size limit. Code length stays 6 (U-3). Every change is audited (key names).
 */
class SettingsController extends Controller
{
    /** key => [label, validation rules] */
    public const EDITABLE = [
        'otp.validity_minutes' => ['Code valid for (minutes)', ['required', 'integer', 'between:1,60']],
        'otp.max_attempts' => ['Wrong attempts per code', ['required', 'integer', 'between:1,10']],
        'otp.resend_limit' => ['Resends allowed', ['required', 'integer', 'between:0,10']],
        'otp.resend_window_minutes' => ['Resend window (minutes)', ['required', 'integer', 'between:5,120']],
        'password.min_length' => ['Minimum password length', ['required', 'integer', 'between:8,64']],
        'password.lock_after' => ['Lock after wrong passwords', ['required', 'integer', 'between:3,20']],
        'password.lock_minutes' => ['Lock duration (minutes)', ['required', 'integer', 'between:1,1440']],
        'session.lifetime_minutes' => ['Session timeout (minutes of inactivity)', ['required', 'integer', 'between:5,1440']],
        'session.remember_days' => ['Keep me signed in for (days)', ['required', 'integer', 'between:1,400']],
        'financial_year.default_start_month' => ['Default financial year start for new users', ['required', 'integer', 'between:1,12']],
        'default_timezone' => ['Default timezone for new users', ['required', 'string']],
        'reminders.lead_days' => ['Remind before the due date (days)', ['required', 'integer', 'between:0,60']],
        'reminders.overdue_repeat_days' => ['Repeat overdue reminders every (days)', ['required', 'integer', 'between:1,60']],
        'documents.max_size_kb' => ['Largest attachment (KB)', ['required', 'integer', 'between:256,20480']],
    ];

    public function edit(): View
    {
        return view('admin.settings', [
            'values' => collect(array_keys(AppSettings::DEFAULTS))->mapWithKeys(fn ($k) => [$k => AppSettings::get($k)])->all(),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $rules = [];
        foreach (self::EDITABLE as $key => [, $keyRules]) {
            $rules[str_replace('.', '__', $key)] = $key === 'default_timezone' ? [...$keyRules, Rule::in(\DateTimeZone::listIdentifiers())] : $keyRules;
        }
        $data = $request->validate($rules);

        $changed = [];
        DB::transaction(function () use ($data, $request, $audit, &$changed): void {
            foreach (self::EDITABLE as $key => $unused) {
                $value = $data[str_replace('.', '__', $key)];
                $value = $key === 'default_timezone' ? (string) $value : (int) $value;
                if (AppSettings::get($key) === $value) {
                    continue;
                }
                DB::table('application_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'updated_by' => $request->user()->getKey(), 'updated_at' => now('UTC')]);
                $changed[] = $key;
            }
            if ($changed !== []) {
                $audit->log('settings.updated', $request->user(), null, 'settings', ['keys' => $changed]);
            }
        });
        AppSettings::flush();

        return back()->with('toasts', [['title' => $changed === [] ? 'Nothing to save' : 'Settings saved', 'message' => $changed === [] ? null : 'The change was recorded in the audit log.', 'tone' => $changed === [] ? 'info' : 'success']]);
    }
}
