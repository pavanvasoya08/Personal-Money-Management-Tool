<?php

namespace App\Services\Finance;

use App\Models\Contact;
use App\Models\User;
use App\Services\References\ReferenceAllocator;
use Illuminate\Support\Facades\DB;

/**
 * Payees and payers (CON): people and organisations a user pays or receives money from. A contact in the
 * Recycle Bin still shows on the transactions that name it; it cannot be deleted permanently while any
 * transaction does.
 */
final class ContactManager
{
    use Masters;

    public const TYPES = ['person' => 'Person', 'organization' => 'Organisation'];

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
    ) {}

    public function create(User $owner, array $data): Contact
    {
        return DB::transaction(function () use ($owner, $data): Contact {
            $contact = Contact::newForOwner($owner, $this->attributes($data));
            $contact->reference = $this->references->next($owner, 'CON');
            $contact->created_by = $owner->getKey();
            $contact->save();
            $this->history->record($owner, 'contacts.created', 'contacts', 'Payee or payer added', $contact);

            return $contact;
        });
    }

    public function update(User $actor, Contact $contact, array $data): Contact
    {
        return DB::transaction(function () use ($actor, $contact, $data): Contact {
            $attributes = $this->attributes($data);
            $changed = $this->changedFields($contact->only(array_keys($attributes)), $attributes);
            $contact->fill($attributes);
            $contact->updated_by = $actor->getKey();
            $contact->save();
            if ($changed !== []) {
                $this->history->record($actor, 'contacts.updated', 'contacts', 'Payee or payer updated', $contact, $changed);
            }

            return $contact;
        });
    }

    public function delete(User $actor, Contact $contact): void
    {
        // Only records that cannot work without the contact block the move (loans, EMIs, subscriptions…);
        // transactions keep showing a contact that is in the Recycle Bin.
        $this->lifecycle->softDelete($actor, $contact, 'contacts', 'this payee or payer', 'Remove it from those records first.', ignoreUses: ['transactions']);
    }

    public function restore(User $actor, Contact $contact): void
    {
        $this->lifecycle->restore($actor, $contact, 'contacts', 'this payee or payer');
    }

    public function forceDelete(User $actor, Contact $contact): void
    {
        $this->lifecycle->forceDelete($actor, $contact, 'contacts', 'this payee or payer');
    }

    private function attributes(array $data): array
    {
        $email = self::blankToNull($data['email'] ?? null);

        return [
            'name' => trim((string) $data['name']),
            'contact_type' => array_key_exists((string) ($data['contact_type'] ?? ''), self::TYPES) ? $data['contact_type'] : 'person',
            'phone' => self::blankToNull($data['phone'] ?? null),
            'email' => $email === null ? null : strtolower($email),
            'notes' => self::blankToNull($data['notes'] ?? null),
        ];
    }
}
