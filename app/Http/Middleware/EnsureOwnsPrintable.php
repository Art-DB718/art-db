<?php

namespace App\Http\Middleware;

use App\Models\Artwork;
use App\Models\Sale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the /prints/... routes: certificates, cards, labels, maintenance
 * and condition reports, and invoices may only be opened by the record's
 * owner or a platform admin. Everyone else gets a 404, so the response
 * does not reveal whether the record exists.
 */
class EnsureOwnsPrintable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        foreach (['artwork', 'sale'] as $param) {
            $record = $request->route($param);

            if (! $record instanceof Artwork && ! $record instanceof Sale) {
                continue;
            }

            $ownsIt = $user && $record->owner_user_id !== null
                && (int) $record->owner_user_id === (int) $user->id;

            abort_unless($user && ($user->isAdmin() || $ownsIt), 404);
        }

        return $next($request);
    }
}
