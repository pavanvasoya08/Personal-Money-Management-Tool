<?php

namespace Tests\Feature\Admin;

use App\Jobs\DeleteUserAccount;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\Account\SecurityNotice;
use App\Notifications\Security\ResetPasswordLink;
use App\Services\Logging\AuditLogger;
use App\Services\Logging\LoginHistoryRecorder;
use App\Services\References\ReferenceAllocator;
use App\Services\Snapshots\SnapshotManager;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

class AccountActionsTest extends DatabaseTestCase
{
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->super = $this->makeUser('super_admin');
    }

    private function fakeSession(User $user): void
    {
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'Fixture', 'payload' => '', 'last_activity' => time()]);
    }

    public function test_super_admin_changes_email_and_mobile_directly_and_the_user_is_informed(): void
    {
        $user = $this->makeUser('regular', ['mobile' => '+91 90000 00001']);
        $oldEmail = $user->email;

        $this->actingAs($this->super)->put('/admin/users/'.$user->reference, ['full_name' => $user->full_name, 'email' => 'changed@example.test', 'mobile' => '+91 90000 00002'])->assertRedirect();

        $user->refresh();
        $this->assertSame('changed@example.test', $user->email);
        $this->assertSame('+91 90000 00002', $user->mobile);
        $this->assertNotNull($user->email_verified_at);

        $audit = DB::table('audit_logs')->where('event', 'user.email_changed_by_super_admin')->where('subject_user_id', $user->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame(['field' => 'email', 'verification' => 'none'], json_decode($audit->metadata, true));
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.mobile_changed_by_super_admin', 'subject_user_id' => $user->id]);
        $this->assertSame(0, DB::table('audit_logs')->where('metadata', 'like', '%changed@example.test%')->orWhere('metadata', 'like', '%'.$oldEmail.'%')->count());

        Notification::assertSentOnDemand(SecurityNotice::class, fn ($n, $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === $oldEmail);
        Notification::assertSentTo($user, SecurityNotice::class);
    }

    public function test_deactivation_ends_sessions_and_blocks_sign_in_but_keeps_data(): void
    {
        $user = $this->makeUser();
        $this->fakeSession($user);

        $this->actingAs($this->super)->post('/admin/accounts/'.$user->reference.'/status', ['status' => 'inactive'])->assertRedirect();

        $this->assertSame('inactive', $user->refresh()->status);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.status_changed', 'subject_user_id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $user->id]);

        $this->actingAs($this->super)->post('/admin/accounts/'.$user->reference.'/status', ['status' => 'active'])->assertRedirect();
        $this->assertSame('active', $user->refresh()->status);
    }

    public function test_unlock_password_link_and_session_revocation(): void
    {
        $user = $this->makeUser('regular', ['locked_until' => now('UTC')->addMinutes(10), 'failed_login_count' => 0]);
        $this->fakeSession($user);

        $this->actingAs($this->super)->post('/admin/accounts/'.$user->reference.'/unlock')->assertRedirect();
        $this->assertFalse($user->refresh()->isLocked());

        $this->actingAs($this->super)->post('/admin/accounts/'.$user->reference.'/password-link')->assertRedirect();
        Notification::assertSentTo($user, ResetPasswordLink::class);

        $this->actingAs($this->super)->post('/admin/accounts/'.$user->reference.'/revoke-sessions')->assertRedirect();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());

        foreach (['user.unlocked', 'user.password_reset_link_sent', 'user.sessions_revoked'] as $event) {
            $this->assertDatabaseHas('audit_logs', ['event' => $event, 'subject_user_id' => $user->id, 'actor_id' => $this->super->id]);
        }
    }

    public function test_two_step_reset_needs_the_super_admin_password(): void
    {
        $user = $this->makeUser('regular', ['two_factor_enabled_at' => now('UTC')]);

        $this->actingAs($this->super)->post('/admin/accounts/'.$user->reference.'/reset-two-factor', ['password' => 'not-the-password'])->assertSessionHasErrors('password');
        $this->assertNotNull($user->refresh()->two_factor_enabled_at);

        $this->actingAs($this->super)->post('/admin/accounts/'.$user->reference.'/reset-two-factor', ['password' => self::$fixturePassword])->assertRedirect();
        $user->refresh();
        $this->assertNull($user->two_factor_enabled_at);
        $this->assertTrue($user->two_factor_reset_required);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.two_factor_reset', 'subject_user_id' => $user->id]);
        Notification::assertSentTo($user, SecurityNotice::class);
    }

    public function test_role_assignment_accepts_only_regular_user_roles(): void
    {
        $user = $this->makeUser();
        $adminRole = DB::table('roles')->where('slug', 'admin')->value('id');

        $this->actingAs($this->super)->put('/admin/accounts/'.$user->reference.'/role', ['role_id' => $adminRole])->assertSessionHasErrors('role_id');
        $this->assertSame('regular-user', $user->refresh()->role->slug);
    }

    public function test_deletion_needs_the_typed_email_and_runs_in_the_background(): void
    {
        Queue::fake();
        $user = $this->makeUser();

        $this->actingAs($this->super)->delete('/admin/accounts/'.$user->reference, ['confirmation' => 'wrong@example.test'])->assertSessionHasErrors('confirmation');
        Queue::assertNothingPushed();

        $this->actingAs($this->super)->delete('/admin/accounts/'.$user->reference, ['confirmation' => $user->email])->assertRedirect(route('admin.users.index'));
        Queue::assertPushed(DeleteUserAccount::class);
        $this->assertSame('inactive', $user->refresh()->status);
    }

    public function test_the_deletion_job_removes_the_account_and_redacts_history(): void
    {
        $user = $this->makeUser();
        $reference = $user->reference;
        app(LoginHistoryRecorder::class)->record('login_success', $user);

        (new DeleteUserAccount($user->id, $this->super->id))->handle(app(AuditLogger::class));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('user_settings', ['user_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.deleted', 'record_reference' => $reference]);
        $this->assertNull(DB::table('login_histories')->where('user_id', $user->id)->value('ip_address'));
    }

    public function test_the_deletion_job_removes_snapshots_scenarios_and_their_history(): void
    {
        // Phase 14: every module's clean-up is built, so these no longer block the deletion.
        $this->travelTo(new \DateTimeImmutable('2026-06-15 06:00:00', new \DateTimeZone('UTC')));
        $user = $this->makeUser();
        DB::table('what_if_scenarios')->insert(['id' => (string) Str::ulid(), 'user_id' => $user->id, 'name' => 'Fixture scenario', 'baseline' => '{}', 'assumptions' => '{}', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $snapshot = app(SnapshotManager::class)->generate($user, 2026, 5, 'user');
        app(SnapshotManager::class)->recalculate($user, $snapshot, 'Fixture');
        $this->assertGreaterThan(0, DB::table('snapshot_revisions')->where('user_id', $user->id)->count());

        (new DeleteUserAccount($user->id, $this->super->id))->handle(app(AuditLogger::class));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        foreach (['what_if_scenarios', 'financial_snapshots', 'snapshot_revisions', 'exports'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $user->id)->count(), $table);
        }
        $this->assertDatabaseMissing('audit_logs', ['event' => 'user.deletion_blocked', 'subject_user_id' => $user->id]);
    }

    public function test_the_deletion_job_removes_phase_6_financial_records_with_the_account(): void
    {
        $user = $this->makeUser();
        $account = $this->makeCashAccount($user);
        $category = $this->makeCategory($user);
        DB::transaction(function () use ($user, $account, $category): void {
            $transaction = Transaction::newForOwner($user, ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-01 10:00:00', 'amount' => '100.00', 'source_account_id' => $account->id, 'category_id' => $category->id]);
            $transaction->reference = app(ReferenceAllocator::class)->next($user, 'TXN');
            $transaction->save();
        });

        (new DeleteUserAccount($user->id, $this->super->id))->handle(app(AuditLogger::class));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        foreach (['transactions', 'accounts', 'categories', 'reference_sequences'] as $table) {
            $this->assertSame(0, DB::table($table)->where($table === 'reference_sequences' ? 'scope_key' : 'user_id', $user->id)->count(), $table);
        }
    }

    public function test_the_role_can_be_changed_from_the_edit_form(): void
    {
        $user = $this->makeUser();
        $this->actingAs($this->super)->post('/admin/roles', ['name' => 'Fixture tracker', 'permissions' => ['transactions.view']])->assertRedirect();
        $custom = Role::query()->where('name', 'Fixture tracker')->sole();

        $this->actingAs($this->super)->get('/admin/users/'.$user->reference.'/edit')->assertOk()->assertSee('name="role_id"', false)->assertSee('Fixture tracker');
        $this->actingAs($this->super)->put('/admin/users/'.$user->reference, ['full_name' => $user->full_name, 'email' => $user->email, 'role_id' => $custom->id])
            ->assertRedirect('/admin/users/'.$user->reference);

        $this->assertSame($custom->id, $user->refresh()->role_id);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.role_assigned', 'subject_user_id' => $user->id]);

        // An admin role can never be given to a User.
        $adminRole = Role::query()->where('slug', 'admin')->value('id');
        $this->actingAs($this->super)->put('/admin/users/'.$user->reference, ['full_name' => $user->full_name, 'email' => $user->email, 'role_id' => $adminRole])->assertSessionHasErrors('role_id');
        $this->assertSame($custom->id, $user->refresh()->role_id);
    }
}
