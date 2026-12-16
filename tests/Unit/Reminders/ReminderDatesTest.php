<?php

namespace Tests\Unit\Reminders;

use App\Services\Reminders\ReminderEngine;
use PHPUnit\Framework\TestCase;

/** Credit card bill dates for reminders (FCR: the reminder stops on a payment on or after the cycle's statement day). */
class ReminderDatesTest extends TestCase
{
    public function test_the_next_due_date_uses_the_months_last_day_when_it_is_short(): void
    {
        $this->assertSame('2027-01-10', ReminderEngine::nextDueDate('2026-12-16', 10));
        $this->assertSame('2026-12-16', ReminderEngine::nextDueDate('2026-12-16', 16), 'Due today counts.');
        $this->assertSame('2027-02-28', ReminderEngine::nextDueDate('2027-02-15', 31));
        $this->assertSame('2027-03-31', ReminderEngine::nextDueDate('2027-03-01', 31));
        $this->assertSame('2028-02-29', ReminderEngine::nextDueDate('2028-02-01', 30), 'Leap year.');
    }

    public function test_the_statement_date_is_the_last_statement_day_before_the_due_date(): void
    {
        $this->assertSame('2026-12-25', ReminderEngine::statementDate('2027-01-10', 25));
        $this->assertSame('2027-01-05', ReminderEngine::statementDate('2027-01-10', 5));
        $this->assertSame('2027-02-28', ReminderEngine::statementDate('2027-03-10', 31));
        $this->assertSame('2027-02-11', ReminderEngine::statementDate('2027-03-10', null), 'No statement day: the day after the previous due date.');
    }

    public function test_reminder_kind_comes_from_its_source_column(): void
    {
        $this->assertSame('custom', ReminderEngine::kind((object) []));
        $this->assertSame('card', ReminderEngine::kind((object) ['card_id' => 'x']));
        $this->assertSame('emi', ReminderEngine::kind((object) ['emi_installment_id' => 'x', 'loan_id' => null]));
    }
}
