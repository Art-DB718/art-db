<?php

namespace App\Observers;

use App\Models\Inquiry;
use App\Notifications\NewInquiryReceived;

/**
 * Dispatches a NewInquiryReceived push to the recipient user once the
 * Inquiry row is persisted. Guarded so an Inquiry without a resolved
 * recipient (guest-to-guest edge cases, or legacy rows) does not throw.
 */
class InquiryObserver
{
    public function created(Inquiry $inquiry): void
    {
        $recipient = $inquiry->recipient;

        if (! $recipient) {
            return;
        }

        // The webpush channel can throw on VAPID misconfig, rate-limit or a
        // stale subscription. Never let that rollback the Inquiry::create
        // transaction — the row is already persisted and the admin inbox
        // view does not depend on the push going out.
        try {
            $recipient->notify(new NewInquiryReceived($inquiry));
        } catch (\Throwable $e) {
            logger()->warning('inquiry.notify_failed', [
                'inquiry_id' => $inquiry->id,
                'recipient'  => $recipient->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
