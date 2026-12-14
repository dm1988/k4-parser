@props(['viewing' => false, 'syncing' => false, 'idPrefix' => 'portal', 'allowSaved' => true, 'showSecurityHelp' => true])
@php
    $offerConnection = $allowSaved && config('crew_bids.vault.enabled');
    $useSaved = $offerConnection && $connection['unlocked'];
@endphp
<div x-data="{ manual: false }" class="space-y-4">
@if ($showSecurityHelp)
    <div class="flex items-center justify-between gap-3">
        <span class="text-sm font-medium">K4 connection</span>
        <x-crew-bids.security-help :viewing="$viewing" />
    </div>
@endif
@if ($offerConnection)
    @if ($useSaved)
        <p class="text-sm"><span x-show="!manual">Using your saved K4 connection (employee number {{ $connection['hint'] }}).</span><span x-show="manual" x-cloak>Using a one-time login for this action.</span></p>
        <input type="hidden" name="use_saved_credentials" value="1" :disabled="manual">
    @elseif ($connection['connected'])
        <div role="status" class="space-y-3 rounded-lg border border-[#C5A059] p-3">
            <p class="text-sm"><span class="font-semibold">Your saved K4 connection is locked.</span> Unlock it with your app password to use employee number {{ $connection['hint'] }} here. You'll come back to this page.</p>
            <a href="{{ route('crew-bids.connection.index', request()->isMethod('GET') ? ['return' => request()->getRequestUri()] : []) }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#C5A059] px-4 text-sm font-semibold text-[#0B0E14] focus-visible:ring-2 focus-visible:ring-amber-500">Unlock saved connection</a>
        </div>
    @else
        <p class="text-sm"><a href="{{ route('crew-bids.connection.index') }}" class="font-semibold underline">Save a K4 connection</a> to reuse it for predictions, refreshes and bid submissions.</p>
    @endif
    <details class="space-y-3" @toggle="manual = $el.open" @invalid.capture="$el.open = true">
        <summary class="cursor-pointer text-sm font-semibold">{{ $connection['connected'] && ! $useSaved ? 'Or use a login once instead' : 'Use a login once' }}</summary>
@endif
<fieldset @if ($useSaved) disabled :disabled="!manual" @endif class="grid gap-4 sm:grid-cols-2">
    <label for="{{ $idPrefix }}-employee" class="block text-sm font-medium">Employee number
        <input id="{{ $idPrefix }}-employee" name="employee" type="text" inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20" required autocomplete="off" autocapitalize="none" spellcheck="false" data-lpignore="true" data-1p-ignore data-bwignore readonly x-init="$el.value = ''" @focus="$el.removeAttribute('readonly')" @pageshow.window="$el.value = ''; $el.setAttribute('readonly', 'readonly')" class="mt-1 block w-full rounded-lg border-slate-300 focus:border-[#1B365D] focus:ring-[#1B365D] dark:border-slate-700 dark:bg-slate-950">
    </label>
    <label for="{{ $idPrefix }}-password" class="block text-sm font-medium">Kalitta portal password
        <input id="{{ $idPrefix }}-password" name="portal_password" type="password" maxlength="256" required autocomplete="new-password" data-lpignore="true" data-1p-ignore data-bwignore readonly x-init="$el.value = ''" @focus="$el.removeAttribute('readonly')" @pageshow.window="$el.value = ''; $el.setAttribute('readonly', 'readonly')" class="mt-1 block w-full rounded-lg border-slate-300 focus:border-[#1B365D] focus:ring-[#1B365D] dark:border-slate-700 dark:bg-slate-950">
    </label>
</fieldset>
@if ($offerConnection)
    </details>
@endif
</div>
