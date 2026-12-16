<?php

namespace Tests\Feature\Architecture;

use App\Logging\RedactSensitiveContext;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Administration code must never read financial tables or models (A1-14). Administrative screens use only
 * users/roles/permissions, help content and the two administrative views.
 */
class PrivacyBoundaryTest extends TestCase
{
    private const FINANCIAL = ['Account', 'Card', 'Loan', 'Emi', 'EmiInstallment', 'Subscription', 'SubscriptionCharge', 'RecurringRule', 'Transaction', 'TransactionSplit', 'TransactionCorrection', 'ObligationPayment', 'Budget', 'BudgetLine', 'Goal', 'GoalContribution', 'Reconciliation', 'FinancialSnapshot', 'SnapshotRevision', 'WhatIfScenario', 'Note', 'NoteCategory', 'NoteLink', 'Attachment', 'Reminder', 'ReminderDispatch', 'Tag', 'Contact', 'Category', 'Export', 'ActivityLog', 'LoginHistory'];

    public function test_administration_code_does_not_reference_financial_models(): void
    {
        $paths = array_filter([app_path('Http/Controllers/Admin'), app_path('Livewire/Admin'), resource_path('views/admin')], 'is_dir');
        if ($paths === []) {
            $this->markTestSkipped('No administration code yet; the check activates when it is added.');
        }

        foreach ((new Finder)->files()->in($paths) as $file) {
            $source = $file->getContents();
            foreach (self::FINANCIAL as $model) {
                $this->assertStringNotContainsString("App\\Models\\{$model};", $source, $file->getRelativePathname());
            }
            $this->assertDoesNotMatchRegularExpression('/DB::table\(\s*[\'"](activity_logs|login_histories|transactions|accounts)/', $source, $file->getRelativePathname());
        }
    }

    public function test_technical_logs_redact_sensitive_values(): void
    {
        foreach (array_keys(config('logging.channels')) as $channel) {
            $this->assertContains(RedactSensitiveContext::class, (array) config("logging.channels.{$channel}.tap"), $channel);
        }
    }
}
