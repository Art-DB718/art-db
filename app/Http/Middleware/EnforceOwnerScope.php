<?php

namespace App\Http\Middleware;

use App\Models\Scopes\OwnerScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks admin-panel requests (and their Livewire updates — the panel
 * registers this as persistent middleware) so OwnerScope keeps private
 * models inside the signed-in owner's workspace.
 */
class EnforceOwnerScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(OwnerScope::REQUEST_FLAG, true);

        return $next($request);
    }
}
