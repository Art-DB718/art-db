@php
    /** @var string $mailer */
    /** @var array{address: string, name: string} $from */
    /** @var array{present: bool, length: int, prefix: ?string} $resendKey */
    /** @var string $appUrl */
    /** @var string $queueConn */

    $mailerOk = in_array($mailer, ['resend', 'smtp', 'ses', 'postmark', 'mailgun'], true);
    $fromOk   = $from['address'] !== 'hello@example.com' && str_contains($from['address'], '@');
    $keyOk    = ($mailer !== 'resend') || $resendKey['present'];
@endphp

<x-filament-panels::page>
    <div class="space-y-6">

        <div class="fi-section rounded-xl bg-white dark:bg-gray-900 shadow ring-1 ring-gray-950/5 dark:ring-white/10 p-6">
            <h2 class="text-lg font-semibold mb-4">Current mail configuration</h2>

            <dl class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div>
                    <dt class="text-gray-500 dark:text-gray-400">Mailer (MAIL_MAILER)</dt>
                    <dd class="mt-1 font-mono text-base {{ $mailerOk ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                        {{ $mailer }}
                        @if (! $mailerOk)
                            <span class="block text-xs font-sans text-rose-600 dark:text-rose-400 mt-1">
                                Nothing will be delivered — mail is being written to <code>storage/logs/laravel.log</code>.
                                Set <code>MAIL_MAILER=resend</code> in the production <code>.env</code> and re-run
                                <code>php artisan optimize:clear</code>.
                            </span>
                        @endif
                    </dd>
                </div>

                <div>
                    <dt class="text-gray-500 dark:text-gray-400">From address</dt>
                    <dd class="mt-1 font-mono text-base {{ $fromOk ? '' : 'text-rose-600 dark:text-rose-400' }}">
                        {{ $from['address'] }}
                        @if ($from['name'])
                            <span class="text-gray-400 dark:text-gray-500">({{ $from['name'] }})</span>
                        @endif
                        @if (! $fromOk)
                            <span class="block text-xs font-sans text-rose-600 dark:text-rose-400 mt-1">
                                Default placeholder — Resend will reject the send. Set a real address on your verified domain.
                            </span>
                        @endif
                    </dd>
                </div>

                <div>
                    <dt class="text-gray-500 dark:text-gray-400">RESEND_API_KEY</dt>
                    <dd class="mt-1 font-mono text-base {{ $keyOk ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                        @if ($resendKey['present'])
                            present · {{ $resendKey['length'] }} chars · starts with <code>{{ $resendKey['prefix'] }}</code>
                        @else
                            MISSING
                            @if ($mailer === 'resend')
                                <span class="block text-xs font-sans text-rose-600 dark:text-rose-400 mt-1">
                                    Mailer is "resend" but no API key — every send will throw.
                                </span>
                            @endif
                        @endif
                    </dd>
                </div>

                <div>
                    <dt class="text-gray-500 dark:text-gray-400">App URL</dt>
                    <dd class="mt-1 font-mono text-base">{{ $appUrl }}</dd>
                </div>

                <div>
                    <dt class="text-gray-500 dark:text-gray-400">Queue</dt>
                    <dd class="mt-1 font-mono text-base">{{ $queueConn }}</dd>
                </div>
            </dl>
        </div>

        <div class="fi-section rounded-xl bg-white dark:bg-gray-900 shadow ring-1 ring-gray-950/5 dark:ring-white/10 p-6">
            <h2 class="text-lg font-semibold mb-2">If verify-email doesn't arrive after sign-up</h2>
            <ol class="list-decimal list-inside space-y-1 text-sm text-gray-700 dark:text-gray-300">
                <li>Click <strong>Send test e-mail</strong> top-right — if nothing arrives, the problem is at the mail provider, not in the registration flow.</li>
                <li>Check <code>storage/logs/laravel.log</code> for the two log tags we emit: <code>register.verify_mail.sent</code> and <code>register.verify_mail.failed</code>. The failure record carries the exception message.</li>
                <li>If the test arrives but the verification mail doesn't — look at the recipient's spam/promotions folder; Resend puts newly-verified domains there for a few days.</li>
                <li>If you had to change <code>.env</code> on prod, re-run <code>php artisan optimize:clear</code> on the server; Laravel caches config and won't pick the new values up otherwise.</li>
            </ol>
        </div>

    </div>
</x-filament-panels::page>
