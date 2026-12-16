<?php

namespace App\Filament\Resources\PrivateRoomResource\Pages;

use App\Filament\Resources\PrivateRoomResource;
use App\Models\PrivateRoom;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPrivateRooms extends ListRecords
{
    protected static string $resource = PrivateRoomResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),

            // Rescue action for rooms created before the Create flow was
            // fixed to auto-attach owner_user_id — those rows are
            // owner-less and OwnerScoped hides them from everyone. One
            // click to re-home them under the current user. Hidden when
            // there is nothing to claim so the toolbar stays clean.
            Actions\Action::make('claimOrphans')
                ->label('Claim orphaned rooms')
                ->icon('heroicon-m-hand-raised')
                ->color('warning')
                ->visible(fn (): bool => PrivateRoom::query()
                    ->whereNull('owner_user_id')->exists())
                ->requiresConfirmation()
                ->modalDescription('Private rooms with no owner (created before the owner-attach fix) will be re-assigned to your account. They\'ll appear in this list immediately.')
                ->action(function (): void {
                    $count = PrivateRoom::query()
                        ->whereNull('owner_user_id')
                        ->update(['owner_user_id' => auth()->id()]);
                    Notification::make()
                        ->title('Claimed '.$count.' orphaned room(s)')
                        ->success()->send();
                }),
        ];
    }
}
