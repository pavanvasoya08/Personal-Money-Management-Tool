<?php

namespace Tests\Feature\Obligations;

use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\Transaction;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\TransactionManager;
use App\Services\Obligations\SubscriptionManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Subscriptions (Financial Calculation Rules, Subscriptions; Phase 9 scenarios A, B, F and G). A subscription,
 * its schedule, its reminders and its "renews automatically" nature never create a transaction: only a payment the
 * user records does.
 */
class SubscriptionsTest extends DatabaseTestCase
{
    use FinanceFixtures, ObligationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new \DateTimeImmutable('2026-05-15 06:00:00', new \DateTimeZone('UTC')));
        Notification::fake();
    }

    private function subscription($user, string $amount, string $date, array $extra = []): Subscription
    {
        return app(SubscriptionManager::class)->create($user, $extra + [
            'name' => 'Fixture Streaming', 'amount' => $amount, 'billing_cycle' => 'monthly', 'next_renewal_date' => $date,
            'category_id' => $this->category($user, 'expense', 'Fixture Entertainment '.uniqid())->id,
        ]);
    }

    private function openCharge(Subscription $subscription): SubscriptionCharge
    {
        return SubscriptionCharge::query()->where('subscription_id', $subscription->id)->whereIn('status', ['due', 'overdue', 'partially_paid'])->sole();
    }

    public function test_scenario_a_nothing_counts_until_the_payment_is_recorded(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $subscription = $this->subscription($user, '499', '2026-05-16');

        Artisan::call('pmm:obligations-daily');
        Artisan::call('pmm:obligations-daily');
        $charge = $this->openCharge($subscription);
        $this->assertSame(['2026-05-16', '2026-06-15', '499.00', 'due'], [$charge->period_start->format('Y-m-d'), $charge->period_end->format('Y-m-d'), (string) $charge->amount_due, $charge->status]);
        $this->assertSame(1, SubscriptionCharge::query()->where('subscription_id', $subscription->id)->count(), 'Running the job again opens nothing new.');
        $this->assertSame([0, '10000.00', '0.00'], [$this->transactionCount($user), $this->balanceOf($savings), $this->totals($user)['expense']], 'Due is not paid.');
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $user->id)->where('type', 'payment_reminder')->count(), 'One reminder, still no transaction.');

        $this->actingAs($user)->post('/my/subscriptions/'.$subscription->reference.'/payments', [
            'charge' => $charge->id, 'amount' => '499', 'occurred_at' => '2026-05-16T09:00', 'holding' => 'account:'.$savings->id,
        ])->assertRedirect('/my/subscriptions/'.$subscription->reference);
        $this->assertSame(['paid', '499.00'], [$charge->refresh()->status, (string) $charge->amount_paid]);
        $this->assertSame(['9501.00', '499.00', 1], [$this->balanceOf($savings), $this->totals($user)['expense'], $this->transactionCount($user)]);
        $this->assertSame('2026-06-16', $subscription->refresh()->next_renewal_date->format('Y-m-d'));
        $this->assertSame(1, DB::table('obligation_payments')->where('subscription_charge_id', $charge->id)->count(), 'The charge is linked to one transaction.');

        // A second payment on the same charge is refused (no duplicate processing).
        $this->actingAs($user)->post('/my/subscriptions/'.$subscription->reference.'/payments', [
            'charge' => $charge->id, 'amount' => '499', 'occurred_at' => '2026-05-16T09:00', 'holding' => 'account:'.$savings->id, 'confirm_duplicate' => '1',
        ])->assertSessionHasErrors();
        $this->assertSame(1, $this->transactionCount($user));
    }

    public function test_scenario_b_a_card_payment_counts_once_even_after_the_bill_is_paid(): void
    {
        $user = $this->makeUser();
        $card = $this->creditCard($user);
        $savings = $this->bankAccount($user, '10000.00');
        $subscription = $this->subscription($user, '999', '2026-05-15');
        $charge = $this->openCharge($subscription);

        app(SubscriptionManager::class)->pay($user, $subscription, $charge, ['amount' => '999', 'occurred_at' => '2026-05-15T10:00', 'holding' => 'card:'.$card->id]);
        $this->assertSame(['999.00', '10000.00', '999.00'], [$this->outstandingOf($card), $this->balanceOf($savings), $this->totals($user)['expense']]);

        $this->record($user, 'transfer', '999.00', [$savings, $card], null, '2026-05-25T10:00');
        $this->assertSame(['0.00', '9001.00', '999.00'], [$this->outstandingOf($card), $this->balanceOf($savings), $this->totals($user)['expense']]);
    }

    public function test_scenario_f_a_new_price_only_changes_later_charges(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $subscription = $this->subscription($user, '499', '2026-05-15');
        app(SubscriptionManager::class)->pay($user, $subscription, $this->openCharge($subscription), ['amount' => '499', 'occurred_at' => '2026-05-15T10:00', 'holding' => 'account:'.$savings->id]);
        $paid = Transaction::query()->ownedBy($user)->sole();

        app(SubscriptionManager::class)->update($user, $subscription->refresh(), [
            'name' => 'Fixture Streaming', 'amount' => '599', 'billing_cycle' => 'monthly', 'next_renewal_date' => '2026-06-15', 'category_id' => $subscription->category_id,
        ]);
        $this->travelTo(new \DateTimeImmutable('2026-06-14 06:00:00', new \DateTimeZone('UTC')));
        Artisan::call('pmm:obligations-daily');
        $this->assertSame('599.00', (string) $this->openCharge($subscription)->amount_due);
        $this->assertSame('499.00', (string) $paid->refresh()->amount, 'The earlier payment stays as it was.');
        $this->assertSame('499.00', (string) SubscriptionCharge::query()->where('subscription_id', $subscription->id)->where('status', 'paid')->value('amount_due'));
    }

    public function test_scenario_g_cancelling_keeps_history_and_stops_renewals(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $subscription = $this->subscription($user, '999', '2026-05-15');
        app(SubscriptionManager::class)->pay($user, $subscription, $this->openCharge($subscription), ['amount' => '999', 'occurred_at' => '2026-05-15T10:00', 'holding' => 'account:'.$savings->id]);

        $this->actingAs($user)->post('/my/subscriptions/'.$subscription->reference.'/status/cancel')->assertRedirect();
        $this->assertSame('cancelled', $subscription->refresh()->status);
        $this->travelTo(new \DateTimeImmutable('2026-07-20 06:00:00', new \DateTimeZone('UTC')));
        Artisan::call('pmm:obligations-daily');
        $this->assertSame(1, SubscriptionCharge::query()->where('subscription_id', $subscription->id)->count(), 'No new renewal after cancelling.');
        $this->assertSame(['999.00', '9001.00', 1], [$this->totals($user)['expense'], $this->balanceOf($savings), $this->transactionCount($user)], 'No refund or reversal.');
    }

    public function test_skip_pause_resume_and_month_end_renewals(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $this->travelTo(new \DateTimeImmutable('2027-01-30 06:00:00', new \DateTimeZone('UTC')));
        $subscription = $this->subscription($user, '100', '2027-01-31');
        $charge = $this->openCharge($subscription);
        $this->assertSame('2027-02-27', $charge->period_end->format('Y-m-d'), 'The next cycle starts on 28 Feb.');

        app(SubscriptionManager::class)->skip($user, $subscription, $charge);
        $this->assertSame(['skipped', '2027-02-28', 0], [$charge->refresh()->status, $subscription->refresh()->next_renewal_date->format('Y-m-d'), $this->transactionCount($user)]);

        $this->travelTo(new \DateTimeImmutable('2027-02-27 06:00:00', new \DateTimeZone('UTC')));
        Artisan::call('pmm:obligations-daily');
        $second = $this->openCharge($subscription);
        $this->assertSame(['2027-02-28', '2027-03-30'], [$second->period_start->format('Y-m-d'), $second->period_end->format('Y-m-d')], 'Counted from 31 Jan: the next cycle is 31 Mar.');
        app(SubscriptionManager::class)->pay($user, $subscription, $second, ['amount' => '100', 'occurred_at' => '2027-02-28T10:00', 'holding' => 'account:'.$savings->id]);
        $this->assertSame('2027-03-31', $subscription->refresh()->next_renewal_date->format('Y-m-d'));

        app(SubscriptionManager::class)->changeStatus($user, $subscription, 'pause');
        $this->travelTo(new \DateTimeImmutable('2027-05-01 06:00:00', new \DateTimeZone('UTC')));
        Artisan::call('pmm:obligations-daily');
        $this->assertSame(2, SubscriptionCharge::query()->where('subscription_id', $subscription->id)->count(), 'Paused: nothing opens.');
        app(SubscriptionManager::class)->changeStatus($user, $subscription->refresh(), 'resume', ['next_renewal_date' => '2027-05-02']);
        $this->assertSame('2027-05-02', $this->openCharge($subscription)->period_start->format('Y-m-d'));
    }

    public function test_payments_are_validated_and_survive_the_subscription(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $subscription = $this->subscription($user, '500', '2026-05-15');
        $charge = $this->openCharge($subscription);
        $post = fn (array $data) => $this->actingAs($user)->post('/my/subscriptions/'.$subscription->reference.'/payments', $data + ['charge' => $charge->id, 'occurred_at' => '2026-05-15T10:00', 'holding' => 'account:'.$savings->id]);

        $post(['amount' => '500.01'])->assertSessionHasErrors('amount');
        $post(['amount' => '200'])->assertRedirect();
        $this->assertSame('partially_paid', $charge->refresh()->status);
        $this->assertSame('2026-05-15', $subscription->refresh()->next_renewal_date->format('Y-m-d'), 'Moves on only when paid in full.');
        $post(['amount' => '300', 'confirm_duplicate' => '1'])->assertRedirect();
        $this->assertSame('paid', $charge->refresh()->status);

        // A refund of a subscription payment is an ordinary refund: expense falls in the month it is received.
        $payment = Transaction::query()->ownedBy($user)->where('amount', '300.00')->sole();
        $this->refund($user, $payment, '300.00', null, '2026-06-02T10:00');
        $this->assertSame('500.00', $this->totals($user)['expense']);
        $this->assertSame('-300.00', $this->totals($user, '2026-06-01', '2026-06-30')['expense']);

        // Deleting the subscription keeps its payments as ordinary expenses; editing them becomes possible.
        $this->actingAs($user)->delete('/my/subscriptions/'.$subscription->reference)->assertRedirect();
        $this->assertSame(2, Transaction::query()->ownedBy($user)->where('type', 'expense')->count());
        $this->actingAs($user)->get('/my/transactions/'.$payment->reference.'/edit')->assertOk();
        $this->actingAs($user)->post('/my/subscriptions/'.$subscription->reference.'/restore')->assertRedirect();
        $this->actingAs($user)->get('/my/transactions/'.$payment->reference.'/edit')->assertRedirect();

        $this->expectException(FinanceRuleViolation::class);
        app(TransactionManager::class)->update($user, $payment, ['type' => 'expense', 'status' => 'completed', 'amount' => '1', 'occurred_at' => '2026-05-15T10:00', 'holding' => 'account:'.$savings->id, 'category_id' => $subscription->category_id]);
    }

    public function test_screens_render_and_nobody_else_can_reach_a_subscription(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $subscription = $this->subscription($user, '649', '2026-05-15');
        $this->subscription($user, '1950', '2026-12-01', ['billing_cycle' => 'yearly', 'name' => 'Fixture Storage']);
        $this->actingAs($user)->get('/my/subscriptions')->assertOk()->assertSee($subscription->reference)->assertSee('811.50');
        $this->actingAs($user)->get('/my/subscriptions/'.$subscription->reference)->assertOk()->assertSee('Record payment');
        $this->actingAs($user)->get('/my/subscriptions/create')->assertOk();
        $this->actingAs($user)->get('/my/dashboard')->assertOk()->assertSee('Fixture Streaming');

        $charge = $this->openCharge($subscription);
        foreach ($this->others() as $other) {
            $this->flushSession();
            $this->actingAs($other);
            $this->get('/my/subscriptions/'.$subscription->reference)->assertNotFound();
            $this->post('/my/subscriptions/'.$subscription->reference.'/payments', ['charge' => $charge->id, 'amount' => '1', 'occurred_at' => '2026-05-15T10:00', 'holding' => 'account:'.$savings->id])->assertNotFound();
            $this->post('/my/subscriptions/'.$subscription->reference.'/charges/'.$charge->id.'/skip')->assertNotFound();
            $this->post('/my/subscriptions/'.$subscription->reference.'/status/cancel')->assertNotFound();
            $this->get('/my/dashboard')->assertOk()->assertDontSee('Fixture Streaming');
        }
        $this->assertSame(['active', 'due', 0], [$subscription->refresh()->status, $charge->refresh()->status, $this->transactionCount($user)]);
    }
}
