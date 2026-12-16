<?php

namespace Tests\Feature\Reminders;

use App\Http\Controllers\Admin\SettingsController;
use App\Models\Reminder;
use App\Notifications\Obligations\PaymentReminderEmail;
use App\Services\Obligations\Clock;
use App\Services\Obligations\LoanManager;
use App\Support\AppSettings;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;
use Tests\Feature\Obligations\ObligationTestHelpers;

/**
 * Phase 13: the Reminder System (MRD Part 14; A1-07, I-8, D-14, T-61; FCR "Payment reminder escalation").
 * Days are in the user's timezone (Asia/Kolkata); 06:00 UTC is 11:30 IST. Fictional fixtures only.
 */
class ReminderSystemTest extends DatabaseTestCase
{
    use FinanceFixtures, ObligationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->day('2026-06-10');
    }

    private function day(string $date): void
    {
        $this->travelTo(new DateTimeImmutable($date.' 06:00:00', new DateTimeZone('UTC')));
    }

    private function runDaily(): void
    {
        Artisan::call('pmm:obligations-daily');
    }

    /** @return array<string, int> stage => dispatch rows (dashboard and email) */
    private function stages(Reminder $reminder): array
    {
        return DB::table('reminder_dispatches')->where('reminder_id', $reminder->id)->groupBy('stage')->selectRaw('stage, COUNT(*) AS n')->pluck('n', 'stage')->map(fn ($n) => (int) $n)->all();
    }

    public function test_t61_timing_resolves_reminder_then_user_then_system_default(): void
    {
        $user = $this->makeUser();
        DB::table('application_settings')->updateOrInsert(['key' => 'reminders.lead_days'], ['value' => json_encode(3), 'updated_at' => now('UTC')]);
        AppSettings::flush();
        DB::table('user_settings')->where('user_id', $user->id)->update(['reminder_lead_days' => 5]);
        $this->assertSame(5, Clock::reminderTiming($user->id)['lead']);
        $this->assertSame(1, Clock::reminderTiming($user->id, 1)['lead'], 'That reminder uses 1.');
        DB::table('user_settings')->where('user_id', $user->id)->update(['reminder_lead_days' => null]);
        $this->assertSame(3, Clock::reminderTiming($user->id)['lead'], 'After the user clears their setting, others use 3.');

        // The Super Admin changes the system default in Application Settings.
        $super = $this->makeUser('super_admin');
        $payload = collect(SettingsController::EDITABLE)->keys()->mapWithKeys(fn ($k) => [str_replace('.', '__', $k) => AppSettings::get($k)])->all();
        $this->actingAs($super)->put('/admin/settings', ['reminders__lead_days' => 7] + $payload)->assertRedirect();
        AppSettings::flush();
        $this->assertSame(7, Clock::reminderTiming($user->id)['lead']);
    }

    public function test_a_custom_reminder_escalates_once_per_stage_and_day_until_marked_done(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/my/reminders', ['title' => 'Fixture property tax', 'amount_due' => '4,500.00', 'due_date' => '2026-06-14', 'overdue_repeat_days' => '2'])->assertRedirect();
        $reminder = Reminder::query()->ownedBy($user)->sole();
        $this->assertSame(['REM-000001', '4500.00', 'scheduled'], [$reminder->reference, (string) $reminder->amount_due, $reminder->status]);

        $this->runDaily();
        $this->assertSame([], $this->stages($reminder), '10 June: more than 3 days before.');
        $this->day('2026-06-11');
        $this->runDaily();
        $this->runDaily();
        $this->assertSame(['upcoming' => 2], $this->stages($reminder), 'Upcoming once, on the dashboard and by email.');
        $this->day('2026-06-14');
        $this->runDaily();
        $this->assertSame(['due_today' => 2, 'upcoming' => 2], $this->stages($reminder));
        $this->day('2026-06-15');
        $this->runDaily();
        $this->day('2026-06-16');
        $this->runDaily();
        $this->assertSame(2, $this->stages($reminder)['overdue'], '15 June overdue; 16 June waits (every 2 days).');
        $this->day('2026-06-17');
        $this->runDaily();
        $this->assertSame(4, $this->stages($reminder)['overdue']);
        $this->assertSame('overdue', $reminder->refresh()->status);
        $this->assertSame(4, DB::table('notifications')->where('notifiable_id', $user->id)->where('type', 'payment_reminder')->count());
        Notification::assertSentToTimes($user, PaymentReminderEmail::class, 4);
        $this->get('/notifications')->assertOk()->assertSee('Fixture property tax is overdue');

        $this->post('/my/reminders/'.$reminder->reference.'/done')->assertRedirect();
        $this->day('2026-06-19');
        $this->runDaily();
        $this->assertSame(['completed', 4], [$reminder->refresh()->status, $this->stages($reminder)['overdue']], 'Done: no more reminders.');
        $this->get('/my/reminders?tab=completed')->assertOk()->assertSee('Fixture property tax');

        // Recycle Bin, then permanent deletion with its notifications.
        $this->delete('/my/reminders/'.$reminder->reference)->assertRedirect();
        $this->delete('/my/reminders/'.$reminder->reference.'/permanent')->assertRedirect();
        $this->assertFalse(DB::table('reminders')->where('id', $reminder->id)->exists());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $user->id)->where('type', 'payment_reminder')->count());
    }

    public function test_a_loan_reminder_follows_the_loan_and_stops_when_it_is_settled(): void
    {
        $user = $this->makeUser();
        $account = $this->bankAccount($user, '100000.00');
        $loan = app(LoanManager::class)->create($user, [
            'direction' => 'lent', 'contact_id' => $this->contact($user)->id, 'principal' => '20000', 'account' => 'account:'.$account->id,
            'occurred_at' => '2026-06-01T10:00', 'interest_type' => 'none', 'due_date' => '2026-06-12',
        ]);
        $this->runDaily();
        $reminder = Reminder::query()->ownedBy($user)->where('loan_id', $loan->id)->sole();
        $this->assertSame(['Money lent to Fixture Friend', '20000.00', 'due'], [$reminder->title, (string) $reminder->amount_due, $reminder->status]);
        $this->assertSame(['upcoming' => 2], $this->stages($reminder));

        // A payment reminder is not deleted on its own: stop it, or resume it.
        $this->actingAs($user)->delete('/my/reminders/'.$reminder->reference)->assertSessionHasErrors();
        $this->post('/my/reminders/'.$reminder->reference.'/stop')->assertRedirect();
        $this->day('2026-06-12');
        $this->runDaily();
        $this->assertSame(['upcoming' => 2], $this->stages($reminder), 'Stopped: nothing sent.');
        $this->post('/my/reminders/'.$reminder->reference.'/resume')->assertRedirect();
        $this->runDaily();
        $this->assertSame(['due_today' => 2, 'upcoming' => 2], $this->stages($reminder));
        $this->put('/my/reminders/'.$reminder->reference, ['lead_days' => '1', 'overdue_repeat_days' => '7', 'title' => 'ignored'])->assertRedirect();
        $this->assertSame([1, 7, 'Money lent to Fixture Friend'], [$reminder->refresh()->lead_days, $reminder->overdue_repeat_days, $reminder->title]);

        app(LoanManager::class)->repay($user, $loan, ['amount' => '20000', 'principal_part' => '20000', 'interest_part' => '0', 'occurred_at' => '2026-06-12T12:00', 'account' => 'account:'.$account->id]);
        $this->day('2026-06-13');
        $this->runDaily();
        $this->assertSame('completed', $reminder->refresh()->status, 'Remaining ₹0.00: stopped automatically.');
        $this->assertArrayNotHasKey('overdue', $this->stages($reminder));

        // Permanently deleting the loan removes its reminder (no foreign-key error).
        app(LoanManager::class)->delete($user, $loan->refresh());
        app(LoanManager::class)->forceDelete($user, $loan->refresh());
        $this->assertFalse(DB::table('reminders')->where('id', $reminder->id)->exists());
    }

    public function test_a_credit_card_bill_reminder_stops_on_a_payment_after_the_statement_day(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '50000.00');
        $card = $this->creditCard($user);
        DB::table('cards')->where('id', $card->id)->update(['statement_day' => 1, 'payment_due_day' => 12]);
        $this->runDaily();
        $this->assertSame(0, Reminder::query()->ownedBy($user)->whereNotNull('card_id')->count(), 'Nothing owed, no bill reminder.');

        $this->record($user, 'expense', '3000.00', $card, null, '2026-06-05T10:00');
        $this->runDaily();
        $reminder = Reminder::query()->ownedBy($user)->where('card_id', $card->id)->sole();
        $this->assertSame(['Fixture Credit bill', '2026-06-12', null], [$reminder->title, $reminder->due_date->format('Y-m-d'), $reminder->amount_due]);
        $this->assertSame(['upcoming' => 2], $this->stages($reminder));

        $this->record($user, 'transfer', '1000.00', [$savings, $card], null, '2026-06-10T09:00');
        $this->day('2026-06-11');
        $this->runDaily();
        $this->assertSame('completed', $reminder->refresh()->status, 'A transfer to the card on or after the statement day.');
        $this->assertSame(['49000.00', '2000.00'], [$this->balanceOf($savings), $this->outstandingOf($card)], 'Reminders never move money.');
    }

    public function test_reminders_are_private_and_need_their_permissions(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/my/reminders', ['title' => 'Fixture private', 'due_date' => '2026-06-20']);
        $reminder = Reminder::query()->ownedBy($user)->sole();
        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $other = $this->makeUser($type);
            $this->flushSession();
            $this->actingAs($other)->get('/my/reminders')->assertOk()->assertDontSee('Fixture private');
            $this->get('/my/reminders/'.$reminder->reference.'/edit')->assertNotFound();
            $this->post('/my/reminders/'.$reminder->reference.'/stop')->assertNotFound();
        }
        $this->assertSame('scheduled', $reminder->refresh()->status);
    }
}
