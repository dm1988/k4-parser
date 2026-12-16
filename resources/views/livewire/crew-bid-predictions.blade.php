<div x-data="bidPredictions" class="order-4 col-start-2 min-w-0 max-w-full justify-self-start">
    <button type="button" x-ref="predictionsTrigger" @click="$refs.predictions.showModal()" wire:poll.60s.visible aria-haspopup="dialog" aria-controls="bid-predictions" title="Bid predictions{{ $prediction['stale'] ? ' · Stale shared bids; refresh recommended' : '' }}" class="inline-flex min-h-11 min-w-0 max-w-full shrink-0 items-center gap-1 rounded-full border border-slate-300 bg-white px-2 text-xs font-medium text-[#1B365D] hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 lg:gap-1.5 lg:px-3">
        <x-heroicon-o-chart-bar class="h-4 w-4 shrink-0 text-[#C5A059]" aria-hidden="true" />
        <span class="sr-only">Bid predictions: </span>
        <span class="truncate">@if (! $prediction['available'])Unavailable @elseif ($prediction['likely'])<span class="font-mono font-semibold">{{ $prediction['likely'] }}</span> · Current hold @elseif ($prediction['exhausted']) All full @else Unknown @endif</span>
        @if ($prediction['stale'])<span class="h-1.5 w-1.5 shrink-0 rounded-full bg-amber-500 dark:bg-amber-400" aria-hidden="true"></span><span class="sr-only"> · Stale shared bids; refresh recommended.</span>@endif
    </button>
    @if (($prediction['forecast']['state'] ?? null) === 'pending')<span wire:poll.5s hidden></span>@endif
    <dialog id="bid-predictions" x-ref="predictions" wire:ignore.self aria-labelledby="bid-predictions-title" aria-describedby="bid-predictions-reason" @keydown.escape.stop @click="if ($event.target === $el) $el.close()" @close="$refs.predictionsTrigger.focus()" class="fixed inset-0 m-auto max-h-[80dvh] w-[calc(100%_-_2rem)] max-w-2xl overflow-y-auto rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-950/50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
        <section class="space-y-4 p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 id="bid-predictions-title" class="text-lg font-semibold">Bid predictions</h2>
                <button type="button" autofocus @click="$refs.predictions.close()" aria-label="Close bid predictions" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:hover:bg-slate-800"><x-heroicon-o-x-mark class="h-5 w-5" aria-hidden="true" /></button>
            </div>
            <p class="text-sm font-semibold">{{ $monthLabel }} · B{{ $package->fleet }} · {{ $seat }}</p>
            @if ($prediction['likely'])<p class="font-semibold text-amber-800 dark:text-amber-200">Current hold <span class="font-mono">{{ $prediction['likely'] }}</span></p>@endif
            @include('crew-bids.prediction-summary')
            <p id="bid-predictions-reason" class="text-sm">{{ $prediction['reason'] }}</p>
            @if ($prediction['employee_seniority'] !== null)<p class="font-mono text-xs">Your seniority: {{ $prediction['employee_seniority'] }}</p>@endif
            @if ($prediction['checked_at'])<p class="font-mono text-xs">Shared bids: {{ $prediction['checked_at'] }}{{ $prediction['stale'] ? ' · Stale—refresh recommended' : '' }}</p>@endif
            @if ($prediction['stale'])
                <div class="space-y-2">
                    <a href="{{ route('crew-bids.employees.index', ['package' => $package, 'seat' => $seat]) }}#refresh-shared-bids" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 dark:bg-slate-800"><x-heroicon-o-arrow-path class="h-4 w-4 shrink-0" aria-hidden="true" />Update submitted bids</a>
                    <p class="text-xs text-slate-600 dark:text-slate-300">Refresh shared bids from Kalitta for this package and position.</p>
                </div>
            @endif
            @if ($prediction['seniority_date'])<p class="font-mono text-xs">Seniority list: {{ $prediction['seniority_date'] }}</p>@endif
            @if ($prediction['available'])
                <ul class="flex flex-wrap gap-x-4 gap-y-2 text-xs" aria-label="Prediction color key">
                    <li class="flex items-center gap-1.5"><x-heroicon-o-check-circle class="h-4 w-4 text-emerald-700 dark:text-emerald-400" aria-hidden="true" />Green: positions remain</li>
                    <li class="flex items-center gap-1.5"><x-heroicon-o-exclamation-circle class="h-4 w-4 text-amber-700 dark:text-amber-300" aria-hidden="true" />Amber: current hold or one position of multiple remains</li>
                    <li class="flex items-center gap-1.5"><x-heroicon-o-no-symbol class="h-4 w-4 text-slate-600 dark:text-slate-400" aria-hidden="true" />Slate: no positions remain</li>
                </ul>
                <div class="overflow-x-auto rounded-lg border border-slate-200 focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-700" tabindex="0" role="region" aria-label="Senior projection breakdown">
                    <table class="w-full text-left text-xs">
                        <caption class="p-3 text-left font-semibold">Remaining {{ $seat }} positions after senior projections · all package lines</caption>
                        <thead class="bg-slate-50 dark:bg-slate-800"><tr><th scope="col" class="px-3 py-2">Line</th><th scope="col" class="px-3 py-2">Projection</th><th scope="col" class="px-3 py-2">Remaining / capacity</th><th scope="col" class="px-3 py-2">Senior holds</th></tr></thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                            @foreach ($prediction['lines'] as $id => $projection)
                                <tr><th scope="row" class="px-3 py-2 font-mono">{{ $id }}</th><td class="px-3 py-2">{{ $projection['label'] }}</td><td class="px-3 py-2 font-mono">{{ $projection['remaining'] !== null ? $projection['remaining'].' / '.$projection['capacity'] : 'Unknown' }}</td><td class="px-3 py-2 font-mono">{{ $projection['remaining'] !== null ? count($projection['occupants']) : 'Unknown' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="flex flex-wrap items-end gap-3">
                <a href="{{ route('crew-bids.employees.index', ['package' => $package, 'seat' => $seat]) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-3 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-700">Employee link / shared data</a>
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $prediction['basis'] }}. Projections use your verified employee number, the dated seniority list and {{ $seat }} capacity. These are estimates, not official awards.</p>
        </section>
    </dialog>
    <svg width="0" height="0" class="absolute" aria-hidden="true">
        <symbol id="bid-prediction-likely" viewBox="0 0 24 24"><x-heroicon-o-star /></symbol>
        <symbol id="bid-prediction-limited" viewBox="0 0 24 24"><x-heroicon-o-exclamation-circle /></symbol>
        <symbol id="bid-prediction-available" viewBox="0 0 24 24"><x-heroicon-o-check-circle /></symbol>
        <symbol id="bid-prediction-unavailable" viewBox="0 0 24 24"><x-heroicon-o-no-symbol /></symbol>
        <symbol id="bid-prediction-unknown" viewBox="0 0 24 24"><x-heroicon-o-question-mark-circle /></symbol>
    </svg>
</div>
