@php
    /** @var string $mailer */
    /** @var array{address: string, name: string} $from */
    /** @var array{present: bool, length: int, prefix: ?string} $resendKey */
    /** @var string $appUrl */
    /** @var string $queueConn */
    /** @var array $funnel */
    /** @var \Illuminate\Support\Collection $failedAttempts */

    $mailerOk = in_array($mailer, ['resend', 'smtp', 'ses', 'postmark', 'mailgun'], true);
    $fromOk   = $from['address'] !== 'hello@example.com' && str_contains($from['address'], '@');
    $keyOk    = ($mailer !== 'resend') || $resendKey['present'];

    $renderFunnel = function (array $f, string $label): string {
        $dropPre  = max($f['attempts'] - $f['accounts'], 0);
        $dropPost = max($f['accounts'] - $f['verified'], 0);
        return sprintf(
            '<div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-sm">
                <div><div class="text-gray-500 dark:text-gray-400 text-xs uppercase">%s · Attempts</div><div class="text-2xl font-semibold">%d</div></div>
                <div><div class="text-gray-500 dark:text-gray-400 text-xs uppercase">Failed validation</div><div class="text-2xl font-semibold text-amber-600 dark:text-amber-400">%d</div></div>
                <div><div class="text-gray-500 dark:text-gray-400 text-xs uppercase">Other failure</div><div class="text-2xl font-semibold text-rose-600 dark:text-rose-400">%d</div></div>
                <div><div class="text-gray-500 dark:text-gray-400 text-xs uppercase">Accounts created</div><div class="text-2xl font-semibold">%d</div></div>
                <div><div class="text-gray-500 dark:text-gray-400 text-xs uppercase">Verified</div><div class="text-2xl font-semibold text-emerald-600 dark:text-emerald-400">%d</div></div>
            </div>',
            $label,
            $f['attempts'], $f['failed_validation'], $f['failed_other'], $f['accounts'], $f['verified']
        );
    };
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

        <div class="fi-section rounded-xl bg-white dark:bg-gray-900 shadow ring-1 ring-gray-950/5 dark:ring-white/10 p-6 space-y-6">
            <div>
                <h2 class="text-lg font-semibold mb-1">Signup funnel</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">
                    Gap between <em>Attempts</em> and <em>Accounts created</em> = people who submitted the form but never got a row (validation or server error).
                    Gap between <em>Accounts created</em> and <em>Verified</em> = people who have a row but never clicked the verify link in the mail.
                </p>
                <div class="space-y-4">
                    {!! $renderFunnel($funnel['last7'],  'Last 7 days')  !!}
                    {!! $renderFunnel($funnel['last30'], 'Last 30 days') !!}
                </div>
            </div>

            @if ($failedAttempts->isNotEmpty())
                <div>
                    <h3 class="text-base font-semibold mb-2">Recent failed attempts ({{ $failedAttempts->count() }})</h3>
                    <div class="overflow-x-auto -mx-6">
                        <table class="min-w-full text-sm">
                            <thead class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="px-6 py-2 text-left font-medium">When</th>
                                    <th class="px-6 py-2 text-left font-medium">E-mail</th>
                                    <th class="px-6 py-2 text-left font-medium">Status</th>
                                    <th class="px-6 py-2 text-left font-medium">Reason</th>
                                    <th class="px-6 py-2 text-left font-medium">IP</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                                @foreach ($failedAttempts as $a)
                                    @php
                                        $errs = $a->errors ?? [];
                                        $summary = collect($errs)
                                            ->map(fn ($v, $k) => $k.': '.(is_array($v) ? implode('; ', $v) : (string) $v))
                                            ->implode(' · ');
                                    @endphp
                                    <tr>
                                        <td class="px-6 py-2 text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                            {{ $a->created_at?->diffForHumans() }}
                                        </td>
                                        <td class="px-6 py-2 font-mono">{{ $a->email ?: '—' }}</td>
                                        <td class="px-6 py-2">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs
                                                {{ $a->status === 'failed_validation' ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200' : 'bg-rose-100 text-rose-800 dark:bg-rose-900/50 dark:text-rose-200' }}">
                                                {{ $a->status }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-2 text-xs text-gray-600 dark:text-gray-300 truncate max-w-md">
                                            {{ $summary ?: '—' }}
                                        </td>
                                        <td class="px-6 py-2 font-mono text-xs text-gray-500 dark:text-gray-400">
                                            {{ $a->ip ?: '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <div class="fi-section rounded-xl bg-white dark:bg-gray-900 shadow ring-1 ring-gray-950/5 dark:ring-white/10 p-6">
            <div class="flex items-baseline justify-between mb-4">
                <h2 class="text-lg font-semibold">Unverified users</h2>
                <span class="text-sm text-gray-500 dark:text-gray-400">
                    @if ($unverifiedTotal === 0)
                        Everyone's verified — nothing to resend.
                    @else
                        {{ $unverifiedTotal }} total
                        @if ($unverifiedTotal > $unverified->count())
                            (showing {{ $unverified->count() }} most recent)
                        @endif
                    @endif
                </span>
            </div>

            @if ($unverified->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    No pending verifications. Every account on art-db.org has clicked the link in their verify e-mail.
                </p>
            @else
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">
                    Accounts whose e-mail was never verified. Some may have simply not clicked the link, others may have been affected by the earlier broken verify-flow — a resend costs nothing and fixes both.
                </p>
                <div class="overflow-x-auto -mx-6">
                    <table class="min-w-full text-sm">
                        <thead class="text-xs uppercase text-gray-500 dark:text-gray-400">
                            <tr>
                                <th class="px-6 py-2 text-left font-medium">E-mail</th>
                                <th class="px-6 py-2 text-left font-medium">Name</th>
                                <th class="px-6 py-2 text-left font-medium">Role</th>
                                <th class="px-6 py-2 text-left font-medium">Signed up</th>
                                <th class="px-6 py-2 text-right font-medium"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                            @foreach ($unverified as $u)
                                <tr>
                                    <td class="px-6 py-2 font-mono">{{ $u->email }}</td>
                                    <td class="px-6 py-2">{{ $u->name }}</td>
                                    <td class="px-6 py-2">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs bg-gray-100 dark:bg-white/10">
                                            {{ $u->role?->value ?? '—' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-2 text-gray-500 dark:text-gray-400">
                                        {{ $u->created_at?->diffForHumans() }}
                                    </td>
                                    <td class="px-6 py-2 text-right">
                                        <button
                                            type="button"
                                            wire:click="resendForUser({{ $u->id }})"
                                            class="inline-flex items-center px-2.5 py-1.5 rounded text-xs font-medium bg-amber-500 hover:bg-amber-600 text-white"
                                        >
                                            Resend verify
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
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
