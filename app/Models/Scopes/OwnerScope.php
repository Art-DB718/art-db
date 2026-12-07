<?php

namespace App\Models\Scopes;

use App\Support\OwnerAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Keeps strictly private models (contacts, sales, private rooms, ...)
 * inside their owner's workspace everywhere in the admin panel —
 * including dropdowns, relation pickers and ad-hoc queries that forget
 * to filter by owner.
 *
 * Only active on requests marked by the EnforceOwnerScope middleware
 * (the admin panel and its Livewire updates). Public pages, e.g. a
 * private room opened through its secret link, are not affected.
 */
class OwnerScope implements Scope
{
    public const REQUEST_FLAG = 'owner_scope';

    public static function isActive(): bool
    {
        return (bool) request()->attributes->get(self::REQUEST_FLAG, false);
    }

    public function apply(Builder $builder, Model $model): void
    {
        if (! static::isActive()) {
            return;
        }

        OwnerAccess::apply($builder, auth()->user(), $model->qualifyColumn('owner_user_id'));
    }
}
