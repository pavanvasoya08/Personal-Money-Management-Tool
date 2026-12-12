<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\SettingsController;
use App\Support\AppSettings;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

class SettingsTest extends DatabaseTestCase
{
    private function payload(array $overrides = []): array
    {
        $values = [];
        foreach (array_keys(SettingsController::EDITABLE) as $key) {
            $values[str_replace('.', '__', $key)] = AppSettings::get($key);
        }

        return array_merge($values, $overrides);
    }

    public function test_super_admin_changes_the_session_timeout_and_it_is_audited(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->get('/admin/settings')->assertOk()->assertSee('Sign out after inactivity');
        $this->actingAs($super)->put('/admin/settings', $this->payload(['session__lifetime_minutes' => 30]))->assertRedirect();

        $this->assertSame('30', DB::table('application_settings')->where('key', 'session.lifetime_minutes')->value('value'));
        $audit = DB::table('audit_logs')->where('event', 'settings.updated')->first();
        $this->assertSame(['keys' => ['session.lifetime_minutes']], json_decode($audit->metadata, true));
    }

    public function test_out_of_range_values_are_rejected(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->put('/admin/settings', $this->payload(['session__lifetime_minutes' => 1]))->assertSessionHasErrors('session__lifetime_minutes');
        $this->actingAs($super)->put('/admin/settings', $this->payload(['password__lock_after' => 0]))->assertSessionHasErrors('password__lock_after');
        $this->actingAs($super)->put('/admin/settings', $this->payload(['session__remember_days' => 500]))->assertSessionHasErrors('session__remember_days');
    }

    public function test_an_admin_needs_the_settings_grants(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get('/admin/settings')->assertForbidden();
        $this->actingAs($admin)->put('/admin/settings', $this->payload(['session__lifetime_minutes' => 30]))->assertForbidden();
    }
}
