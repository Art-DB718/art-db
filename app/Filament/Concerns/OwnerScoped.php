<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Tenant-scoping for Filament resources whose model carries
 * owner_user_id. Everyone sees only rows they own; admins also see
 * ownerless rows and accounts with support access on (OwnerAccess). Soft-deleted rows are included so the Trashed
 * filter works.
 *
 * Usage: `use OwnerScoped;` in the Resource class. The trait
 * replaces the default `getEloquentQuery()`. If a resource needs
 * extra joins or custom logic, override and call `scopeToOwner()`
 * on the result instead.
 */
trait OwnerScoped
{
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);

        return self::scopeToOwner($query);
    }

    protected static function scopeToOwner(Builder $query): Builder
    {
        return \App\Support\OwnerAccess::apply($query, auth()->user(), $query->qualifyColumn('owner_user_id'));
    }
}
