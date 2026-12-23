<?php

namespace App\Filament\Resources\SaleResource\Pages;

use App\Exports\SalesExport;
use App\Filament\Resources\SaleResource;
use App\Models\Sale;
use App\Observers\SaleObserver;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListSales extends ListRecords
{
    protected static string $resource = SaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Backfill for sales created BEFORE the SaleObserver existed —
            // for every sale this account can see that has a buyer_contact,
            // pull the artist from each line item's artwork and
            // syncWithoutDetaching onto the contact's interestedArtists.
            // Reports how many sales were processed, how many artists were
            // attached, and how many sales were skipped for lacking a buyer
            // (so Kat knows the remaining manual work).
            Actions\Action::make('backfillInterests')
                ->label('Backfill buyer interests & claim contacts')
                ->icon('heroicon-m-user-plus')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('Goes through every sale on this account and, for each buyer contact: (1) claims the contact for this account if it has no owner yet — fixes imported / Stripe-created buyers that were invisible in the Contacts list; (2) attaches the artists of the artworks they bought as "interested artists". Existing data is preserved. Sales without a buyer are reported but skipped.')
                ->action(function (): void {
                    $sales = Sale::query()
                        ->with(['buyer', 'lineItems.artwork:id,artist_id'])
                        ->get();

                    $touchedSales   = 0;
                    $totalAttached  = 0;
                    $missingBuyer   = 0;
                    $claimedContacts = 0;

                    foreach ($sales as $sale) {
                        if (! $sale->buyer_contact_id) {
                            $missingBuyer++;
                            continue;
                        }
                        if (SaleObserver::claimBuyerOwnership($sale)) {
                            $claimedContacts++;
                        }
                        $n = SaleObserver::syncBuyerInterests($sale);
                        if ($n > 0) {
                            $touchedSales++;
                            $totalAttached += $n;
                        }
                    }

                    $body = $touchedSales.' sale(s) processed, '.$totalAttached.' artist link(s) attached, '.$claimedContacts.' buyer contact(s) claimed for this account.';
                    if ($missingBuyer > 0) {
                        $body .= ' '.$missingBuyer.' sale(s) were skipped — they have no buyer contact. Open each one and pick/create a buyer, the sync will run on save.';
                    }

                    Notification::make()
                        ->title('Backfill complete')
                        ->body($body)
                        ->success()
                        ->persistent()
                        ->send();
                }),

            Actions\Action::make('exportExcel')
                ->label('Export')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->form([
                    Forms\Components\DatePicker::make('from')
                        ->label('From')
                        ->default(now()->startOfYear()),
                    Forms\Components\DatePicker::make('to')
                        ->label('To')
                        ->default(now()),
                    Forms\Components\Select::make('payment_status')
                        ->label('Payment status (optional)')
                        ->options([
                            'unpaid'  => 'Unpaid',
                            'partial' => 'Partial',
                            'paid'    => 'Paid',
                        ])
                        ->placeholder('All statuses'),
                ])
                ->action(function (array $data) {
                    $filename = 'sales-'
                        .($data['from'] ?? 'all').'-'
                        .($data['to'] ?? now()->format('Y-m-d'))
                        .'.xlsx';
                    return (new SalesExport(
                        from: $data['from'] ?? null,
                        to:   $data['to']   ?? null,
                        paymentStatus: $data['payment_status'] ?? null,
                    ))->download($filename);
                }),
            Actions\CreateAction::make(),
        ];
    }
}
