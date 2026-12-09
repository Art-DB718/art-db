<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Mail;

/**
 * Admin-only diagnostic page for transactional e-mail. Shows the current
 * mail configuration (safe to show — no secrets) and lets Kat send a test
 * message in one click. The two things that quietly break a new tenant's
 * verify-email flow are (a) MAIL_MAILER stuck at "log" on prod and (b) a
 * FROM address whose domain is not verified at Resend; this page surfaces
 * both without an SSH trip.
 */
class MailHealth extends Page
{
    protected static ?string $navigationIcon  = 'heroicon-o-envelope';
    protected static ?string $navigationGroup = 'System';
    protected static ?string $navigationLabel = 'Mail health';
    protected static ?string $title           = 'Mail health';
    protected static ?int    $navigationSort  = 99;

    protected static string $view = 'filament.pages.mail-health';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resendVerify')
                ->label('Resend verify e-mail')
                ->icon('heroicon-m-shield-check')
                ->color('warning')
                ->form([
                    Forms\Components\TextInput::make('email')
                        ->label('User e-mail')
                        ->email()
                        ->required()
                        ->helperText('Must be an existing user. Re-triggers the sign-up verification notification.'),
                ])
                ->action(function (array $data): void {
                    $user = \App\Models\User::where('email', $data['email'])->first();
                    if (! $user) {
                        Notification::make()
                            ->title('No user with that e-mail')
                            ->danger()->send();
                        return;
                    }
                    if ($user->hasVerifiedEmail()) {
                        Notification::make()
                            ->title('Already verified')
                            ->body('No need to send — this account\'s e-mail was already verified.')
                            ->warning()->send();
                        return;
                    }
                    try {
                        $user->sendEmailVerificationNotification();
                        logger()->info('mail_health.verify.resent', ['user_id' => $user->id, 'email' => $user->email]);
                        Notification::make()
                            ->title('Verify e-mail re-sent to '.$user->email)
                            ->success()->send();
                    } catch (\Throwable $e) {
                        logger()->error('mail_health.verify.resend_failed', [
                            'user_id' => $user->id, 'email' => $user->email, 'error' => $e->getMessage(),
                        ]);
                        Notification::make()
                            ->title('Resend failed')
                            ->body($e->getMessage())
                            ->danger()->persistent()->send();
                    }
                }),

            Action::make('sendTest')
                ->label('Send test e-mail')
                ->icon('heroicon-m-paper-airplane')
                ->color('primary')
                ->form([
                    Forms\Components\TextInput::make('to')
                        ->label('Deliver to')
                        ->email()
                        ->required()
                        ->default(fn (): ?string => auth()->user()?->email),
                ])
                ->action(function (array $data): void {
                    $to    = $data['to'];
                    $stamp = now()->toDateTimeString();
                    try {
                        Mail::raw(
                            "Art-DB mail health test\nSent: {$stamp}\nFrom mailer: ".config('mail.default'),
                            fn ($m) => $m->to($to)->subject('Art-DB mail health test ['.$stamp.']')
                        );
                        logger()->info('mail_health.test.sent', [
                            'to' => $to, 'mailer' => config('mail.default'),
                        ]);
                        Notification::make()
                            ->title('Test e-mail dispatched')
                            ->body('Sent via '.config('mail.default').' to '.$to.'. Check inbox and (if nothing arrives) spam.')
                            ->success()->send();
                    } catch (\Throwable $e) {
                        logger()->error('mail_health.test.failed', [
                            'to' => $to, 'error' => $e->getMessage(),
                        ]);
                        Notification::make()
                            ->title('Send failed')
                            ->body($e->getMessage())
                            ->danger()->persistent()->send();
                    }
                }),
        ];
    }

    public function getViewData(): array
    {
        $resendKey = (string) config('services.resend.key', '');

        // Any account whose e-mail was never verified is a potential victim of
        // the two fixes above (listener missing + wrong verify route).
        // Load up to 50 most-recent unverified rows so Kat can see who's
        // stuck and resend in one click from this page.
        $unverified = \App\Models\User::query()
            ->whereNull('email_verified_at')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['id', 'name', 'email', 'role', 'created_at']);

        // Signup funnel — counts for the last 7 and 30 days from the users
        // table (actual created rows) and from registration_attempts (every
        // submit, including validation-rejected ones). The gap between
        // "attempts" and "accounts" is the pre-create drop-off; the gap
        // between "accounts" and "verified" is the post-create drop-off.
        $now = now();
        $funnel = [
            'last7' => [
                'attempts' => \App\Models\RegistrationAttempt::query()
                    ->where('created_at', '>=', $now->copy()->subDays(7))->count(),
                'failed_validation' => \App\Models\RegistrationAttempt::query()
                    ->where('status', \App\Models\RegistrationAttempt::STATUS_FAILED_VALIDATION)
                    ->where('created_at', '>=', $now->copy()->subDays(7))->count(),
                'failed_other' => \App\Models\RegistrationAttempt::query()
                    ->where('status', \App\Models\RegistrationAttempt::STATUS_FAILED_OTHER)
                    ->where('created_at', '>=', $now->copy()->subDays(7))->count(),
                'accounts' => \App\Models\User::query()
                    ->where('created_at', '>=', $now->copy()->subDays(7))->count(),
                'verified' => \App\Models\User::query()
                    ->where('created_at', '>=', $now->copy()->subDays(7))
                    ->whereNotNull('email_verified_at')->count(),
            ],
            'last30' => [
                'attempts' => \App\Models\RegistrationAttempt::query()
                    ->where('created_at', '>=', $now->copy()->subDays(30))->count(),
                'failed_validation' => \App\Models\RegistrationAttempt::query()
                    ->where('status', \App\Models\RegistrationAttempt::STATUS_FAILED_VALIDATION)
                    ->where('created_at', '>=', $now->copy()->subDays(30))->count(),
                'failed_other' => \App\Models\RegistrationAttempt::query()
                    ->where('status', \App\Models\RegistrationAttempt::STATUS_FAILED_OTHER)
                    ->where('created_at', '>=', $now->copy()->subDays(30))->count(),
                'accounts' => \App\Models\User::query()
                    ->where('created_at', '>=', $now->copy()->subDays(30))->count(),
                'verified' => \App\Models\User::query()
                    ->where('created_at', '>=', $now->copy()->subDays(30))
                    ->whereNotNull('email_verified_at')->count(),
            ],
        ];

        $failedAttempts = \App\Models\RegistrationAttempt::query()
            ->whereIn('status', [
                \App\Models\RegistrationAttempt::STATUS_FAILED_VALIDATION,
                \App\Models\RegistrationAttempt::STATUS_FAILED_OTHER,
            ])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'email', 'status', 'errors', 'created_at', 'ip']);

        return [
            'mailer'     => (string) config('mail.default'),
            'from'       => [
                'address' => (string) config('mail.from.address'),
                'name'    => (string) config('mail.from.name'),
            ],
            'resendKey'  => [
                'present' => $resendKey !== '',
                'length'  => strlen($resendKey),
                'prefix'  => $resendKey !== '' ? substr($resendKey, 0, 4).'…' : null,
            ],
            'appUrl'     => (string) config('app.url'),
            'queueConn'  => (string) config('queue.default'),
            'unverified' => $unverified,
            'unverifiedTotal' => \App\Models\User::query()
                ->whereNull('email_verified_at')->count(),
            'funnel'         => $funnel,
            'failedAttempts' => $failedAttempts,
        ];
    }

    /**
     * Livewire action behind the "Resend" button on each unverified row.
     * Keeping it as a page method rather than a Filament table row-action
     * means the list stays dead-simple (plain HTML, no table scaffolding),
     * and the toast + logger line reuse the same shape as the header
     * "Resend verify e-mail" action.
     */
    public function resendForUser(int $userId): void
    {
        $user = \App\Models\User::find($userId);
        if (! $user) {
            Notification::make()->title('User not found')->danger()->send();
            return;
        }
        if ($user->hasVerifiedEmail()) {
            Notification::make()->title('Already verified')->warning()->send();
            return;
        }
        try {
            $user->sendEmailVerificationNotification();
            logger()->info('mail_health.verify.resent', ['user_id' => $user->id, 'email' => $user->email]);
            Notification::make()
                ->title('Verify e-mail re-sent to '.$user->email)
                ->success()->send();
        } catch (\Throwable $e) {
            logger()->error('mail_health.verify.resend_failed', [
                'user_id' => $user->id, 'email' => $user->email, 'error' => $e->getMessage(),
            ]);
            Notification::make()
                ->title('Resend failed')
                ->body($e->getMessage())
                ->danger()->persistent()->send();
        }
    }
}
