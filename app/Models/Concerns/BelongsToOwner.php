<?php

namespace App\Models\Concerns;

use App\Exceptions\OwnershipViolation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Financial ownership foundation for every owner-scoped model.
 *
 * - user_id is never mass assignable and never taken from a request: create records with
 *   Model::newForOwner($owner, $attributes), where $owner is the authenticated user resolved on the server.
 * - A record must have an owner when it is created, and its owner can never change.
 * - Queries name their owner explicitly: Model::query()->ownedBy($user). No role, user type or
 *   administrative grant widens this; there is no "view any" path.
 * - Owned relations add the owner condition when a single record loads them. For eager loading the
 *   composite foreign keys (<entity>_id, user_id) in the database already guarantee that every related row
 *   has the same owner, so a relation can never reach another user's record.
 *
 * Read privacy is enforced by the application (owner scopes and Policies), not by foreign keys alone.
 */
trait BelongsToOwner
{
    public static function bootBelongsToOwner(): void
    {
        static::creating(function (Model $model): void {
            if (blank($model->getAttribute('user_id'))) {
                throw OwnershipViolation::missingOwner($model::class);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('user_id')) {
                throw OwnershipViolation::ownerChange($model::class);
            }
        });
    }

    /** A new, unsaved record that belongs to the given owner. */
    public static function newForOwner(User|string $owner, array $attributes = []): static
    {
        $model = new static($attributes);
        $model->setAttribute('user_id', static::ownerKeyOf($owner));

        return $model;
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Restrict a query to one owner's records. */
    public function scopeOwnedBy(Builder $query, User|string $owner): Builder
    {
        return $query->where($this->qualifyColumn('user_id'), static::ownerKeyOf($owner));
    }

    public function isOwnedBy(User|string|null $user): bool
    {
        if ($user === null || blank($this->getAttribute('user_id'))) {
            return false;
        }

        return strcasecmp((string) $this->getAttribute('user_id'), static::ownerKeyOf($user)) === 0;
    }

    protected static function ownerKeyOf(User|string $owner): string
    {
        $key = $owner instanceof User ? (string) $owner->getKey() : $owner;

        if ($key === '') {
            throw OwnershipViolation::missingOwner(static::class);
        }

        return $key;
    }

    /**
     * belongsTo for an owner-scoped parent linked by a composite foreign key (<column>, user_id).
     * Pass __FUNCTION__ as $relation so Eloquent keeps the correct relation name.
     */
    protected function ownedBelongsTo(string $related, string $foreignKey, string $relation): BelongsTo
    {
        $query = $this->belongsTo($related, $foreignKey, 'id', $relation);

        if (filled($this->getAttribute('user_id'))) {
            $query->where($query->getRelated()->qualifyColumn('user_id'), $this->getAttribute('user_id'));
        }

        return $query;
    }

    /** hasMany for owner-scoped children linked by a composite foreign key (<column>, user_id). */
    protected function ownedHasMany(string $related, string $foreignKey): HasMany
    {
        $query = $this->hasMany($related, $foreignKey);

        if (filled($this->getAttribute('user_id'))) {
            $query->where($query->getRelated()->qualifyColumn('user_id'), $this->getAttribute('user_id'));
        }

        return $query;
    }
}
