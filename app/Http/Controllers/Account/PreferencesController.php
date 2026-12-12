<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\UserSetting;
use App\Services\Logging\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Personal preferences (Matrix "Personal preferences"; D-12, D-13, D-14, U-2, N-6). Currency is INR only and
 * language English only (A1-08, R-3). Dashboard Notifications and security emails cannot be switched off.
 */
class PreferencesController extends Controller
{
    public const DATE_FORMATS = ['d M Y' => '09 Dec 2026', 'd/m/Y' => '09/12/2026', 'Y-m-d' => '2026-12-09', 'M d, Y' => 'Dec 09, 2026'];

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('account.preferences', [
            'settings' => $this->settingsFor($user),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'dateFormats' => self::DATE_FORMATS,
            'canEditFinancialYear' => Gate::allows('financial_year.edit'),
        ]);
    }

    public function update(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'timezone' => ['required', 'string', Rule::in(\DateTimeZone::listIdentifiers())],
            'date_format' => ['required', Rule::in(array_keys(self::DATE_FORMATS))],
            'fy_start_month' => ['nullable', 'integer', 'between:1,12'],
            'reminder_lead_days' => ['nullable', 'integer', 'between:0,60'],
            'overdue_repeat_days' => ['nullable', 'integer', 'between:1,60'],
            'email_budget_alerts' => ['nullable', 'boolean'],
            'email_goal_achieved' => ['nullable', 'boolean'],
        ]);

        $settings = $this->settingsFor($user);
        $values = [
            'timezone' => $data['timezone'],
            'date_format' => $data['date_format'],
            'reminder_lead_days' => $data['reminder_lead_days'] ?? null,
            'overdue_repeat_days' => $data['overdue_repeat_days'] ?? null,
            'email_budget_alerts' => $request->boolean('email_budget_alerts'),
            'email_goal_achieved' => $request->boolean('email_goal_achieved'),
        ];
        if (Gate::allows('financial_year.edit') && isset($data['fy_start_month'])) {
            $values['fy_start_month'] = (int) $data['fy_start_month'];
        }

        $settings->fill($values);
        $changed = array_keys($settings->getDirty());
        if ($changed !== []) {
            $settings->forceFill(['updated_by' => $user->getKey()])->save();
            $activity->log($user, 'preferences.updated', 'preferences', 'Preferences updated', $user, adminVisible: true, changes: ['fields' => $changed]);
        }

        return back()->with('toasts', [['title' => $changed === [] ? 'Nothing to save' : 'Preferences saved', 'tone' => $changed === [] ? 'info' : 'success']]);
    }

    private function settingsFor($user): UserSetting
    {
        $settings = UserSetting::query()->find($user->getKey());
        if ($settings === null) {
            $settings = UserSetting::newForOwner($user, ['timezone' => config('pmm.default_user_timezone'), 'date_format' => config('pmm.date_format'), 'fy_start_month' => 4, 'email_budget_alerts' => true, 'email_goal_achieved' => true, 'language' => 'en']);
            $settings->forceFill(['created_by' => $user->getKey()])->save();
        }

        return $settings;
    }
}
