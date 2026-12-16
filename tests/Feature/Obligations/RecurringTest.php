<?php

namespace Tests\Feature\Obligations;

use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Notifications\Obligations\PaymentReminderEmail;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Obligations\RecurringManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Recurring transactions and the mandatory manual confirmation (Financial Calculation Rules, Recurring
 * transactions; Phase 9 scenarios C, D, E and H). A schedule, the daily job and reminders never create a
 * transaction; only the user's confirmation does, once per occurrence.
 */
class RecurringTest extends DatabaseTestCase
{
    use FinanceFixtures, ObligationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new \DateTimeImmutable('2026-05-15 06:00:00', new \DateTimeZone('UTC')));
        Notification::fake();
    }

    private function rule($user, string $type, string $amount, $holding, array $extra = []): RecurringRule
    {
        $data = $extra + ['name' => 'Fixture '.ucfirst($type), 'txn_type' => $type, 'amount' => $amount, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-05-16'];
        if ($type === 'transfer') {
            $data += ['from' => $this->holdingKey($holding[0]), 'to' => $this->holdingKey($holding[1])];
        } else {
            $data += ['holding' => $this->holdingKey($holding), 'category_id' => $this->category($user, $type, 'Fixture '.$type.' '.uniqid())->id];
        }

        return app(RecurringManager::class)->create($user, $data);
    }

    private function confirm($user, RecurringRule $rule, RecurringOccurrence $occurrence, array $data = [])
    {
        $holding = $rule->source_card_id ? 'card:'.$rule->source_card_id : 'account:'.$rule->source_account_id;

        return $this->actingAs($user)->post('/my/recurring/'.$rule->reference.'/occurrences/'.$occurrence->id.'/confirm', $data + [
            'amount' => (string) $rule->amount, 'occurred_at' => $occurrence->due_date->format('Y-m-d').'T10:00',
            'holding' => $rule->txn_type === 'transfer' ? null : $holding, 'category_id' => $rule->category_id,
            'from' => $rule->txn_type === 'transfer' ? 'account:'.$rule->source_account_id : null,
            'to' => $rule->txn_type === 'transfer' ? ($rule->destination_card_id ? 'card:'.$rule->destination_card_id : 'account:'.$rule->destination_account_id) : null,
        ]);
    }

    public function test_scenarios_c_and_h_salary_counts_only_after_confirmation(): void
    {
        $user = $this->makeUser();
        $salaryAccount = $this->bankAccount($user, '1000.00');
        $rule = $this->rule($user, 'income', '50000', $salaryAccount);

        foreach (range(1, 3) as $run) {
            Artisan::call('pmm:obligations-daily');
        }
        $occurrence = RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->sole();
        $this->assertSame(['2026-05-16', 'pending_confirmation'], [$occurrence->due_date->format('Y-m-d'), $occurrence->status]);
        $this->assertSame([0, '1000.00', '0.00'], [$this->transactionCount($user), $this->balanceOf($salaryAccount), $this->totals($user)['income']], 'Expected salary is not income.');
        $this->assertSame('2026-06-16', $rule->refresh()->next_due_date->format('Y-m-d'));

        // Reading the reminder (dismissing it) changes nothing either.
        $this->travelTo(new \DateTimeImmutable('2026-05-16 06:00:00', new \DateTimeZone('UTC')));
        Artisan::call('pmm:obligations-daily');
        Notification::assertSentTo($user, PaymentReminderEmail::class);
        $this->actingAs($user)->post('/notifications/read')->assertRedirect();
        $this->assertSame(0, $this->transactionCount($user));

        $this->confirm($user, $rule, $occurrence, ['occurred_at' => '2026-05-16T09:15'])->assertRedirect('/my/recurring/'.$rule->reference);
        $this->assertSame(['51000.00', '50000.00', 'posted'], [$this->balanceOf($salaryAccount), $this->totals($user)['income'], $occurrence->refresh()->status]);
        $transaction = Transaction::query()->ownedBy($user)->sole();
        $this->assertSame($occurrence->id, $transaction->recurring_occurrence_id);
    }

    public function test_scenarios_d_and_e_the_actual_amount_counts_and_only_once(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $rule = $this->rule($user, 'expense', '2000', $savings);
        $occurrence = RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->sole();

        $this->confirm($user, $rule, $occurrence, ['amount' => '2,350'])->assertRedirect();
        $this->assertSame(['7650.00', '2350.00'], [$this->balanceOf($savings), $this->totals($user)['expense']]);
        $this->assertSame('2000.00', (string) $rule->refresh()->amount, 'The expected amount stays as it was.');

        $this->confirm($user, $rule, $occurrence, ['confirm_duplicate' => '1'])->assertSessionHasErrors();
        try {
            app(RecurringManager::class)->confirm($user, $rule, $occurrence, ['amount' => '2350', 'occurred_at' => '2026-05-16T10:00', 'holding' => 'account:'.$savings->id, 'category_id' => $rule->category_id, 'confirm_duplicate' => true]);
            $this->fail('An occurrence can be confirmed only once.');
        } catch (FinanceRuleViolation) {
        }
        $this->assertSame([1, '2350.00', '7650.00'], [$this->transactionCount($user), $this->totals($user)['expense'], $this->balanceOf($savings)]);

        // A failed confirmation (a closed account) changes nothing and leaves the occurrence waiting.
        $this->travelTo(new \DateTimeImmutable('2026-06-14 06:00:00', new \DateTimeZone('UTC')));
        Artisan::call('pmm:obligations-daily');
        $june = RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->where('status', 'pending_confirmation')->sole();
        DB::table('accounts')->where('id', $savings->id)->update(['status' => 'closed']);
        $this->confirm($user, $rule, $june)->assertSessionHasErrors();
        $this->assertSame(['pending_confirmation', 1, '7650.00'], [$june->refresh()->status, $this->transactionCount($user), $this->balanceOf($savings)]);
    }

    public function test_skip_pause_resume_end_and_edits(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $rule = $this->rule($user, 'expense', '800', $savings, ['start_date' => '2026-01-31']);
        // From 31 Jan, dates up to the lead time are produced: 31 Jan, 28 Feb, 31 Mar, 30 Apr (each once).
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30'], RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->orderBy('due_date')->get()->map(fn ($o) => $o->due_date->format('Y-m-d'))->all());
        $this->assertSame('2026-05-31', $rule->refresh()->next_due_date->format('Y-m-d'));

        $first = RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->orderBy('due_date')->first();
        $this->actingAs($user)->post('/my/recurring/'.$rule->reference.'/occurrences/'.$first->id.'/skip')->assertRedirect();
        $this->assertSame(['skipped', 0], [$first->refresh()->status, $this->transactionCount($user)]);

        $this->actingAs($user)->post('/my/recurring/'.$rule->reference.'/status/pause')->assertRedirect();
        $this->travelTo(new \DateTimeImmutable('2026-08-10 06:00:00', new \DateTimeZone('UTC')));
        Artisan::call('pmm:obligations-daily');
        $this->assertSame(4, RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->count(), 'Paused: nothing new.');
        $this->actingAs($user)->post('/my/recurring/'.$rule->reference.'/status/resume')->assertRedirect();
        $this->assertSame('2026-08-31', $rule->refresh()->next_due_date->format('Y-m-d'), 'Resumed from the next date on or after today; the paused months are not caught up.');

        // An edit changes only what is not confirmed yet.
        $april = RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->where('due_date', '2026-04-30')->sole();
        $this->confirm($user, $rule, $april, ['occurred_at' => '2026-08-10T09:00'])->assertRedirect();
        $this->actingAs($user)->put('/my/recurring/'.$rule->reference, ['name' => 'Fixture Expense', 'amount' => '950', 'holding' => 'account:'.$savings->id, 'category_id' => $rule->category_id,
            'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-01-31'])->assertRedirect();
        $this->assertSame(['950.00', '800.00'], [(string) $rule->refresh()->amount, (string) Transaction::query()->ownedBy($user)->sole()->amount]);

        $this->actingAs($user)->post('/my/recurring/'.$rule->reference.'/status/end')->assertRedirect();
        $this->travelTo(new \DateTimeImmutable('2026-12-10 06:00:00', new \DateTimeZone('UTC')));
        Artisan::call('pmm:obligations-daily');
        $this->assertSame(['ended', null], [$rule->refresh()->status, $rule->next_due_date]);
        $this->assertSame(4, RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->count());
    }

    public function test_a_recurring_transfer_is_never_income_or_expense(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $wallet = $this->cash($user);
        $rule = $this->rule($user, 'transfer', '1500', [$savings, $wallet]);
        $occurrence = RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->sole();
        $this->confirm($user, $rule, $occurrence)->assertRedirect();
        $this->assertSame(['8500.00', '1500.00', '0.00', '0.00'], [$this->balanceOf($savings), $this->balanceOf($wallet), $this->totals($user)['income'], $this->totals($user)['expense']]);
    }

    public function test_deleting_a_rule_keeps_its_transactions_and_nobody_else_can_reach_it(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $rule = $this->rule($user, 'expense', '1500', $savings);
        $occurrence = RecurringOccurrence::query()->where('recurring_rule_id', $rule->id)->sole();

        $this->actingAs($user)->get('/my/recurring')->assertOk()->assertSee($rule->reference)->assertSee('Waiting for you');
        $this->actingAs($user)->get('/my/recurring/'.$rule->reference)->assertOk();
        $this->actingAs($user)->get('/my/recurring/'.$rule->reference.'/occurrences/'.$occurrence->id.'/confirm')->assertOk()->assertSee('Confirm and record');
        $this->actingAs($user)->get('/my/recurring/create?type=income')->assertOk();

        foreach ($this->others() as $other) {
            $this->flushSession();
            $this->actingAs($other);
            $this->get('/my/recurring/'.$rule->reference)->assertNotFound();
            $this->get('/my/recurring/'.$rule->reference.'/occurrences/'.$occurrence->id.'/confirm')->assertNotFound();
            $this->post('/my/recurring/'.$rule->reference.'/occurrences/'.$occurrence->id.'/confirm', ['amount' => '1', 'occurred_at' => '2026-05-16T10:00'])->assertNotFound();
            $this->post('/my/recurring/'.$rule->reference.'/occurrences/'.$occurrence->id.'/skip')->assertNotFound();
            $this->get('/my/recurring')->assertOk()->assertDontSee($rule->reference);
        }
        $this->assertSame('pending_confirmation', $occurrence->refresh()->status);

        $this->confirm($user, $rule, $occurrence)->assertRedirect();
        $this->actingAs($user)->delete('/my/recurring/'.$rule->reference)->assertRedirect();
        $this->assertSame(1, $this->transactionCount($user));
        $this->actingAs($user)->delete('/my/recurring/'.$rule->reference.'/permanent')->assertRedirect();
        $this->assertDatabaseMissing('recurring_rules', ['id' => $rule->id]);
        $this->assertNull(Transaction::query()->ownedBy($user)->sole()->recurring_occurrence_id);
        $this->assertSame('8500.00', $this->balanceOf($savings));
    }
}
