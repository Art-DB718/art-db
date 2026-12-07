<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\Artwork;
use App\Models\Collection;
use App\Models\Contact;
use App\Models\Exhibition;
use App\Models\PrivateRoom;
use App\Models\Sale;
use App\Support\OwnerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    /**
     * Full JSON dump of all entities. Admin-only.
     * GET /api/v1/export/full
     */
    public function full(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Admin only.');

        // Admin-only, but still held to OwnerAccess: the dump contains the
        // admin's own and ownerless records, plus accounts that currently
        // have support access switched on — never every tenant's data.
        $user  = $request->user();
        $scope = fn (string $model) => OwnerAccess::apply($model::query(), $user);

        $data = [
            'artworks'      => $scope(Artwork::class)->with(['artist', 'medium', 'genre', 'status', 'location'])->get(),
            'collections'   => $scope(Collection::class)->with('artworks')->get(),
            'exhibitions'   => $scope(Exhibition::class)->with('artworks')->get(),
            'sales'         => $scope(Sale::class)->with(['buyer', 'lineItems'])->get(),
            'contacts'      => $scope(Contact::class)->with(['group', 'country'])->get(),
            'private_rooms' => $scope(PrivateRoom::class)->with(['artworks', 'recipients'])->get(),
        ];

        return response()->json([
            'meta' => [
                'generated_at' => now()->toIso8601String(),
                'app'          => config('app.name'),
                'version'      => 'v1',
            ],
            'artists' => Artist::with('country')->get(),
            ...$data,
            'counts'  => [
                'artists' => Artist::count(),
                ...array_map(fn ($rows) => $rows->count(), $data),
            ],
        ]);
    }
}
