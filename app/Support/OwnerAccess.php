<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one rule for who may read an owner's private records.
 *
 *  - Everyone sees their own records.
 *  - A platform admin additionally sees records nobody owns (platform /
 *    legacy rows) and the records of accounts that have switched on
 *    support access (users.support_access_until in the future).
 *  - Nobody else sees anything.
 *
 * Admins therefore cannot open another account's database unless that
 * account's owner has granted time-limited support access.
 */
class OwnerAccess
{
    /** @var array<int,int>|null ids of accounts with support access currently on */
    protected static ?array $granted = null;

    /** Accounts that currently allow support access. Cached for the request. */
    public static function grantedOwnerIds(): array
    {
        return static::$granted ??= User::query()
            ->where('support_access_until', '>', now())
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public static function flush(): void
    {
        static::$granted = null;
    }

    /** May this user read records owned by $ownerId? */
    public static function can(?User $user, ?int $ownerId): bool
    {
        if (! $user) {
            return false;
        }
        if ($ownerId !== null && (int) $ownerId === (int) $user->id) {
            return true;
        }
        if (! $user->isAdmin()) {
            return false;
        }

        return $ownerId === null || in_array((int) $ownerId, static::grantedOwnerIds(), true);
    }

    /** Is $user an admin looking at somebody else's records (via a grant)? */
    public static function isSupportView(?User $user, ?int $ownerId): bool
    {
        return $user && $user->isAdmin() && $ownerId !== null && (int) $ownerId !== (int) $user->id;
    }

    /**
     * Limit a query to the records $user may read. $column is the owner
     * column (qualify it when the query joins other tables).
     */
    public static function apply(Builder $query, ?User $user, string $column = 'owner_user_id'): Builder
    {
        if (! $user) {
            return $query;
        }

        if (! $user->isAdmin()) {
            return $query->where($column, $user->id);
        }

        $granted = static::grantedOwnerIds();

        return $query->where(function ($q) use ($column, $user, $granted) {
            $q->where($column, $user->id)->orWhereNull($column);
            if ($granted) {
                $q->orWhereIn($column, $granted);
            }
        });
    }
}
