<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Pages\Auth\EmailVerification\EmailVerificationPrompt;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Support\Facades\Blade;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName(config('app.name', 'Art DB'))
            ->login()
            ->profile(\App\Filament\Pages\Auth\EditProfile::class)
            ->registration(\App\Filament\Pages\Auth\Register::class)
            ->emailVerification(EmailVerificationPrompt::class)
            ->requiresEmailVerification()
            ->favicon(asset('favicon.ico'))
            ->colors([
                'primary' => Color::Slate,
                'gray'    => Color::Zinc,
            ])
            ->sidebarCollapsibleOnDesktop()
            // "Support" icon-button in the top bar, just left of the avatar.
            // GLOBAL_SEARCH_AFTER is the slot that sits between global search
            // and the notifications/user-menu cluster, so the button lands
            // right next to the avatar without touching the layout markup.
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_AFTER,
                fn (): string => Blade::render('<x-filament.topbar.support-button />'),
            )
            // PWA manifest + apple-touch-icon + app.js (SW registration +
            // ArtDbPush helper) in the Filament <head>. Filament has its own
            // asset pipeline and does not pick up our vite bundle from the
            // other layouts, so we inject it here.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.pwa-head')->render(),
            )
            // iOS PWA detection — when the admin is opened from the
            // home-screen, click handlers rewrite print links to
            // ?download=1 so the native share sheet shows up instead
            // of a stripped PDF webview. Browsers on desktop stay inline.
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('hooks.pwa-download-hint')->render(),
            )
            // ArtworkResource\Pages\CreateArtwork redirects back to the
            // index with ?highlight={id}; this hook scrolls the matching
            // row into view and flashes it so Kat sees exactly where the
            // record landed on the table.
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('hooks.highlight-row')->render(),
            )
            ->navigationGroups([
                'Catalogue',
                'Exhibitions & Movements',
                'CRM',
                'Commerce',
                'System',
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Persistent: also runs on the panel's Livewire update requests.
            ->middleware([\App\Http\Middleware\EnforceOwnerScope::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
                \App\Http\Middleware\EnforceSubscriptionStatus::class,
            ]);
    }
}
