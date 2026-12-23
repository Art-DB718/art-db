<?php

namespace App\Observers;

use App\Models\Contact;
use App\Models\Sale;

/**
 * Keeps the buyer's "interested artists" list in sync with the artists
 * they've actually bought from AND makes sure the buyer contact itself
 * is owned by the same account as the sale. Historical imports and
 * Stripe checkout rows created contacts with owner_user_id = NULL, so
 * even though buyer_contact_id was set, the contact was invisible in the
 * tenant-scoped Contacts list and the Sales list's buyer column rendered
 * '—'. Claiming ownership on every Sale save fixes both.
 */
class SaleObserver
{
    public function saved(Sale $sale): void
    {
        if (! $sale->buyer_contact_id) {
            return;
        }

        // Always try to claim the buyer for this account — cheap, idempotent,
        // and catches the historic ownerless-contact problem on any save.
        self::claimBuyerOwnership($sale);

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

    /**
     * If the buyer contact has no owner (legacy import / Stripe path) and
     * the sale does, stamp the sale's owner on the contact so it shows up
     * in the owner's Contacts list. Returns true when it actually claimed
     * something, so callers can count how many rows were fixed.
     * Admin accounts are skipped — "owner_user_id = NULL" is the admin's
     * own shared-rows marker (OwnerAccess treats NULL as admin-visible).
     */
    public static function claimBuyerOwnership(Sale $sale): bool
    {
        if (! $sale->buyer_contact_id || ! $sale->owner_user_id) {
            return false;
        }

        $contact = Contact::withTrashed()->find($sale->buyer_contact_id);
        if (! $contact || $contact->owner_user_id !== null) {
            return false;
        }

        $contact->owner_user_id = $sale->owner_user_id;
        $contact->saveQuietly();

        return true;
    }
}
