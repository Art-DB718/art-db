<?php

namespace App\Observers;

use App\Models\Sale;

/**
 * Keeps the buyer's "interested artists" list in sync with the artists
 * they've actually bought from. Runs whenever a Sale is saved AND whenever
 * the buyer_contact_id changes (admin corrects a buyer after the fact),
 * so later "Match a contact" picker suggestions reflect real purchase
 * history, not only hand-maintained interests.
 */
class SaleObserver
{
    public function saved(Sale $sale): void
    {
        // Only interesting when the sale actually has a buyer AND the buyer
        // just changed (or the sale was just created). Avoids re-syncing on
        // every tiny edit (notes, totals, payment status).
        if (! $sale->buyer_contact_id) {
            return;
        }
        if (! $sale->wasRecentlyCreated && ! $sale->wasChanged('buyer_contact_id')) {
            return;
        }

        self::syncBuyerInterests($sale);
    }

    /**
     * Pulls every artist from this sale's line items and syncs them onto
     * the buyer's interestedArtists pivot without detaching existing
     * entries (so other hand-added interests are preserved). Used both
     * from the observer and the "Backfill artist interests" header action.
     */
    public static function syncBuyerInterests(Sale $sale): int
    {
        if (! $sale->buyer_contact_id) {
            return 0;
        }

        $artistIds = $sale->lineItems()
            ->with('artwork:id,artist_id')
            ->get()
            ->pluck('artwork.artist_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($artistIds)) {
            return 0;
        }

        $sale->buyer?->interestedArtists()->syncWithoutDetaching($artistIds);

        return count($artistIds);
    }
}
