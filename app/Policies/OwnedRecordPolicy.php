<?php

namespace App\Policies;

use App\Models\User;
use App\Services\Authorization\PermissionService;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for the Policies of owner-scoped financial records (later phases). Every ability needs BOTH the
 * module permission key and ownership of the record; neither user type nor administrative grants can
 * replace ownership, so a Super Admin or Admin is treated exactly like any other user on someone else's
 * record. Controllers should answer a failed ownership check with 404 (the record does not exist for this
 * user), which is the default when records are first loaded with ->ownedBy($user).
 */
abstract class OwnedRecordPolicy
{
    /** The permission module key, e.g. 'transactions'. */
    abstract protected function module(): string;

    public function __construct(protected PermissionService $permissions) {}

    public function viewAny(User $user): bool
    {
        return $this->permissions->allows($user, $this->module().'.view');
    }

    public function create(User $user): bool
    {
        return $this->permissions->allows($user, $this->module().'.create');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->ownsAndMay($user, $record, 'view');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->ownsAndMay($user, $record, 'edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->ownsAndMay($user, $record, 'delete');
    }

    public function restore(User $user, Model $record): bool
    {
        return $this->ownsAndMay($user, $record, 'restore');
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return $this->ownsAndMay($user, $record, 'perm_delete');
    }

    protected function ownsAndMay(User $user, Model $record, string $action): bool
    {
        return method_exists($record, 'isOwnedBy')
            && $record->isOwnedBy($user)
            && $this->permissions->allows($user, $this->module().'.'.$action);
    }
}
