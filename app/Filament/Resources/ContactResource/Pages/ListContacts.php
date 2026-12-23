<?php

namespace App\Filament\Resources\ContactResource\Pages;

use App\Filament\Resources\ContactResource;
use App\Models\Contact;
use App\Models\Sale;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListContacts extends ListRecords
{
    protected static string $resource = ContactResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Rescue action for the "my sale shows a buyer but the Contacts
            // list is empty" case: a buyer_contact_id pointing at a contact
            // that still has owner_user_id = NULL (historic imports /
            // Stripe checkout). Only visible when there is actually
            // something to claim, so the list header stays clean after.
            Actions\Action::make('claimOrphanedFromSales')
                ->label('Claim orphaned contacts from my sales')
                ->icon('heroicon-m-user-plus')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('Finds contacts that are referenced as buyers on your sales but have no owner yet, and claims them for this account so they appear in this list. Idempotent.')
                ->visible(function (): bool {
                    return self::orphanedBuyerIds()->isNotEmpty();
                })
                ->action(function (): void {
                    $ids = self::orphanedBuyerIds()->all();
                    if (empty($ids)) {
                        Notification::make()
                            ->title('Nothing to claim')
                            ->body('No orphaned buyer contacts were found on your sales.')
                            ->success()
                            ->send();
                        return;
                    }

                    $claimed = Contact::withTrashed()
                        ->whereIn('id', $ids)
                        ->whereNull('owner_user_id')
                        ->update(['owner_user_id' => auth()->id()]);

                    Notification::make()
                        ->title('Contacts claimed')
                        ->body($claimed.' buyer contact(s) are now owned by this account and visible here.')
                        ->success()
                        ->persistent()
                        ->send();
                }),
            Actions\CreateAction::make(),
        ];
    }

    /**
     * Ids of contacts that are referenced as buyers on this account's
     * sales but still have owner_user_id = NULL. Used both for the
     * visibility check and the actual claim query.
     */
    protected static function orphanedBuyerIds(): \Illuminate\Support\Collection
    {
        $buyerIds = Sale::query()
            ->whereNotNull('buyer_contact_id')
            ->pluck('buyer_contact_id')
            ->unique()
            ->filter()
            ->values();

        if ($buyerIds->isEmpty()) {
            return collect();
        }

        return Contact::withTrashed()
            ->whereIn('id', $buyerIds)
            ->whereNull('owner_user_id')
            ->pluck('id');
    }
}
