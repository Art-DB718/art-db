<x-filament-panels::page>

    {{-- STATUS --}}
    <div class="rounded-xl border border-gray-200 bg-white dark:bg-gray-900 dark:border-gray-800 p-6">
        <p class="text-xs uppercase tracking-wider text-gray-500">Current status</p>
        <div class="mt-2 flex items-center gap-3 flex-wrap">
            <span @class([
                'inline-flex items-center px-3 py-1 rounded-full text-sm font-medium',
                'bg-amber-100 text-amber-800' => $on,
                'bg-emerald-100 text-emerald-800' => ! $on,
            ])>
                {{ $on ? 'On' : 'Off' }}
            </span>
            @if ($on)
                <span class="text-lg font-medium">until {{ $user->support_access_until->format('d. m. Y H:i') }}</span>
            @else
                <span class="text-lg font-medium">Art DB staff cannot see your database</span>
            @endif
        </div>

        <div class="mt-4 space-y-2 text-sm text-gray-600 dark:text-gray-400 max-w-3xl">
            <p>
                Your artworks, prices, contacts, sales, private rooms and documents are visible only to you.
                Art DB administrators cannot open them in the application.
            </p>
            <p>
                If you ask us for help — an import, or a problem we need to look at — you can let support in
                for 24 hours or 7 days. Access ends on its own, you can switch it off at any moment,
                and every time someone from Art DB looks at your records it is listed below.
            </p>
        </div>
    </div>

    {{-- LOG --}}
    <div class="rounded-xl border border-gray-200 bg-white dark:bg-gray-900 dark:border-gray-800 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-800">
            <h2 class="text-base font-semibold">Who looked, and when</h2>
        </div>

        @if ($logs->isEmpty())
            <p class="px-6 py-8 text-sm text-gray-500">Nobody from Art DB has looked at your records.</p>
        @else
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-6 py-3 font-medium">When</th>
                        <th class="px-6 py-3 font-medium">Who</th>
                        <th class="px-6 py-3 font-medium">What</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($logs as $log)
                        <tr>
                            <td class="px-6 py-3 whitespace-nowrap">{{ $log->created_at->format('d. m. Y H:i') }}</td>
                            <td class="px-6 py-3">{{ $log->admin?->name ?? 'Art DB support' }}</td>
                            <td class="px-6 py-3">{{ $log->subject_label }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

</x-filament-panels::page>
