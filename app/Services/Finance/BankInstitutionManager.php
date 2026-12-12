<?php

namespace App\Services\Finance;

use App\Models\BankInstitution;
use App\Models\User;
use App\Services\References\ReferenceAllocator;
use Illuminate\Support\Facades\DB;

/** Bank institutions (BNK): the banks a user's bank accounts and cards belong to. Owner-only. */
final class BankInstitutionManager
{
    use Masters;

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
    ) {}

    /** @param  array<string, mixed>  $data  validated name, branch, ifsc_code, notes */
    public function create(User $owner, array $data): BankInstitution
    {
        return DB::transaction(function () use ($owner, $data): BankInstitution {
            $attributes = $this->attributes($data);
            $this->assertUniqueName($owner, $attributes['name']);
            $bank = BankInstitution::newForOwner($owner, $attributes);
            $bank->reference = $this->references->next($owner, 'BNK');
            $bank->created_by = $owner->getKey();
            $bank->save();
            $this->history->record($owner, 'bank_institutions.created', 'accounts', 'Bank institution added', $bank);

            return $bank;
        });
    }

    public function update(User $actor, BankInstitution $bank, array $data): BankInstitution
    {
        return DB::transaction(function () use ($actor, $bank, $data): BankInstitution {
            $attributes = $this->attributes($data);
            $this->assertUniqueName($actor, $attributes['name'], (string) $bank->getKey());
            $changed = $this->changedFields($bank->only(array_keys($attributes)), $attributes);
            $bank->fill($attributes);
            $bank->updated_by = $actor->getKey();
            $bank->save();
            if ($changed !== []) {
                $this->history->record($actor, 'bank_institutions.updated', 'accounts', 'Bank institution updated', $bank, $changed);
            }

            return $bank;
        });
    }

    public function delete(User $actor, BankInstitution $bank): void
    {
        $this->lifecycle->softDelete($actor, $bank, 'accounts', 'this bank', 'Move or delete those accounts and cards first.');
    }

    public function restore(User $actor, BankInstitution $bank): void
    {
        $this->lifecycle->restore($actor, $bank, 'accounts', 'this bank', function () use ($actor, $bank): void {
            $this->assertUniqueName($actor, (string) $bank->name, (string) $bank->getKey());
        });
    }

    public function forceDelete(User $actor, BankInstitution $bank): void
    {
        $this->lifecycle->forceDelete($actor, $bank, 'accounts', 'this bank');
    }

    private function attributes(array $data): array
    {
        $ifsc = self::blankToNull($data['ifsc_code'] ?? null);

        return [
            'name' => trim((string) $data['name']),
            'branch' => self::blankToNull($data['branch'] ?? null),
            'ifsc_code' => $ifsc === null ? null : strtoupper($ifsc),
            'notes' => self::blankToNull($data['notes'] ?? null),
        ];
    }

    /** Names are unique per user among non-deleted banks (Schema, bank_institutions). */
    private function assertUniqueName(User $owner, string $name, ?string $exceptId = null): void
    {
        $taken = BankInstitution::query()->ownedBy($owner)->where('name', $name)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
        if ($taken) {
            throw new FinanceRuleViolation('You already have a bank with this name.', 'name');
        }
    }
}
