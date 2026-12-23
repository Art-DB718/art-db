<?php

namespace App\Providers;

use App\Models\Artist;
use App\Models\Artwork;
use App\Models\Inquiry;
use App\Models\User;
use App\Observers\ArtistObserver;
use App\Observers\ArtworkObserver;
use App\Observers\InquiryObserver;
use App\Observers\SaleObserver;
use App\Support\SearchNormalizer;
use Filament\Facades\Filament;
use Filament\Tables\Columns\Column;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Admin role bypasses všetky policies.
        Gate::before(function (?User $user) {
            return $user?->isAdmin() ? true : null;
        });

        // Per-plan limit enforcement — observers block inserts when the
        // owning user has hit their plan's artwork / artist cap.
        Artwork::observe(ArtworkObserver::class);
        Artist::observe(ArtistObserver::class);

        // Support access: when an admin reads another account's records in
        // the admin panel (only possible while that account has support
        // access on), write it to the owner's log.
        foreach ([Artwork::class, \App\Models\Collection::class, \App\Models\Exhibition::class, Inquiry::class] as $model) {
            $model::retrieved(fn ($record) => \App\Support\SupportAccessLogger::seen($record));
        }

        // Web Push notification to the inquiry recipient on first save.
        Inquiry::observe(InquiryObserver::class);

        // Keep the buyer contact's "interested artists" pivot in sync
        // with the artists they've actually bought. Covers both admin
        // edits that change buyer_contact_id and Stripe checkout flows
        // that create a Contact after the fact.
        \App\Models\Sale::observe(SaleObserver::class);

        // Laravel 11 dropped the stock EventServiceProvider, so the
        // Registered → SendEmailVerificationNotification binding that
        // old Laravel installs ship with is NOT auto-registered here.
        // Without this line the `event(new Registered($user))` call
        // inside Filament's base Register handler silently drops the
        // verification mail on the floor, and the only reason a newly
        // signed-up user ever got one was the explicit resend we do in
        // app/Filament/Pages/Auth/Register.php — register the listener
        // so stock Laravel paths (artisan tinker, custom flows) work
        // the same.
        Event::listen(Registered::class, SendEmailVerificationNotification::class);

        // Laravel's VerifyEmail notification generates the signed URL via
        // route('verification.verify'), but Filament's panel registers its
        // own route under filament.admin.auth.email-verification.verify —
        // the stock name does not exist, so sending the mail throws
        // "Route [verification.verify] not defined.". Re-point the URL
        // builder at the admin panel's own signed URL helper so the link
        // in the mail actually resolves.
        VerifyEmail::createUrlUsing(function ($notifiable): string {
            return Filament::getPanel('admin')->getVerifyEmailUrl($notifiable);
        });

        // Every Filament table column across the admin is show/hide-able by
        // default — renders the "Toggle columns" button in the table toolbar
        // and persists each user's choice in local storage. Resources that
        // want a column HIDDEN by default still chain
        // ->toggleable(isToggledHiddenByDefault: true); that call runs after
        // this configurator and overrides the default-visible state. Pass
        // ->toggleable(false) to pin a column (e.g. a primary name link).
        Column::configureUsing(function (Column $column): void {
            $column->toggleable();
        });

        // Diacritics-insensitive Filament table search:
        // ->searchableAccentless()             — search on this column's name
        // ->searchableAccentless(['a', 'b'])   — search across the given columns
        // Passing `false` disables search, matching Filament's ->searchable(false).
        //
        // ->searchableAccentlessAcross(['first_name', 'last_name', 'email'])
        //   — tokenized variant: splits the search on whitespace and requires
        //   EACH token to match at least one of the given columns. Lets
        //   `Tatiana Šeliga` find a contact whose first_name is Tatiana and
        //   last_name is Šeliga — single-column LIKE can never do that.
        Column::macro('searchableAccentless', function (bool|array $condition = true) {
            /** @var Column $this */
            if ($condition === false) {
                return $this->searchable(false);
            }

            $columns = is_array($condition) ? $condition : [$this->getName()];

            return $this->searchable(
                condition: true,
                query: fn ($query, string $search) => SearchNormalizer::apply($query, $columns, $search),
            );
        });

        Column::macro('searchableAccentlessAcross', function (array $columns) {
            /** @var Column $this */
            return $this->searchable(
                condition: true,
                query: fn ($query, string $search) => SearchNormalizer::applyTokenized($query, $columns, $search),
            );
        });
    }
}
