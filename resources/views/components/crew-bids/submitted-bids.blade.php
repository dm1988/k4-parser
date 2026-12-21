@props(['bids'])
<section aria-labelledby="submitted-bids-title" class="mt-3 space-y-3 rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h2 id="submitted-bids-title" class="text-base font-semibold">Your submitted bids @if ($bids->rows !== [])<span class="font-mono">({{ count($bids->rows) }})</span>@endif</h2>
            @if ($bids->checkedAt)
                <p class="text-xs text-slate-500 dark:text-slate-400">From {{ $bids->source }} at <time datetime="{{ $bids->checkedAt->toIso8601String() }}" class="font-mono">{{ $bids->checkedAt->utc()->format('Y-m-d H:i') }} UTC</time></p>
            @endif
        </div>
        <button type="button" wire:click="openComparison" wire:loading.attr="disabled" wire:target="openComparison" aria-haspopup="dialog" aria-controls="submitted-bid-comparison" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-3 font-semibold hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:border-slate-600 dark:hover:bg-slate-800"><x-heroicon-o-arrow-path class="h-4 w-4 shrink-0" aria-hidden="true" />Refresh from K4</button>
    </div>
    @if ($bids->warning !== '')<p class="rounded-lg bg-amber-50 p-3 text-amber-900 dark:bg-amber-400/10 dark:text-amber-200">{{ $bids->warning }}. Refresh from K4 before relying on this order.</p>@endif
    @if ($bids->rows !== [])
        <ol class="grid grid-cols-[repeat(auto-fill,minmax(6.5rem,1fr))] gap-2 font-mono" aria-label="Submitted bid order">
            @foreach ($bids->rows as $row)
                <li class="rounded-lg border border-slate-200 px-2.5 py-1.5 dark:border-slate-700"><span class="flex items-center gap-2"><span class="text-xs text-slate-500 dark:text-slate-400">{{ $row['rank'] }}</span><span class="font-semibold">{{ $row['label'] }}</span></span>@if ($row['annotation'] !== '')<span class="block font-sans text-xs text-amber-800 dark:text-amber-300">{{ $row['annotation'] }}</span>@endif</li>
            @endforeach
        </ol>
    @elseif ($bids->checkedAt)
        <p>K4 listed no submitted bids for you.</p>
    @else
        <p>The app hasn’t read your submitted bids for this month yet. Refresh from K4 to load them here.</p>
    @endif
</section>
