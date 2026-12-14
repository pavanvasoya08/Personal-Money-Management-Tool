<?php

namespace Tests\Feature\Obligations;

use App\Models\Contact;
use App\Models\User;
use App\Services\Finance\ContactManager;
use App\Services\Finance\PeriodTotals;
use Illuminate\Support\Facades\DB;

/** Shared helpers for the Phase 9 tests (fictional fixtures only). */
trait ObligationTestHelpers
{
    protected function contact(User $owner, string $name = 'Fixture Friend'): Contact
    {
        return app(ContactManager::class)->create($owner, ['name' => $name, 'contact_type' => 'person']);
    }

    /** @return array{income: string, expense: string, gross_expense: string, refunds: string, net: string, pending: int} */
    protected function totals(User $owner, string $from = '2026-05-01', string $to = '2026-05-31'): array
    {
        return app(PeriodTotals::class)->forPeriod($owner, $from, $to);
    }

    protected function transactionCount(User $owner): int
    {
        return DB::table('transactions')->where('user_id', $owner->id)->whereNull('deleted_at')->count();
    }

    /** One user of each account type other than the owner (the single Super Admin is reused if one exists). @return array<string, User> */
    protected function others(): array
    {
        return [
            'regular' => $this->makeUser(),
            'admin' => $this->makeUser('admin'),
            'super_admin' => User::query()->where('user_type', 'super_admin')->first() ?? $this->makeUser('super_admin'),
        ];
    }
}
