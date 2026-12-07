<?php

namespace App\Http\Middleware;

use App\Models\Artwork;
use App\Models\Sale;
use App\Support\OwnerAccess;
use App\Support\SupportAccessLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the /prints/... routes: certificates, cards, labels, maintenance
 * and condition reports, and invoices may only be opened by the record's
 * owner — or by a platform admin when the record has no owner or its
 * owner has support access switched on (OwnerAccess). Everyone else gets
 * a 404, so the response does not reveal whether the record exists.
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

            abort_unless(OwnerAccess::can($user, $record->owner_user_id), 404);

            // The record was loaded by route binding, before this request
            // was known to be a print route — log the support view here.
            SupportAccessLogger::seen($record);
        }

        return $next($request);
    }
}
