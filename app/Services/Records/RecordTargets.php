<?php

namespace App\Services\Records;

use App\Models\Account;
use App\Models\Card;
use App\Models\Emi;
use App\Models\Goal;
use App\Models\Loan;
use App\Models\Note;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The records a note can link to (Schema `note_links`) and a file can be attached to (Schema `attachments`),
 * found by type and display reference. A target is resolved only through ->ownedBy(the signed-in user) and must
 * be viewable by them (module permission), so a browser-supplied type or reference can never reach another
 * user's record.
 */
final class RecordTargets
{
    /** type => [model, label, show route] */
    public const TYPES = [
        'transaction' => [Transaction::class, 'Transaction', 'workspace.transactions.show'],
        'account' => [Account::class, 'Account', 'workspace.accounts.show'],
        'card' => [Card::class, 'Card', 'workspace.cards.show'],
        'goal' => [Goal::class, 'Goal', 'workspace.goals.show'],
        'loan' => [Loan::class, 'Lending or borrowing', 'workspace.loans.show'],
        'emi' => [Emi::class, 'EMI plan', 'workspace.emi.show'],
        'subscription' => [Subscription::class, 'Subscription', 'workspace.subscriptions.show'],
        'note' => [Note::class, 'Note', 'workspace.notes.show'],
    ];

    /** Schema: note_links.linkable_type */
    public const NOTE_LINKS = ['transaction', 'goal', 'loan', 'emi', 'account'];

    /** Schema: attachments.attachable_type */
    public const ATTACHABLE = ['transaction', 'loan', 'emi', 'subscription', 'note', 'account', 'card', 'goal'];

    /** "transaction:TXN-000012" → the user's own, non-deleted record they may view, or null. @param  list<string>  $allowed */
    public function resolve(User $user, ?string $key, array $allowed): ?Model
    {
        if (! is_string($key) || preg_match('/^([a-z]+):([A-Za-z]{3}-[0-9]{1,12})$/', trim($key), $m) !== 1 || ! in_array($m[1], $allowed, true)) {
            return null;
        }
        [$model] = self::TYPES[$m[1]];
        $record = $model::query()->ownedBy($user)->where('reference', strtoupper($m[2]))->first();

        return $record !== null && Gate::forUser($user)->allows('view', $record) ? $record : null;
    }

    public static function typeOf(Model $record): string
    {
        foreach (self::TYPES as $type => [$model]) {
            if ($record instanceof $model) {
                return $type;
            }
        }

        return $record->getTable();
    }

    /** A short display name for a record row of $type. */
    public static function name(string $type, object $row): string
    {
        return match ($type) {
            'transaction' => trim(($row->description ?? '') !== '' ? (string) $row->description : 'Transaction'),
            'loan' => ($row->direction ?? '') === 'lent' ? 'Money lent' : 'Money borrowed',
            'note' => (string) ($row->title ?? 'Note'),
            default => (string) ($row->name ?? self::TYPES[$type][1] ?? 'Record'),
        };
    }

    /**
     * Display details of the targets, keyed "type:id": label, reference, name, url (null when not viewable or in the
     * Recycle Bin) and whether it is in the Recycle Bin. Reads only the owner's rows.
     *
     * @param  iterable<array{0: string, 1: string}>  $pairs  [type, id]
     * @return array<string, array{type: string, label: string, reference: string, name: string, url: ?string, deleted: bool}>
     */
    public function describe(User $user, iterable $pairs): array
    {
        $byType = [];
        foreach ($pairs as [$type, $id]) {
            if (isset(self::TYPES[$type])) {
                $byType[$type][] = $id;
            }
        }
        $out = [];
        foreach ($byType as $type => $ids) {
            [$model, $label, $route] = self::TYPES[$type];
            $table = (new $model)->getTable();
            $columns = ['id', 'reference', 'deleted_at', ...match ($type) {
                'transaction' => ['description'], 'loan' => ['direction'], 'note' => ['title'], default => ['name'],
            }];
            $module = ['transaction' => 'transactions', 'account' => 'accounts', 'card' => 'cards', 'goal' => 'goals', 'loan' => 'loans', 'emi' => 'emi', 'subscription' => 'subscriptions', 'note' => 'notes'][$type];
            $canView = Gate::forUser($user)->allows($module.'.view');
            foreach (DB::table($table)->where('user_id', $user->getKey())->whereIn('id', array_unique($ids))->get($columns) as $row) {
                $out[$type.':'.$row->id] = [
                    'type' => $type, 'label' => $label, 'reference' => (string) $row->reference, 'name' => self::name($type, $row),
                    'url' => $canView && $row->deleted_at === null ? route($route, $row->reference) : null, 'deleted' => $row->deleted_at !== null,
                ];
            }
        }

        return $out;
    }
}
