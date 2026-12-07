<?php

namespace App\Filament\Pages;

use App\Models\SupportAccessLog;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Where an account owner decides whether Art-DB staff may look into
 * their database. Off by default; switched on for a limited time and
 * revocable at any moment. Every look is listed underneath.
 */
class SupportAccess extends Page
{
    protected static ?string $navigationIcon  = 'heroicon-o-lock-closed';
    protected static ?string $navigationGroup = 'System';
    protected static ?string $navigationLabel = 'Support access';
    protected static ?string $title           = 'Support access';
    protected static ?int    $navigationSort  = 98;

    protected static string $view = 'filament.pages.support-access';

    /** Admins are the ones being let in — they have nothing to grant. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ! $user->isAdmin();
    }

    protected function getHeaderActions(): array
    {
        $on = fn (): bool => (bool) auth()->user()?->hasSupportAccessOn();

        return [
            Action::make('allow24h')
                ->label($on() ? 'Extend to 24 hours' : 'Allow for 24 hours')
                ->icon('heroicon-m-lock-open')
                ->requiresConfirmation()
                ->modalDescription('Art DB support will be able to see your artworks, contacts, sales and other records for the next 24 hours. Each look is listed on this page.')
                ->action(fn () => $this->grant(24)),

            Action::make('allow7d')
                ->label('Allow for 7 days')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Art DB support will be able to see your artworks, contacts, sales and other records for the next 7 days. Each look is listed on this page.')
                ->action(fn () => $this->grant(24 * 7)),

            Action::make('revoke')
                ->label('Switch off now')
                ->color('danger')
                ->icon('heroicon-m-lock-closed')
                ->visible($on)
                ->action(function (): void {
                    auth()->user()->revokeSupportAccess();
                    Notification::make()->title('Support access is off.')->success()->send();
                }),
        ];
    }

    protected function grant(int $hours): void
    {
        auth()->user()->grantSupportAccess($hours);

        Notification::make()
            ->title('Support access is on until '.auth()->user()->support_access_until->format('d. m. Y H:i').'.')
            ->success()
            ->send();
    }

    public function getViewData(): array
    {
        $user = auth()->user();

        return [
            'user' => $user,
            'on'   => $user->hasSupportAccessOn(),
            'logs' => SupportAccessLog::query()
                ->where('owner_user_id', $user->id)
                ->with('admin')
                ->latest('created_at')->latest('id')
                ->limit(100)
                ->get(),
        ];
    }
}
