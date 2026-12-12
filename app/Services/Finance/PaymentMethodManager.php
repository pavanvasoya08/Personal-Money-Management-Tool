<?php

namespace App\Services\Finance;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Logging\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The system list of payment methods (admin.payment_methods.manage): add, rename, reorder, activate and
 * deactivate. A method that any transaction or recurring rule uses is never deleted — deactivate it to
 * hide it from new entries. Every change is audited without financial data.
 */
final class PaymentMethodManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function create(User $actor, string $name): PaymentMethod
    {
        return DB::transaction(function () use ($actor, $name): PaymentMethod {
            $name = trim($name);
            $this->assertUniqueName($name);
            $base = Str::limit(Str::slug($name, '_'), 24, '') ?: 'method';
            $code = $base;
            for ($i = 2; PaymentMethod::query()->where('code', $code)->exists(); $i++) {
                $code = $base.'_'.$i;
            }
            $method = new PaymentMethod;
            $method->forceFill([
                'id' => (string) Str::ulid(), 'code' => $code, 'name' => $name, 'is_active' => true,
                'sort_order' => ((int) PaymentMethod::query()->max('sort_order')) + 10,
            ])->save();
            $this->audit->log('payment_method.created', $actor, module: 'payment_methods', metadata: ['method' => $code], recordType: 'payment_method', recordReference: $code);

            return $method;
        });
    }

    public function update(User $actor, PaymentMethod $method, string $name, int $sortOrder, bool $active): void
    {
        DB::transaction(function () use ($actor, $method, $name, $sortOrder, $active): void {
            $name = trim($name);
            $this->assertUniqueName($name, (string) $method->getKey());
            $changed = array_keys(array_filter([
                'name' => $method->name !== $name, 'sort_order' => $method->sort_order !== $sortOrder, 'is_active' => $method->is_active !== $active,
            ]));
            if ($changed === []) {
                return;
            }
            $method->forceFill(['name' => $name, 'sort_order' => $sortOrder, 'is_active' => $active])->save();
            $event = $changed === ['is_active'] ? ($active ? 'payment_method.activated' : 'payment_method.deactivated') : 'payment_method.updated';
            $this->audit->log($event, $actor, module: 'payment_methods', metadata: ['method' => $method->code, 'fields' => $changed], recordType: 'payment_method', recordReference: $method->code);
        });
    }

    /**
     * Ids of the methods any record uses — a yes/no per method for the admin screen, never a count, an amount
     * or whose records they are (A1-01). The only financial-table read on behalf of administration.
     *
     * @return list<string>
     */
    public function inUse(): array
    {
        return DB::table('transactions')->whereNotNull('payment_method_id')->distinct()->pluck('payment_method_id')
            ->merge(DB::table('recurring_rules')->whereNotNull('payment_method_id')->distinct()->pluck('payment_method_id'))
            ->unique()->values()->all();
    }

    public function delete(User $actor, PaymentMethod $method): void
    {
        DB::transaction(function () use ($actor, $method): void {
            // Counted across all users on purpose: only whether it is used, never by whom or how much.
            $used = DB::table('transactions')->where('payment_method_id', $method->getKey())->exists()
                || DB::table('recurring_rules')->where('payment_method_id', $method->getKey())->exists();
            if ($used) {
                throw new FinanceRuleViolation('This payment method is in use, so it cannot be deleted. Deactivate it instead.');
            }
            $code = $method->code;
            $method->delete();
            $this->audit->log('payment_method.deleted', $actor, module: 'payment_methods', metadata: ['method' => $code], recordType: 'payment_method', recordReference: $code);
        });
    }

    private function assertUniqueName(string $name, ?string $exceptId = null): void
    {
        if (PaymentMethod::query()->where('name', $name)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists()) {
            throw new FinanceRuleViolation('A payment method with this name already exists.', 'name');
        }
    }
}
