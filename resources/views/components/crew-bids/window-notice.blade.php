@props(['window', 'sandbox', 'locked' => false])
<section data-bid-window="{{ $window->state }}" aria-labelledby="bid-window-title" @class([
    'mt-3 rounded-xl border p-4 text-sm',
    'border-dashed border-[#C5A059] bg-[#C5A059]/10 text-slate-800 dark:text-slate-100' => $sandbox,
    'border-amber-500 bg-amber-50 text-amber-950 dark:bg-amber-400/10 dark:text-amber-100' => ! $sandbox && $window->state === 'closed',
    'border-slate-200 bg-white text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200' => ! $sandbox && $window->state !== 'closed',
])>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 flex-1 basis-72 gap-3">
            @if ($sandbox)
                <x-heroicon-o-beaker class="h-5 w-5 shrink-0" aria-hidden="true" />
            @elseif ($window->state === 'closed')
                <x-heroicon-o-lock-closed class="h-5 w-5 shrink-0" aria-hidden="true" />
            @else
                <x-heroicon-o-clock class="h-5 w-5 shrink-0" aria-hidden="true" />
            @endif
            <div class="min-w-0 space-y-1">
                <h2 id="bid-window-title" class="font-semibold">{{ $sandbox ? 'Sandbox · practice only' : $window->title }}</h2>
                @if ($sandbox)
                    <p>Changes to this list and its preferences aren’t saved, and nothing here is sent to Kalitta. Reloading, leaving or switching packages discards them. Pay adjustments still save to your account.</p>
                    <p class="text-xs">{{ $window->title }}. {{ $window->description }}</p>
                @else
                    <p>{{ $window->description }}</p>
                    @if ($locked)
                        <p>Lines and your saved bid list are hidden, and your bid can’t be changed. Enter sandbox mode to browse and practice with a copy.</p>
                    @endif
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @unless ($locked)<button type="button" wire:click="openComparison" wire:loading.attr="disabled" wire:target="openComparison" aria-haspopup="dialog" aria-controls="submitted-bid-comparison" class="min-h-11 rounded-lg px-3 font-semibold underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50">Check K4</button>@endunless
            @if ($sandbox)
                <button type="button" wire:click="exitSandbox" wire:confirm="Leave the sandbox and discard your practice changes?" wire:loading.attr="disabled" wire:target="exitSandbox" class="min-h-11 rounded-lg bg-[#1B365D] px-4 font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50"><span wire:loading.remove wire:target="exitSandbox">Exit sandbox</span><span wire:loading wire:target="exitSandbox" role="status">Closing…</span></button>
            @elseif ($window->allowsSandbox)
                <button type="button" wire:click="enterSandbox" wire:loading.attr="disabled" wire:target="enterSandbox" class="min-h-11 rounded-lg bg-[#C5A059] px-4 font-semibold text-[#0B0E14] focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50"><span wire:loading.remove wire:target="enterSandbox">Try sandbox mode</span><span wire:loading wire:target="enterSandbox" role="status">Starting…</span></button>
            @endif
        </div>
    </div>
</section>
