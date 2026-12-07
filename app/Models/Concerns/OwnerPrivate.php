<?php

namespace App\Models\Concerns;

use App\Models\Scopes\OwnerScope;
use App\Support\SupportAccessLogger;

/**
 * For models that are never public: inside the admin panel they are
 * visible only to their owner (see OwnerScope), and an admin reading
 * them through a support-access grant is written to the owner's log.
 */
trait OwnerPrivate
{
    public static function bootOwnerPrivate(): void
    {
        static::addGlobalScope(new OwnerScope);
        static::retrieved(fn ($model) => SupportAccessLogger::seen($model));
    }
}
