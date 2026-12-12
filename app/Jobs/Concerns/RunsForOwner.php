<?php

namespace App\Jobs\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ownership context for background jobs (snapshots, exports, reminders — later phases). A job runs for
 * exactly one owner, carries only that owner's ID (never financial values), and reads and writes only that
 * owner's rows. Jobs started by the Super Admin or an Admin never return data to the starter.
 */
trait RunsForOwner
{
    public string $ownerId;

    protected function forOwner(User|string $owner): static
    {
        $this->ownerId = $owner instanceof User ? (string) $owner->getKey() : $owner;

        return $this;
    }

    protected function owner(): User
    {
        return User::query()->findOrFail($this->ownerId);
    }

    /**
     * @param  class-string<Model>  $model
     */
    protected function ownerQuery(string $model): Builder
    {
        return $this->owner()->owned($model);
    }
}
