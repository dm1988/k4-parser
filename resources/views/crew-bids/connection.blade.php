<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold">K4 connection</h1></x-slot>
    <section class="mx-auto my-6 max-w-2xl space-y-5 rounded-xl bg-white p-5 text-slate-900 shadow dark:bg-slate-900 dark:text-slate-100">
        <div class="flex items-center justify-between gap-3">
            <a href="{{ route('crew-bids.index') }}" class="inline-flex min-h-11 items-center underline focus-visible:ring-2 focus-visible:ring-amber-500">Back to K4 Bids</a>
            <x-crew-bids.security-help />
        </div>
        <p role="status" class="font-semibold">{{ $connection['connected'] ? 'Connected · Employee number '.$connection['hint'].' · '.($connection['unlocked'] ? 'Unlocked for this session' : 'Locked') : 'No saved K4 connection' }}</p>
        @if (! config('crew_bids.vault.enabled'))<p role="status" class="text-sm">Saved K4 login reuse is disabled. You can still forget your saved connection.</p>@endif
        @if (session('crew_bid_sync_notice'))<p role="status" class="rounded-lg border border-[#C5A059] p-3 text-sm">{{ session('crew_bid_sync_notice') }}</p>@endif
        @if (session('crew_bid_sync_error'))<p role="alert" class="rounded-lg border border-amber-500 p-3 text-sm">{{ session('crew_bid_sync_error') }}</p>@endif
        @if ($errors->any())<p role="alert" class="rounded-lg border border-amber-500 p-3 text-sm">{{ $errors->first() }}</p>@endif
        @if ($connection['connected'])
            @if ($connection['unlocked'])
                <form method="POST" action="{{ route('crew-bids.connection.lock') }}">
                    @csrf @method('DELETE')
                    <button class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold dark:border-slate-700">Lock this session</button>
                </form>
            @elseif (config('crew_bids.vault.enabled'))
                <form method="POST" action="{{ route('crew-bids.connection.unlock') }}" autocomplete="off" class="space-y-3">
                    @csrf
                    @if ($returnTo)
                        <input type="hidden" name="return" value="{{ $returnTo }}">
                        <p class="text-sm">After unlocking, you'll go back to the page you came from.</p>
                    @endif
                    <label class="block text-sm font-medium">App password<input name="app_password" type="password" required maxlength="1024" autocomplete="current-password" class="mt-1 block w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950"></label>
                    <button class="min-h-11 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500">Unlock K4 connection</button>
                </form>
            @endif
        @endif
        @if (config('crew_bids.vault.enabled'))
        <p class="text-sm">One saved K4 login works across predictions, bid refreshes and submissions. Unlock it with the password you use to sign in to this app.</p>
        <details @if (! $connection['connected']) open @endif class="space-y-4 rounded-lg border border-slate-300 p-4 dark:border-slate-700">
            <summary class="cursor-pointer font-semibold">{{ $connection['connected'] ? 'Update K4 credentials' : 'Connect K4 account' }}</summary>
            <form method="POST" action="{{ route('crew-bids.connection.store') }}" autocomplete="off" class="space-y-4" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <label class="block text-sm font-medium">App password<input name="app_password" type="password" required maxlength="1024" autocomplete="current-password" class="mt-1 block w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950"></label>
                <x-crew-bids.portal-credentials :allow-saved="false" :show-security-help="false" id-prefix="connection" />
                <label class="flex min-h-11 items-start gap-3 text-sm"><input type="checkbox" name="confirmed" value="1" required class="mt-1 rounded border-slate-300">Save my encrypted K4 login on the server. @if ($connection['connected']) Updating replaces my saved connection and locks its other sessions. @endif</label>
                <button :disabled="busy" class="min-h-11 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50"><span x-show="!busy">Verify and save connection</span><span x-show="busy" x-cloak>Verifying with K4…</span></button>
            </form>
        </details>
        @endif
        @if ($connection['connected'])
            <details class="space-y-4 rounded-lg border border-slate-300 p-4 dark:border-slate-700">
                <summary class="cursor-pointer font-semibold">Forget K4 connection</summary>
                <p class="text-sm">Removes the saved connection and revokes its unlocked sessions and queued logins. Your bid lists and existing reports are kept.</p>
                <form method="POST" action="{{ route('crew-bids.connection.destroy') }}" autocomplete="off" class="space-y-3">
                    @csrf @method('DELETE')
                    <label class="block text-sm font-medium">App password<input name="app_password" type="password" required maxlength="1024" autocomplete="current-password" class="mt-1 block w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950"></label>
                    <button class="min-h-11 rounded-lg bg-red-700 px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500">Forget connection</button>
                </form>
            </details>
        @endif
    </section>
</x-app-layout>
