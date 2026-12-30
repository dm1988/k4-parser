<div class="mx-auto max-w-7xl px-3 py-6 sm:px-6" data-crew-bids data-dirty="{{ $dirty ? 'true' : 'false' }}" x-data="crewBidsHeader" @bid-predictions-poll="if (shouldPauseRefresh()) $event.preventDefault()" @bid-projections-updated="bidProjections = $event.detail" @bid-action-failed="$refs.networkError.hidden = false; if ($refs.preferencesNetworkError) $refs.preferencesNetworkError.hidden = false" :data-preferences-dirty="$wire.$dirty(['goals', 'daysOff', 'startCity'])" @keydown.escape.window="if (statusOpen) { $event.preventDefault(); closeStatus(true) } else if ($wire.showPreferences) { $wire.showPreferences = false } else if ($wire.showList) { $event.preventDefault(); closeList() } else if (filtersOpen) { filtersOpen = false; $refs.filtersTrigger?.focus() }">
    <div x-ref="headerStart" aria-hidden="true"></div>
    <header x-ref="workspaceHeader" @focusin="revealHeaderControl($event)" class="sticky top-[var(--crew-bids-mobile-header-top,0px)] z-30 -mx-3 grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-2 border-b border-slate-200 bg-gray-100 px-3 py-2 shadow-sm dark:border-slate-800 dark:bg-gray-950 sm:-mx-6 sm:px-6 lg:top-0 lg:block lg:py-0">
        <div class="contents lg:flex lg:flex-wrap lg:items-center lg:gap-3 lg:py-3" data-bid-command-bar>
            <div class="order-1 col-span-3 flex min-w-0 basis-full flex-wrap items-center gap-2 lg:order-none lg:flex-1 lg:basis-0 lg:gap-3" data-bid-context>
                <h1 class="shrink-0 text-xl font-bold text-[#1B365D] dark:text-amber-200 lg:text-2xl">K4 Bids</h1>
                @if ($packages !== [])
                    <div class="flex w-full min-w-0 max-w-full items-center gap-1 lg:w-auto">
                        <div class="flex w-full min-w-0 items-center rounded-full border border-slate-300 bg-white pe-2 dark:border-slate-700 dark:bg-slate-900 lg:w-auto">
                            <x-crew-bids.context-select id="bid-package" :fleet="$fleet" :groups="$contextGroups" />
                            @if ($package)<span class="shrink-0 rounded-full bg-slate-100 px-2 py-1 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $package->isArchived ? 'Archived' : 'Published' }}</span>@endif
                            @can('manage-crew-bids')<a href="{{ route('filament.admin.resources.bid-packages.index') }}" aria-label="Manage package" title="Manage package" class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:text-slate-400 dark:hover:bg-slate-800"><x-heroicon-o-cog-6-tooth class="h-4 w-4" aria-hidden="true" /></a>@endcan
                            @if ($package)<button type="button" x-ref="packageDetailsTrigger" @click="$refs.packageDetails.showModal()" aria-label="Open package details" aria-haspopup="dialog" aria-controls="bid-package-details" title="Package details" class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:text-slate-400 dark:hover:bg-slate-800"><x-heroicon-o-information-circle class="h-5 w-5" aria-hidden="true" /></button>@endif
                        </div>
                    </div>
                @else
                    @can('manage-crew-bids')<a href="{{ route('filament.admin.resources.bid-packages.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-slate-300 px-3 text-sm focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-600"><x-heroicon-o-cog-6-tooth class="h-4 w-4 shrink-0" aria-hidden="true" /><span>Manage package</span></a>@endcan
                @endif
            </div>
            <div class="contents lg:ms-auto lg:flex lg:max-w-full lg:flex-wrap lg:items-center lg:justify-end lg:gap-3" data-bid-list-actions>
                @if ($notice)<span wire:key="bid-notice-{{ md5($notice) }}" x-data="{ visible: true }" x-show="visible" x-init="setTimeout(() => visible = false, 8000)" class="order-3 col-span-3 min-w-0 text-xs text-slate-600 dark:text-slate-300" role="status" aria-live="polite">{{ $notice }} @if ($undoId)<button type="button" wire:click="undoAdd" class="min-h-11 font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500" wire:loading.attr="disabled" wire:target="undoAdd"><span wire:loading.remove wire:target="undoAdd">Undo addition</span><span wire:loading wire:target="undoAdd" role="status">Undoing…</span></button>@endif</span>@endif
                @unless ($bidLocked)
                <div class="relative order-4 col-start-1 inline-flex min-w-0 max-w-full rounded-xl bg-[#1B365D] text-white dark:bg-slate-800" data-bid-split-control @click.outside="closeStatus()" @focusout="if (! $el.contains($event.relatedTarget)) closeStatus()">
                    <button type="button" x-ref="statusTrigger" @click="toggleStatus()" title="View local save and Kalitta report details" aria-label="View bid list save and submission status" aria-haspopup="dialog" aria-describedby="bid-save-status bid-submission-status" :aria-expanded="statusOpen" aria-controls="bid-status-popover" class="hidden min-h-11 min-w-11 shrink-0 items-center justify-center gap-2 rounded-s-xl border-e border-white/20 px-2 py-1.5 hover:bg-white/10 focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-400 sm:px-3 lg:inline-flex">
                        <span class="relative inline-flex h-6 w-6 shrink-0" :class="{ 'text-emerald-400': cloudState(@js($submissionStatus->state)) === 'synced', 'text-amber-300': cloudState(@js($submissionStatus->state)) === 'pending', 'text-slate-300': cloudState(@js($submissionStatus->state)) === 'unconfirmed' }" aria-hidden="true">
                            <span x-show="cloudState(@js($submissionStatus->state)) !== 'pending'"><x-heroicon-o-cloud class="h-6 w-6" /></span>
                            <span x-cloak x-show="cloudState(@js($submissionStatus->state)) === 'pending'"><x-heroicon-o-cloud-arrow-up class="h-6 w-6" /></span>
                            <span x-cloak x-show="cloudState(@js($submissionStatus->state)) === 'synced'" class="absolute -bottom-0.5 -end-0.5 inline-flex h-3 w-3 items-center justify-center rounded-full bg-emerald-400 text-slate-950 ring-2 ring-[#1B365D] dark:ring-slate-800"><x-heroicon-o-check class="h-2.5 w-2.5" /></span>
                            <span x-cloak x-show="cloudState(@js($submissionStatus->state)) === 'pending'" class="absolute bottom-0 end-0 h-2 w-2 rounded-full bg-amber-300 ring-2 ring-[#1B365D] dark:ring-slate-800" :class="{ 'animate-pulse motion-reduce:animate-none': saveState() === 'saving' || saveState() === 'unsaved' }"></span>
                        </span>
                        <span class="hidden flex-col items-start gap-1 text-[10px] font-medium leading-4 sm:flex">
                            <span class="inline-flex items-center rounded-full px-2" :title="'Local save: ' + saveDescription()" :class="saveState() === 'saved' ? 'bg-emerald-400/15 text-emerald-300' : (saveState() === 'empty' ? 'bg-slate-500/20 text-slate-300' : 'bg-amber-400/15 text-amber-300')">
                                <span x-text="saveBadgeLabel()">{{ $dirty ? 'Unsaved' : ($lastSavedAt ? 'Saved' : 'Not saved') }}</span>
                            </span>
                            <span title="{{ $submissionStatus->description }}" @class(['inline-flex items-center rounded-full px-2', 'bg-amber-400/15 text-amber-300' => $submissionStatus->state === 'changed', 'bg-slate-500/20 text-slate-300' => $submissionStatus->state !== 'changed'])>
                                <span>{{ $submissionStatus->label }}</span>
                            </span>
                        </span>
                        <x-heroicon-o-chevron-down class="hidden h-3 w-3 shrink-0 sm:block" aria-hidden="true" />
                    </button>
                    <button type="button" x-ref="listTrigger" @click="openList($event)" title="Open my bid list" aria-label="Open my bid list ({{ count($selections) }})" :aria-expanded="$wire.showList" aria-controls="bid-list-drawer" class="inline-flex min-h-11 min-w-0 items-center gap-1 rounded-xl px-2 py-2 text-xs font-semibold hover:bg-white/10 focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-400 sm:text-sm lg:gap-2 lg:rounded-e-xl lg:rounded-s-none lg:px-3">
                        <x-heroicon-o-shopping-cart class="h-5 w-5 shrink-0" aria-hidden="true" />
                        <span class="hidden truncate lg:inline">My bid list ({{ count($selections) }})</span><span class="font-mono lg:hidden" aria-hidden="true">{{ count($selections) }}</span>
                    </button>
                    <span id="bid-save-status" class="sr-only" role="status" aria-live="polite" x-text="'Local save: ' + saveDescription() + '. ' + saveHelp()"></span>
                    <span id="bid-submission-status" class="sr-only" role="status" aria-live="polite">{{ $submissionStatus->description }}</span>
                    <section id="bid-status-popover" x-ref="statusPanel" x-show="statusOpen" x-cloak role="dialog" aria-labelledby="bid-status-title" tabindex="-1" class="absolute end-0 top-full z-50 mt-2 max-h-[70dvh] w-80 max-w-[calc(100vw-1.5rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-4 text-start text-slate-900 shadow-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                        <div class="flex items-center justify-between gap-3"><h2 id="bid-status-title" class="text-sm font-semibold">Bid list status</h2><button type="button" @click="closeStatus(true)" aria-label="Close bid list status" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:hover:bg-slate-800"><x-heroicon-o-x-mark class="h-4 w-4" aria-hidden="true" /></button></div>
                        <div class="space-y-1 text-xs">
                            <p class="inline-flex rounded-full px-2 py-0.5 font-semibold" :class="saveState() === 'saved' ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-400/15 dark:text-emerald-300' : (saveState() === 'empty' ? 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' : 'bg-amber-50 text-amber-800 dark:bg-amber-400/15 dark:text-amber-300')" x-text="saveLabel()">Local workspace</p>
                            <p class="text-slate-600 dark:text-slate-300" x-text="saveDescription()"></p>
                            <p x-show="savedTimestamp()" x-cloak class="font-mono text-slate-600 dark:text-slate-300">Last local save: <time :datetime="$wire.lastSavedAt" x-text="savedTimestamp()"></time></p>
                            <p class="text-slate-600 dark:text-slate-300" x-text="saveHelp()"></p>
                        </div>
                        <div class="mt-3 space-y-1 border-t border-slate-200 pt-3 text-xs dark:border-slate-700">
                            <p @class(['inline-flex rounded-full px-2 py-0.5 font-semibold', 'bg-amber-50 text-amber-800 dark:bg-amber-400/15 dark:text-amber-300' => $submissionStatus->state === 'changed', 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' => $submissionStatus->state !== 'changed'])>{{ $submissionStatus->label }}</p>
                            <p class="text-slate-600 dark:text-slate-300">{{ $submissionStatus->description }}</p>
                            @if ($package)<button type="button" wire:click="openComparison" @click="closeStatus()" aria-haspopup="dialog" aria-controls="submitted-bid-comparison" class="min-h-11 font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500">Check submitted bids</button>@endif
                        </div>
                    </section>
                </div>
                @endunless
            </div>
        </div>
        @if ($package && ! $bidLocked)
            <div class="contents text-xs lg:flex lg:flex-wrap lg:items-center lg:gap-2 lg:border-t lg:border-slate-200 lg:py-2 dark:lg:border-slate-800" data-bid-control-toolbar>
                <div class="order-2 col-span-3 flex min-w-0 max-w-full flex-wrap items-center justify-between gap-2 lg:justify-start">
                    <span class="whitespace-nowrap font-mono text-slate-500 dark:text-slate-400" aria-live="polite">@if ($tab === 'trips'){{ count($trips) }} trips @else{{ count($lines) }} matching / {{ $total }}@endif</span>
                    <label for="bid-view" class="sr-only">Bid package view</label>
                    <select id="bid-view" wire:model.change.live="tab" wire:loading.attr="disabled" wire:target="tab" class="min-h-11 w-28 rounded-lg border-slate-300 bg-white py-2 ps-3 pe-8 text-xs font-medium text-slate-600 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                        <option value="flying">Lines</option>
                        <option value="trips">Trips</option>
                        <option value="reserve">Reserve</option>
                    </select>
                </div>
                <div role="group" aria-label="Workspace line controls" class="order-3 col-span-3 grid min-h-11 min-w-0 max-w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-1 rounded-xl border border-slate-300 bg-white p-0.5 dark:border-slate-700 dark:bg-slate-900 lg:flex lg:flex-wrap">
                    <button type="button" x-ref="preferencesTrigger" @click="$wire.showPreferences = true" :aria-expanded="$wire.showPreferences" aria-haspopup="dialog" aria-controls="bid-preferences" aria-describedby="bid-ranking-status" :title="$wire.tab === 'trips' ? 'Ranking preferences inactive in Trips view.' : ($wire.sort === 'best' ? 'Edit preferences for Best match.' : 'Ranking preferences inactive for this sort. Dates off and start city filters still apply.')" class="col-span-2 inline-flex min-h-11 min-w-0 flex-1 basis-40 items-center gap-1.5 rounded-full px-3 focus-visible:ring-2 focus-visible:ring-amber-500 lg:min-h-9 lg:max-w-80" :class="$wire.sort === 'best' && $wire.tab !== 'trips' ? 'bg-[#C5A059]/20 text-[#1B365D] dark:text-amber-200' : 'bg-slate-200/70 text-slate-700 dark:bg-slate-800 dark:text-slate-200'">
                        <span class="inline-flex min-w-0 items-center gap-1.5" :class="{ 'opacity-50': $wire.sort !== 'best' || $wire.tab === 'trips' }">
                            <x-heroicon-o-adjustments-horizontal class="h-4 w-4 shrink-0" aria-hidden="true" /><span class="sr-only">Edit preferences: </span><span class="truncate"><span :class="{ 'line-through': $wire.sort !== 'best' || $wire.tab === 'trips' }">@forelse ($goals as $goal){{ $goalLabels[$goal] ?? $goal }}{{ $loop->last ? '' : ' → ' }}@empty Preferences @endforelse</span> @if ($daysOff !== []) · {{ count($daysOff) }} dates off (UTC)@endif @if ($startCity) · Start {{ $startCity }}@endif</span>
                        </span>
                    </button>
                    <span id="bid-ranking-status" class="sr-only" role="status">@if ($tab === 'trips')Ranking preferences inactive in Trips view.@elseif ($sort !== 'best')Ranking preferences inactive for this sort. Dates off and start city filters still apply.@else Best match uses your selected ranking goals.@endif</span>
                    @if ($tab !== 'trips')
                        <label for="bid-sort" class="sr-only">Sort lines</label>
                        <select id="bid-sort" wire:model.change.live="sort" class="min-h-11 w-full min-w-0 shrink-0 rounded-lg border-0 bg-transparent py-1.5 text-xs focus-visible:ring-2 focus-visible:ring-amber-500 dark:bg-slate-900 lg:min-h-9 lg:w-auto lg:max-w-64">
                            @foreach (\App\Enums\CrewBidSort::cases() as $option)
                                <option value="{{ $option->value }}" @disabled($option === \App\Enums\CrewBidSort::Submitted && ! $submittedOrder->available())>{{ $option === \App\Enums\CrewBidSort::BestMatch && $goals === [] ? 'Line ID (no goals set)' : $option->label() }}</option>
                            @endforeach
                        </select>
                        <button type="button" x-ref="filtersTrigger" @click="filtersOpen = ! filtersOpen" :aria-expanded="filtersOpen" aria-controls="bid-filters" class="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg px-3 font-semibold text-slate-600 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:text-slate-300 dark:hover:bg-slate-800 lg:min-h-9"><x-heroicon-o-funnel class="h-4 w-4" aria-hidden="true" /><span>Filters</span><span class="rounded-full bg-[#C5A059]/15 px-1.5 font-mono">{{ $activeFilterCount }}<span class="sr-only"> active browsing filters</span></span></button>
                    @endif
                </div>
                <livewire:crew-bid-predictions :package-id="$packageId" :seat="$seat" :selections="$selections" :initial-prediction="$prediction" :key="'bid-predictions-'.$packageId.'-'.$seat.'-'.md5(implode(',', $selections))" />
                @if ($tab !== 'trips')
                    <button type="button" wire:click="addMatching" @disabled($unselectedMatchCount === 0) wire:loading.attr="disabled" class="order-4 col-start-3 ms-auto inline-flex min-h-11 shrink-0 items-center gap-1 rounded-lg bg-[#1B365D] px-3 text-xs font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50">
                        <x-heroicon-o-plus wire:loading.remove wire:target="addMatching" class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <x-heroicon-o-arrow-path wire:loading wire:target="addMatching" class="h-4 w-4 shrink-0 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                        <x-crew-bids.bulk-add-label wire:loading.remove wire:target="addMatching" :matches="count($lines)" :unselected="$unselectedMatchCount" compact />
                        <span wire:loading wire:target="addMatching" role="status">Adding…</span>
                    </button>
                @endif
            </div>
            @if ($sort === \App\Enums\CrewBidSort::Submitted->value && $submittedOrder->available())
                <p class="order-3 col-span-3 pb-2 text-xs text-slate-500 dark:text-slate-400" role="status">Submitted order · Kalitta report checked <time datetime="{{ $submittedOrder->checkedAt->toIso8601String() }}">{{ $submittedOrder->checkedAt->utc()->format('Y-m-d H:i:s') }} UTC</time>. This is the last order checked by the app.</p>
            @endif
        @endif
    </header>

    @if ($package)
        <dialog id="bid-package-details" x-ref="packageDetails" wire:ignore.self aria-labelledby="bid-package-details-title" @keydown.escape.stop @click="if ($event.target === $el) $el.close()" @close="$refs.packageDetailsTrigger.focus()" class="fixed inset-0 m-auto max-h-[80dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-950/50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
            <section class="p-5">
                <div class="flex items-center justify-between gap-3"><h2 id="bid-package-details-title" class="text-lg font-semibold">Package details</h2><button type="button" autofocus @click="$refs.packageDetails.close()" aria-label="Close package details" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:hover:bg-slate-800"><x-heroicon-o-x-mark class="h-5 w-5" aria-hidden="true" /></button></div>
                <div class="mt-2 space-y-2 text-sm text-slate-600 dark:text-slate-300"><p>{{ $monthLabel }} · B{{ $package->fleet }} · {{ $seat }} · {{ $package->sourceRevision }}</p><p>{{ count($allLines) }} eligible lines · {{ count($trips) }} imported trips</p>@foreach ($packageCoverage as $source => $present)<p>{{ ucfirst($source) }}: {{ $present ? 'Imported' : 'Not imported' }}</p>@endforeach</div>
                <section class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-700" aria-labelledby="bid-calendar-key-title">
                    <h3 id="bid-calendar-key-title" class="text-sm font-semibold">Calendar key</h3>
                    <ul class="mt-3 grid gap-2 text-xs text-slate-600 dark:text-slate-300 sm:grid-cols-2">
                        <li class="flex items-center gap-2"><span aria-hidden="true" class="h-4 w-4 shrink-0 rounded bg-[#1B365D] dark:bg-blue-300"></span>Flying trip, including layover/rest</li>
                        <li class="flex items-center gap-2"><span aria-hidden="true" class="h-4 w-4 shrink-0 rounded bg-orange-600 dark:bg-orange-400"></span>Reserve</li>
                        <li class="flex items-center gap-2"><span aria-hidden="true" class="h-4 w-4 shrink-0 rounded border border-slate-200 bg-slate-100 dark:border-slate-600 dark:bg-slate-800"></span>Off</li>
                        <li class="flex items-center gap-2"><span aria-hidden="true" class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded bg-amber-200 font-mono text-amber-950">?</span>Unknown activity</li>
                        <li class="flex items-center gap-2 sm:col-span-2"><span aria-hidden="true" class="inline-flex h-6 shrink-0 items-center justify-center rounded-md border border-[#C5A059] bg-amber-50 px-2 font-mono text-xs font-semibold text-[#1B365D] dark:bg-amber-950 dark:text-amber-200">+1</span>Carry-in / transition days into next month (+1 = one day)</li>
                    </ul>
                    <p class="mt-3 text-xs text-slate-600 dark:text-slate-300">Credit <span class="font-mono">h:mm</span> · Block <span class="font-mono">h:mm</span>. Dates and times are UTC.</p>
                </section>
                <section class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-700" aria-labelledby="bid-line-status-key-title">
                    <h3 id="bid-line-status-key-title" class="text-sm font-semibold">Line borders and status icons</h3>
                    <ul class="mt-3 space-y-3 text-xs text-slate-600 dark:text-slate-300">
                        <li class="flex items-center gap-3"><span aria-hidden="true" class="shrink-0 rounded-l border-l-4 border-emerald-500 py-1 pl-2"><x-heroicon-o-check-circle class="h-4 w-4 text-emerald-700 dark:text-emerald-400" /></span><span><strong class="font-semibold">Green · check circle:</strong> Projected available. Positions remain after senior projections.</span></li>
                        <li class="flex items-center gap-3"><span aria-hidden="true" class="shrink-0 rounded-l border-l-4 border-amber-500 py-1 pl-2"><x-heroicon-o-star class="h-4 w-4 text-amber-700 dark:text-amber-300" /></span><span><strong class="font-semibold">Amber · star:</strong> Current hold. Your first projected available choice in your bid order, also labeled in My bid list.</span></li>
                        <li class="flex items-center gap-3"><span aria-hidden="true" class="shrink-0 rounded-l border-l-4 border-amber-500 py-1 pl-2"><x-heroicon-o-exclamation-circle class="h-4 w-4 text-amber-700 dark:text-amber-300" /></span><span><strong class="font-semibold">Amber · exclamation circle:</strong> Only one position remains on a line with multiple positions.</span></li>
                        <li class="flex items-center gap-3"><span aria-hidden="true" class="shrink-0 rounded-l border-l-4 border-slate-600 py-1 pl-2"><x-heroicon-o-no-symbol class="h-4 w-4 text-slate-600 dark:text-slate-400" /></span><span><strong class="font-semibold">Slate · barred circle:</strong> Projected unavailable. Senior projections fill all positions; the card and your bid list show a label.</span></li>
                        <li class="flex items-center gap-3"><span aria-hidden="true" class="shrink-0 rounded-l border-l-4 border-slate-200 py-1 pl-2 dark:border-slate-700"><x-heroicon-o-question-mark-circle class="h-4 w-4 text-slate-500 dark:text-slate-400" /></span><span><strong class="font-semibold">Neutral · question mark:</strong> Prediction unavailable, or no positions for your seat. The icon's label gives the reason.</span></li>
                        <li class="flex items-center gap-3"><span aria-hidden="true" class="h-6 w-7 shrink-0 rounded-l border-l-4 border-[#1B365D] dark:border-blue-300"></span><span><strong class="font-semibold">Blue:</strong> Trips or Line Details is expanded on a card without an active projection color.</span></li>
                    </ul>
                    <p class="mt-3 text-xs text-slate-600 dark:text-slate-300">A neutral border with no status icon means no prediction is available. Projections use your seat, seniority and shared bids; later bids can change them.</p>
                </section>
                <section class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-700" aria-labelledby="bid-usage-guide-title">
                    <h3 id="bid-usage-guide-title" class="text-sm font-semibold">Quick guide</h3>
                    <ol class="mt-3 list-decimal space-y-2 ps-4 text-xs text-slate-600 dark:text-slate-300">
                        <li>Choose Lines, Trips, or Reserve. Use Preferences, Sort, and Filters to compare options.</li>
                        <li>Select a calendar date to inspect its activity. Open Trips or Line Details to see more about a line.</li>
                        <li>Add lines to My bid list, arrange them in your preferred order, then open Review bid when ready.</li>
                    </ol>
                    <p class="mt-3 text-xs text-slate-600 dark:text-slate-300">Saving your list keeps your draft in the app. Submitting to Kalitta is a separate step.</p>
                </section>
                <a href="{{ route('crew-bids.employees.index', ['package' => $package->id, 'seat' => $seat]) }}" class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-semibold hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-700 dark:hover:bg-slate-800"><x-heroicon-o-users class="h-4 w-4" aria-hidden="true" />My predictions / shared data</a>
            </section>
        </dialog>
    @endif

    @if ($bidWindow)
        <x-crew-bids.window-notice :window="$bidWindow" :sandbox="$sandbox" :locked="$bidLocked" />
    @endif
    @if ($submittedBids)
        <x-crew-bids.submitted-bids :bids="$submittedBids" />
    @endif

    <x-crew-bids.pay-editor :editor="$payEditor" />

    @if ($dirty)
    <div class="mt-2 flex flex-wrap gap-3 text-sm" role="status" aria-live="polite">
        <button type="button" wire:click="retrySave" class="font-semibold underline" wire:loading.attr="disabled" wire:target="retrySave"><span wire:loading.remove wire:target="retrySave">Retry save</span><span wire:loading wire:target="retrySave" role="status">Saving…</span></button><button type="button" wire:click="reloadSaved" wire:confirm="Discard local edits and reload saved choices?" class="underline" wire:loading.attr="disabled" wire:target="reloadSaved"><span wire:loading.remove wire:target="reloadSaved">Reload saved choices</span><span wire:loading wire:target="reloadSaved" role="status">Reloading…</span></button>
    </div>
    @endif
    @if ($errors->any())<div role="alert" class="my-3 rounded-lg border border-amber-500 p-3 text-sm text-amber-900 dark:text-amber-200">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <p data-bid-network-error x-ref="networkError" hidden role="alert" class="my-3 rounded-lg border border-amber-500 p-3 text-sm">Request failed. Check your choices and retry the action. <button type="button" wire:click="retrySave" class="min-h-11 underline" wire:loading.attr="disabled" wire:target="retrySave"><span wire:loading.remove wire:target="retrySave">Retry saving preferences</span><span wire:loading wire:target="retrySave" role="status">Saving…</span></button></p>

    @can('manage-crew-bids')
        <section id="bid-package-import" wire:show="showImport" x-cloak class="my-4 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900" aria-label="Manage bid package">
            <h2 class="text-lg font-semibold">Import a bid package</h2>
            <form wire:submit="importSeniority" class="mt-4 space-y-3 border-b border-slate-200 pb-4 dark:border-slate-700">
                <label for="seniority-url" class="block text-sm font-semibold">Update pilot seniority list</label>
                <input id="seniority-url" type="url" wire:model="seniorityUrl" required maxlength="2048" placeholder="https://crewbids.kalittaair.com/hyperlinks/…pdf" class="block w-full rounded-lg text-sm dark:bg-slate-950">
                <p class="text-xs text-slate-500 dark:text-slate-400">Manual updates only. Import the complete dated PDF using its direct Kalitta link. Employee links are preserved.</p>
                <button type="submit" wire:loading.attr="disabled" wire:target="importSeniority" class="min-h-11 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50"><span wire:loading.remove wire:target="importSeniority">Import seniority PDF</span><span wire:loading wire:target="importSeniority" role="status">Importing seniority…</span></button>
                @error('seniorityUrl')<p role="alert" class="text-sm text-amber-800 dark:text-amber-200">{{ $message }}</p>@enderror
            </form>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Lines PDF, Trips PDF and Overview XLSX, up to 12 MB each. Partial packages identify unavailable details.</p>
            <form wire:submit="previewImport" class="mt-4 flex flex-col items-start gap-4">
                <label class="text-sm">Package files<input type="file" wire:model="files" wire:loading.attr="disabled" wire:target="previewImport,publishImport" multiple accept=".pdf,.xlsx" class="mt-1 block max-w-full text-sm"></label>
                <label class="text-sm">Monthly Bid List XLSX (optional)<input type="file" wire:model="monthlyList" wire:loading.attr="disabled" wire:target="previewImport,publishImport" accept=".xlsx" class="mt-1 block max-w-full text-sm"></label>
                <p class="text-xs text-slate-500 dark:text-slate-400">The monthly workbook imports seniority for both fleets.</p>
                @error('monthlyList')<p role="alert" class="text-sm text-amber-800 dark:text-amber-200">{{ $message }}</p>@enderror
                <p wire:loading wire:target="files,monthlyList" role="status" class="text-xs text-slate-500 dark:text-slate-400">Uploading package files…</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Package dates/times are UTC. Blank Overview date cells represent days off.</p>
                <button type="submit" wire:loading.attr="disabled" wire:target="files,monthlyList,previewImport,publishImport" class="min-h-11 rounded-lg bg-[#1B365D] px-4 font-semibold text-white disabled:opacity-50"><span wire:loading.remove wire:target="previewImport">Preview import</span><span wire:loading wire:target="previewImport" role="status">Preparing preview…</span></button>
            </form>
            @if ($draft)
                <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-700">
                    <h3 class="font-semibold">Preview: {{ $draft->package->period }} · B{{ $draft->package->fleet }}</h3>
                    <p class="mt-1 text-sm">{{ $draft->lineCount }} lines · {{ $draft->tripCount }} trips · {{ $draft->package->sourceRevision }}</p>
                    @foreach ($draft->coverage as $source => $present)<p class="text-sm">{{ ucfirst($source) }}: {{ $present ? 'Imported' : 'Not imported' }}</p>@endforeach
                    <button type="button" wire:click="publishImport" wire:loading.attr="disabled" class="mt-3 min-h-11 rounded-lg bg-[#1B365D] px-4 font-semibold text-white" wire:target="files,previewImport,publishImport"><span wire:loading.remove wire:target="publishImport">Publish shared package</span><span wire:loading wire:target="publishImport" role="status">Publishing…</span></button>
                </div>
            @endif
        </section>
    @endcan

    @if ($target && ! $bidLocked)
        <section role="region" aria-label="Review package revision" class="my-4 rounded-xl border border-amber-500 p-4">
            <h2 class="font-semibold">Review revision: {{ $target->sourceRevision }}</h2>
            <ul class="mt-2 space-y-3 text-sm">@forelse ($revisionChanges as $change)<li><p class="font-semibold">{{ $change['id'] }} — {{ $change['status'] }}</p>@foreach ($change['details'] as $detail)<p class="mt-1">{{ $detail }}</p>@endforeach</li>@empty<li>No selected lines to carry forward.</li>@endforelse</ul>
            <div class="mt-3 flex flex-wrap gap-3"><button type="button" wire:click="confirmRevision" class="min-h-11 rounded-lg bg-[#1B365D] px-4 font-semibold text-white" wire:loading.attr="disabled" wire:target="confirmRevision"><span wire:loading.remove wire:target="confirmRevision">Confirm and carry choices forward</span><span wire:loading wire:target="confirmRevision" role="status">Applying…</span></button><button type="button" wire:click="dismissRevision" class="min-h-11 px-3 underline" wire:loading.attr="disabled" wire:target="dismissRevision"><span wire:loading.remove wire:target="dismissRevision">Keep current revision</span><span wire:loading wire:target="dismissRevision" role="status">Keeping revision…</span></button></div>
        </section>
    @elseif ($latest && ! $sandbox && ! $bidLocked)
        <p class="mt-3 text-sm">A newer package revision is available. <button type="button" wire:click="reviewRevision({{ $latest->id }})" class="min-h-11 px-2 font-semibold underline" wire:loading.attr="disabled" wire:target="reviewRevision"><span wire:loading.remove wire:target="reviewRevision">Review changes</span><span wire:loading wire:target="reviewRevision" role="status">Loading changes…</span></button></p>
    @endif

    @if ($package && ! $bidLocked)
        <div wire:show="showPreferences" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 sm:p-6" x-trap.inert.noscroll="$wire.showPreferences && !$wire.showComparison" x-effect="if ($wire.showPreferences && !$wire.showComparison) $nextTick(() => $refs.closePreferences.focus({ preventScroll: true }))" @click.self="$wire.showPreferences = false">
            <section id="bid-preferences" role="dialog" aria-modal="true" aria-labelledby="bid-preferences-title" class="flex h-dvh w-full flex-col overflow-hidden border border-slate-200 bg-white text-slate-900 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 sm:h-auto sm:max-h-[calc(100dvh_-_3rem)] sm:max-w-2xl sm:rounded-xl">
                <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
                    <h2 id="bid-preferences-title" class="text-lg font-semibold">Set preferences</h2>
                    <button type="button" x-ref="closePreferences" @click="$wire.showPreferences = false" aria-label="Close preferences" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:hover:bg-slate-800"><x-heroicon-o-x-mark class="h-5 w-5" aria-hidden="true" /></button>
                </header>
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4">
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Choose goals, then order them. Lower priorities only break ties. Days off and start city exclude nonmatching lines.</p>
                <a href="{{ route('profile.edit') }}#k4-bids-preferences" class="mt-1 inline-flex min-h-11 items-center text-sm underline focus-visible:ring-2 focus-visible:ring-amber-500">Edit default goals in your profile</a>
                <p x-show="$wire.sort !== 'best'" x-cloak class="mt-2 rounded-lg bg-[#C5A059]/15 px-3 py-2 text-sm text-[#1B365D] dark:text-amber-200">Done switches to Best match to apply your ranking preferences.</p>
                <div x-data="bidGoalPreferences(@js($goalLabels))" @bid-goals-changed.debounce.250ms="$wire.$commit()">
                    <fieldset class="mt-3 flex flex-wrap gap-4" @change="$dispatch('bid-goals-changed')"><legend class="mb-2 text-sm font-semibold">1. Choose goals</legend>@foreach ($goalLabels as $value => $label)<label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" wire:model="goals" value="{{ $value }}" class="rounded">{{ $label }}</label>@endforeach</fieldset>
                    <p x-show="$wire.goals.includes('pay')" x-cloak class="mt-2 text-xs text-slate-500 dark:text-slate-400">Maximize pay uses Estimated line value for carry-in lines and Estimated pay for other lines. Complete estimates rank ahead of missing or incomplete estimates when pay is compared.</p>
                    <ol wire:ignore x-sort="sortGoal($item, $el)" class="mt-2 list-decimal space-y-1 ps-6" aria-label="Goal priority order">
                        <template x-for="(goal, index) in $wire.goals" :key="goal">
                            <li x-sort:item="goal" :data-goal="goal">
                                <div class="flex items-center gap-2 text-sm">
                                    <span x-sort:handle aria-hidden="true" class="cursor-grab">⠿</span>
                                    <span x-text="labels[goal]"></span>
                                    <button type="button" x-show="index > 0" x-cloak @click="moveGoal(goal, index - 1)" x-sort:ignore class="min-h-11 rounded px-2 underline focus-visible:ring-2 focus-visible:ring-amber-500" :aria-label="'Move ' + labels[goal] + ' up'">Move up</button>
                                </div>
                            </li>
                        </template>
                    </ol>
                </div>
                <fieldset class="mt-4 max-w-md" @change.debounce.250ms="$wire.$commit()">
                    <legend class="font-semibold text-sm">2. Days to keep off · UTC · {{ $monthLabel }}</legend>
                    <div id="bid-days-off-calendar" class="mt-2 grid grid-cols-7 gap-1">
                        @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $weekday)<span class="text-center text-xs text-slate-500 dark:text-slate-400">{{ $weekday }}</span>@endforeach
                        @for ($offset = 0; $offset < $calendarOffset; $offset++)<span aria-hidden="true"></span>@endfor
                        @foreach ($dates as $date)
                            <label class="relative min-w-0 cursor-pointer" wire:key="bid-day-off-{{ $packageId }}-{{ $date['date'] }}">
                                <input type="checkbox" wire:model="daysOff" value="{{ $date['date'] }}" aria-label="{{ $date['date'] }} UTC, {{ $date['weekday'] }}" @checked(in_array($date['date'], $daysOff, true)) class="peer sr-only">
                                <span class="flex min-h-11 items-center justify-center rounded-lg border border-slate-200 text-sm peer-checked:border-[#1B365D] peer-checked:bg-[#1B365D] peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-amber-500 dark:border-slate-700 dark:peer-checked:border-[#1B365D]">{{ $date['day'] }}</span>
                            </label>
                        @endforeach
                    </div>
                    <button type="button" wire:click="clearDates" class="min-h-11 text-sm underline" wire:loading.attr="disabled" wire:target="clearDates"><span wire:loading.remove wire:target="clearDates">Clear dates</span><span wire:loading wire:target="clearDates" role="status">Clearing…</span></button>
                </fieldset>
                <details class="mt-2 text-sm"><summary class="cursor-pointer py-2 underline">Select a date range</summary><div class="flex flex-wrap items-end gap-2"><label>From (UTC)<input type="date" min="{{ $packageStartDate }}" max="{{ $packageEndDate }}" wire:model="rangeStart" class="block rounded-lg dark:bg-slate-800"></label><label>Through (UTC)<input type="date" min="{{ $packageStartDate }}" max="{{ $packageEndDate }}" wire:model="rangeEnd" class="block rounded-lg dark:bg-slate-800"></label><button type="button" wire:click="addRange" class="min-h-11 px-3 underline" wire:loading.attr="disabled" wire:target="addRange"><span wire:loading.remove wire:target="addRange">Add range</span><span wire:loading wire:target="addRange" role="status">Adding dates…</span></button></div></details>
                <label class="mt-4 block text-sm font-semibold" for="bid-start-city">3. Required start city</label><select id="bid-start-city" wire:model.change.live="startCity" class="mt-1 rounded-lg text-sm dark:bg-slate-800"><option value="">Any start city</option>@foreach ($cities as $city)<option value="{{ $city }}">{{ $city }}</option>@endforeach</select>
                </div>
                <footer class="flex shrink-0 flex-col gap-3 border-t border-slate-200 p-4 dark:border-slate-700">
                    @if ($errors->any())<div role="alert" class="max-h-24 overflow-y-auto rounded-lg border border-amber-500 p-3 text-sm text-amber-900 dark:text-amber-200">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
                    <p x-ref="preferencesNetworkError" hidden role="alert" class="rounded-lg border border-amber-500 p-3 text-sm">Request failed. Your edits are retained. Check your connection and retry.</p>
                    @if ($dirty)<p class="text-xs text-amber-900 dark:text-amber-200">Use Done to retry saving, or close preferences to reload saved choices.</p>@endif
                    <div class="flex items-center justify-between gap-3">
                    <span class="text-xs text-slate-500 dark:text-slate-400" role="status" aria-live="polite"><span wire:loading>Updating…</span><span wire:loading.remove>{{ $dirty ? 'Unsaved changes' : ($revision > 0 ? 'Saved' : '') }}</span></span>
                    <div x-data="bidAction"><button type="button" @click.debounce.250ms="run(() => $wire.finishSetup())" :disabled="pending" wire:loading.attr="disabled" wire:target="finishSetup" class="min-h-11 rounded-lg bg-[#1B365D] px-4 font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50"><span x-show="! pending">{{ $initialized ? 'Done' : 'Skip setup and browse' }}</span><span x-show="pending" x-cloak role="status">Saving preferences…</span></button></div>
                    </div>
                </footer>
            </section>
        </div>
        @if ($tab === 'trips')
            <section class="mt-4 space-y-3" aria-label="Trips">
                @forelse ($trips as $trip)
                    <details wire:key="trip-{{ $trip['id'] }}" class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900"><summary class="cursor-pointer text-sm"><span class="font-mono font-bold">{{ $trip['id'] }} · {{ $trip['start_city'] }}–{{ $trip['end_city'] }}</span> · {{ $trip['start_date'] }}–{{ $trip['end_date'] }} UTC</summary><p class="mt-2 text-sm">@if (filled($trip['report'] ?? null))Report {{ $trip['report'] }} UTC @endif @if (filled($trip['release'] ?? null))Release {{ $trip['release'] }} UTC @endif</p><ul class="mt-2 space-y-1 text-sm">@foreach ($trip['legs'] as $leg)<li class="font-mono">{{ $leg['date'] }} · {{ $leg['origin'] }}–{{ $leg['destination'] }} · {{ $leg['departure'] }}–{{ $leg['arrival'] }} UTC{{ $leg['deadhead'] ? ' · Deadhead' : '' }}</li>@endforeach</ul></details>
                @empty<p class="rounded-xl border border-slate-200 p-5 dark:border-slate-700">Trips file not imported or no supported trip details were found. @can('manage-crew-bids')Use Manage package to import Trips.@else An admin can update this package.@endcan</p>@endforelse
            </section>
        @else
            <div id="bid-filters" x-show="filtersOpen" x-cloak class="mb-3 flex flex-col gap-3" role="region" aria-label="Line filters">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-xs">
                    <p class="min-w-0 text-slate-600 dark:text-slate-300" role="status">{{ $activeFilterSummary }}</p>
                    <button type="button" wire:click="resetFilters" class="min-h-11 shrink-0 rounded-lg px-2 font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500" wire:loading.attr="disabled" wire:target="resetFilters"><span wire:loading.remove wire:target="resetFilters">Reset filters</span><span wire:loading wire:target="resetFilters" role="status">Resetting…</span></button>
                </div>
                <div class="grid gap-3 lg:grid-cols-3">
                    <x-crew-bids.filter-group label="Credit & crew" :summary="$filterSummaries['credit']" clear-action="clearCreditFilters" clear-label="Clear credit" wire:key="bid-credit-filters">
                        <label for="bid-minimum-credit" class="font-semibold">Min credit (h)</label>
                        <div class="flex flex-wrap gap-2" role="group" aria-label="Quick minimum credit">
                            @foreach ([64, 70, 80] as $hours)
                                <button type="button" @click="$wire.$set('minimumCredit', {{ $hours }})" :aria-pressed="$wire.minimumCredit === {{ $hours }}" :class="$wire.minimumCredit === {{ $hours }} ? 'border-[#C5A059] bg-[#C5A059]/15 text-[#1B365D] dark:text-amber-200' : 'border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300'" aria-label="Set minimum credit to {{ $hours }} hours" wire:loading.attr="disabled" wire:target="minimumCredit" class="min-h-11 rounded-full border px-3 font-mono font-semibold focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50">{{ $hours }}h</button>
                            @endforeach
                        </div>
                        <input id="bid-minimum-credit" type="number" min="0" max="300" wire:model.live.debounce.400ms="minimumCredit" aria-describedby="bid-minimum-credit-error" aria-invalid="{{ $errors->has('minimumCredit') ? 'true' : 'false' }}" class="min-h-11 w-full rounded-lg text-sm focus-visible:ring-2 focus-visible:ring-amber-500 dark:bg-slate-900">
                        <p id="bid-minimum-credit-error" class="text-amber-800 empty:hidden dark:text-amber-300">@error('minimumCredit'){{ $message }}@enderror</p>
                    </x-crew-bids.filter-group>
                    <x-crew-bids.filter-group label="Work pattern" :summary="$filterSummaries['work_pattern']" clear-action="clearWorkPatternFilters" clear-label="Clear work pattern" wire:key="bid-work-pattern-filters">
                        <label for="bid-minimum-days-off" class="font-semibold">Min days off</label>
                        <div class="flex flex-wrap gap-2" role="group" aria-label="Quick minimum days off">
                            @foreach ([14, 15, 16] as $days)
                                <button type="button" @click="$wire.$set('minimumDaysOff', {{ $days }})" :aria-pressed="$wire.minimumDaysOff === {{ $days }}" :class="$wire.minimumDaysOff === {{ $days }} ? 'border-[#C5A059] bg-[#C5A059]/15 text-[#1B365D] dark:text-amber-200' : 'border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300'" aria-label="Set minimum days off to {{ $days }} days" wire:loading.attr="disabled" wire:target="minimumDaysOff" class="min-h-11 rounded-full border px-3 font-mono font-semibold focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50">{{ $days }} days</button>
                            @endforeach
                        </div>
                        <input id="bid-minimum-days-off" type="number" min="0" max="31" wire:model.live.debounce.400ms="minimumDaysOff" aria-describedby="bid-minimum-days-off-error" aria-invalid="{{ $errors->has('minimumDaysOff') ? 'true' : 'false' }}" class="min-h-11 w-full rounded-lg text-sm focus-visible:ring-2 focus-visible:ring-amber-500 dark:bg-slate-900">
                        <p id="bid-minimum-days-off-error" class="text-amber-800 empty:hidden dark:text-amber-300">@error('minimumDaysOff'){{ $message }}@enderror</p>
                    </x-crew-bids.filter-group>
                    <x-crew-bids.filter-group label="Airports" :summary="$filterSummaries['airports']" clear-action="clearLayoverFilters" clear-label="Clear airports" wire:key="bid-airport-filters">
                        <label for="bid-layover-city" class="font-semibold">Layover airport</label>
                        <select id="bid-layover-city" wire:model.change.live="layoverCity" aria-describedby="bid-layover-city-error" aria-invalid="{{ $errors->has('layoverCity') ? 'true' : 'false' }}" class="min-h-11 w-full rounded-lg font-mono text-sm focus-visible:ring-2 focus-visible:ring-amber-500 dark:bg-slate-900"><option value="">Any layover airport</option>@foreach ($layoverCities as $city)<option value="{{ $city }}">{{ $city }}</option>@endforeach</select>
                        <p id="bid-layover-city-error" class="text-amber-800 empty:hidden dark:text-amber-300">@error('layoverCity'){{ $message }}@enderror</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="$wire.$toggle('extendedLayoversOnly')" :aria-pressed="$wire.extendedLayoversOnly" :class="$wire.extendedLayoversOnly ? 'border-[#C5A059] bg-[#C5A059]/15 text-[#1B365D] dark:text-amber-200' : 'border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300'" class="min-h-11 rounded-full border px-3 font-semibold focus-visible:ring-2 focus-visible:ring-amber-500">24h+ layover</button>
                            <button type="button" @click="$wire.$toggle('avoidShortLayovers')" :aria-pressed="$wire.avoidShortLayovers" :class="$wire.avoidShortLayovers ? 'border-[#C5A059] bg-[#C5A059]/15 text-[#1B365D] dark:text-amber-200' : 'border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300'" class="min-h-11 rounded-full border px-3 font-semibold focus-visible:ring-2 focus-visible:ring-amber-500">Avoid under 10h</button>
                        </div>
                        @if ($filterSummaries['airports'] !== [])
                            <p class="text-slate-500 dark:text-slate-400">Matching layovers are outlined in gold in the trip timeline. Avoid under 10h applies to every airport and requires complete connection data. Your bid list keeps its order.</p>
                        @elseif ($layoverCities === [])
                            <p class="text-slate-500 dark:text-slate-400">No connected layover data is available for these lines.</p>
                        @endif
                    </x-crew-bids.filter-group>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <label class="flex min-h-11 items-center gap-2"><input type="checkbox" wire:model.change.live="selectedOnly" class="rounded focus-visible:ring-2 focus-visible:ring-amber-500">Selected only</label>
                </div>
            </div>
            <p wire:loading.delay wire:target="tab,sort,daysOff,goals,startCity,minimumCredit,minimumDaysOff,layoverCity,extendedLayoversOnly,avoidShortLayovers,selectedOnly,changeContext,resetFilters,clearCreditFilters,clearWorkPatternFilters,clearLayoverFilters,clearDates,addRange" role="status" class="mb-2 text-xs text-slate-500 dark:text-slate-400">Updating matching lines…</p>
            <section class="space-y-3 pt-3" aria-label="Available lines" wire:loading.class="opacity-60" wire:target="tab,sort,daysOff,goals,startCity,minimumCredit,minimumDaysOff,layoverCity,extendedLayoversOnly,avoidShortLayovers,selectedOnly,changeContext,resetFilters,clearCreditFilters,clearWorkPatternFilters,clearLayoverFilters,clearDates,addRange">
                @forelse ($lineCards as $line)<x-crew-bids.line :line="$line" :prediction="$cardProjections[$line->id] ?? null" :pay-breakdown-version="$payBreakdownVersion" :timeline-version="$timelineVersion" wire:key="bid-line-{{ $packageId }}-{{ $seat }}-{{ $line->id }}" />
                @empty<div class="rounded-xl border border-slate-200 p-5 dark:border-slate-700"><p>No lines match these filters.</p><button type="button" wire:click="resetFilters" class="min-h-11 font-semibold underline" wire:loading.attr="disabled" wire:target="resetFilters"><span wire:loading.remove wire:target="resetFilters">Reset filters</span><span wire:loading wire:target="resetFilters" role="status">Resetting…</span></button></div>@endforelse
            </section>
        @endif
    @elseif (! $package)
        <section class="my-8 rounded-xl border border-slate-200 bg-white p-8 text-center dark:border-slate-700 dark:bg-slate-900"><h2 class="text-lg font-semibold">No bid package available yet</h2><p class="mt-2 text-sm text-slate-500 dark:text-slate-400">@can('manage-crew-bids')Open Manage package to import and publish a bid package.@else An admin will publish packages here when available.@endcan</p><p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Showing B{{ $fleet }} only. <a href="{{ route('profile.edit') }}#k4-bids-preferences" class="inline-flex min-h-11 items-center font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500">Change fleet</a></p></section>
    @endif

    @unless ($bidLocked)
        <div id="bid-list-drawer" wire:show="showList" x-cloak class="fixed inset-0 z-50 bg-black/40" x-trap.inert.noscroll="$wire.showList && !$wire.showComparison" x-effect="if ($wire.showList && !$wire.showComparison) $nextTick(() => $refs.closeList.focus({ preventScroll: true }))" @click.self="closeList()">
            <section role="dialog" aria-modal="true" aria-labelledby="bid-list-title" class="absolute inset-0 flex flex-col bg-white text-slate-900 dark:bg-slate-950 dark:text-slate-100 sm:start-auto sm:w-full sm:max-w-xl">
                <header class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-3 py-2 dark:border-slate-700">
                    @if ($showReview)
                        <button type="button" wire:click="$set('showReview', false)" wire:loading.attr="disabled" class="inline-flex min-h-11 items-center gap-1 rounded-lg text-sm font-semibold focus-visible:ring-2 focus-visible:ring-amber-500"><x-heroicon-o-chevron-left class="size-4" aria-hidden="true" />Back</button>
                    @endif
                    <h2 id="bid-list-title" class="text-base font-semibold sm:text-lg">{{ $sandbox ? ($showReview ? 'Review practice bid' : 'Practice bid list') : ($showReview ? 'Review bid' : 'My bid list') }} ({{ count($selections) }})</h2>
                    <div class="flex items-center gap-1">
                        @unless ($showReview)
                            <button type="button" wire:click="toggleListEditMode" aria-pressed="{{ $editingList ? 'true' : 'false' }}" aria-controls="bid-list-items" @disabled($selections === [] && ! $editingList) wire:loading.attr="disabled" class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-slate-300 px-2 text-sm font-semibold hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:border-slate-600 dark:hover:bg-slate-800">{{ $editingList ? 'Done' : 'Select multiple' }}</button>
                        @endunless
                        <button x-ref="closeList" type="button" @click="closeList()" aria-label="Close bid list" class="inline-flex min-h-11 items-center gap-1.5 rounded-lg min-w-11 justify-center text-sm font-semibold hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:hover:bg-slate-800"><x-heroicon-o-x-mark class="h-5 w-5 shrink-0" aria-hidden="true" /></button>
                    </div>
                </header>
                @if ($editingList && ! $showReview)
                    <section aria-label="Bid list bulk actions" wire:transition class="shrink-0 space-y-2 border-b border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-700 dark:bg-slate-900">
                        <div class="flex flex-wrap items-center gap-3 text-sm">
                            <p role="status" aria-live="polite" class="me-auto font-mono font-semibold" x-text="$wire.checkedSelections.length + ' selected'">{{ count($checkedSelections) }} selected</p>
                            <button type="button" @click="$wire.$set('checkedSelections', [...$wire.selections], false)" wire:loading.attr="disabled" class="min-h-11 rounded-lg px-2 font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50">Select all</button>
                            <button type="button" @click="$wire.$set('checkedSelections', [], false)" wire:loading.attr="disabled" :disabled="$wire.checkedSelections.length === 0" class="min-h-11 rounded-lg px-2 font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50">Deselect all</button>
                        </div>
                        <div class="grid grid-cols-3 gap-2 text-xs sm:text-sm">
                            <button type="button" wire:click="moveCheckedToTop" wire:loading.attr="disabled" :disabled="$wire.checkedSelections.length === 0" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2 py-2 font-semibold focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:border-slate-600 dark:bg-slate-800"><x-heroicon-o-arrow-up class="h-4 w-4 shrink-0" aria-hidden="true" /><span>Move to top</span></button>
                            <button type="button" wire:click="moveCheckedToBottom" wire:loading.attr="disabled" :disabled="$wire.checkedSelections.length === 0" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2 py-2 font-semibold focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:border-slate-600 dark:bg-slate-800"><x-heroicon-o-arrow-down class="h-4 w-4 shrink-0" aria-hidden="true" /><span>Move to bottom</span></button>
                            <button type="button" wire:click="removeChecked" wire:confirm="Remove the selected choices from your bid list?" wire:loading.attr="disabled" :disabled="$wire.checkedSelections.length === 0" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2 py-2 font-semibold text-rose-700 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:border-slate-600 dark:bg-slate-800 dark:text-rose-300"><x-heroicon-o-trash class="h-4 w-4 shrink-0" aria-hidden="true" /><span>Remove selected</span></button>
                        </div>
                        <p wire:loading wire:target="moveCheckedToTop,moveCheckedToBottom,removeChecked" role="status" class="text-xs text-slate-600 dark:text-slate-300">Saving selected choices…</p>
                        @error('workspace')<p role="alert" class="text-sm text-amber-800 dark:text-amber-300">{{ $message }}</p>@enderror
                        @if ($errors->has('checkedSelections') || $errors->has('checkedSelections.*'))<p role="alert" class="text-sm text-amber-800 dark:text-amber-300">{{ $errors->first('checkedSelections') ?: $errors->first('checkedSelections.*') }}</p>@endif
                    </section>
                @endif
                <div wire:key="bid-content-{{ $showReview ? 'review' : 'edit' }}" class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-4">
                    @if ($package)<p class="text-sm">{{ $monthLabel }} · B{{ $package->fleet }} · {{ $seat }}</p>@endif
                    @if ($notice !== '')<p role="status" class="text-sm text-slate-600 dark:text-slate-300">{{ $notice }}</p>@endif
                    <section aria-label="Local save and Kalitta submission status" class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1 py-1">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="inline-flex h-4 w-4 shrink-0" aria-hidden="true">
                                    <x-heroicon-o-document-check x-cloak x-show="saveState() === 'saved'" class="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                    <x-heroicon-o-document-text x-cloak x-show="saveState() === 'empty'" class="h-4 w-4 text-slate-500 dark:text-slate-400" />
                                    <x-heroicon-o-arrow-path x-cloak x-show="saveState() === 'saving'" class="h-4 w-4 animate-spin text-amber-600 motion-reduce:animate-none dark:text-amber-300" />
                                    <x-heroicon-o-exclamation-triangle x-cloak x-show="saveState() === 'unsaved'" class="h-4 w-4 text-amber-600 dark:text-amber-300" />
                                </span>
                                <span class="font-semibold" x-text="saveLabel()">Local save</span>
                            </span>
                            @if ($package)
                                @php($checkFailed = ($personalRefresh['state'] ?? null) === 'failed')
                                <button type="button" wire:click="openComparison" aria-haspopup="dialog" aria-controls="submitted-bid-comparison" wire:loading.attr="disabled"
                                    @class(['inline-flex min-h-11 items-center gap-1 rounded font-semibold underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-amber-500',
                                        'text-red-700 dark:text-red-400' => $checkFailed,
                                        'text-emerald-700 dark:text-emerald-400' => ! $checkFailed && $submissionStatus->state === 'matched',
                                        'text-amber-800 dark:text-amber-300' => ! $checkFailed && $submissionStatus->state === 'changed',
                                    ])>
                                    {{ $checkFailed ? 'K4 check failed' : match ($submissionStatus->state) {
                                        'matched' => 'Matches K4',
                                        'changed' => 'Differs from K4',
                                        default => 'K4 not checked',
                                    } }}
                                    <span class="sr-only">Compare with K4</span>
                                    <x-heroicon-o-chevron-right class="size-4" aria-hidden="true" />
                                </button>
                            @endif
                            <button type="button" x-cloak x-show="saveState() === 'unsaved' && ! $wire.$get('dirty')" wire:click="retrySave" wire:loading.attr="disabled" wire:target="retrySave" class="min-h-11 font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500">Retry local save</button>
                        </div>
                        <details data-block-bid-refresh x-data class="relative shrink-0 text-start open:z-20" @click.outside="$el.open = false" @keydown.escape.stop="if ($el.open) { $event.preventDefault(); $el.open = false; $refs.statusHelpTrigger.focus() }">
                            <summary x-ref="statusHelpTrigger" aria-label="Explain local save and K4 check status" title="Save and K4 check details" class="inline-flex min-h-11 min-w-11 cursor-pointer list-none items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:text-slate-400 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden"><x-heroicon-o-question-mark-circle class="h-5 w-5" aria-hidden="true" /></summary>
                            <div role="note" tabindex="0" aria-label="Save and K4 check details" class="absolute end-0 top-full z-20 mt-1 max-h-[60dvh] w-80 max-w-[calc(100vw-3rem)] space-y-3 overflow-y-auto overscroll-contain rounded-xl border border-slate-200 bg-white p-4 text-sm leading-relaxed text-slate-700 shadow-xl focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                                <div class="space-y-1"><p class="font-semibold" x-text="saveLabel()">Local save</p><p x-text="saveDescription()"></p><p x-text="saveHelp()"></p></div>
                                <div class="space-y-1 border-t border-slate-200 pt-3 dark:border-slate-700"><p class="font-semibold">{{ $submissionStatus->label }}</p><p>{{ $submissionStatus->description }}</p>
                                    @if ($package && config('crew_bids.submission.enabled'))<p>Choose Review bid, then Continue to submission to compare and confirm your bid.</p>@endif
                                </div>
                            </div>
                        </details>
                    </section>
                    @if ($sandbox)
                        <p class="flex items-center gap-2 rounded-lg border border-dashed border-[#C5A059] bg-[#C5A059]/10 px-3 py-2 text-sm"><x-heroicon-o-beaker class="h-4 w-4 shrink-0" aria-hidden="true" />Sandbox: this list isn’t saved or sent to Kalitta.</p>
                    @endif
                    @if ($sandboxSubmitted)
                        <section role="status" aria-label="Practice submission result" class="space-y-1 rounded-lg border border-slate-300 bg-slate-50 p-3 text-sm dark:border-slate-700 dark:bg-slate-900">
                            <p class="font-semibold">Practice submission complete</p>
                            <p>{{ count($selections) }} {{ Str::plural('choice', count($selections)) }} would go to Kalitta in the order below. Nothing was sent, and your real bid is unchanged.</p>
                        </section>
                    @endif
                    @if ($showReview)
                        <p class="text-sm text-slate-500 dark:text-slate-400">Review your preferences in priority order. Copying does not submit your bid.</p>
                        @foreach ($selected as $line)
                            @foreach ($line['warnings'] as $warning)
                                <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200"><strong>{{ $line['id'] }}</strong> · {{ $warning }}</p>
                            @endforeach
                        @endforeach
                        <textarea id="bid-copy-text" readonly rows="{{ max(1, min(12, count($selections))) }}" aria-label="Numbered bid list for copying" class="w-full resize-none rounded-lg border-slate-400 font-mono text-base leading-7 dark:bg-slate-900">{{ $copyText }}</textarea>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-bid-copy wire:loading.attr="disabled" :disabled="hasUnsavedChanges() || $wire.selections.length === 0" class="min-h-11 flex-1 rounded-lg border border-slate-400 px-2 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50" @disabled($selections === [])>Copy bid list</button>
                            @if ($aiPrompt !== null)
                                <button x-ref="aiPromptTrigger" type="button" @click="$refs.aiPromptDialog.showModal()" aria-haspopup="dialog" aria-controls="bid-ai-prompt" wire:loading.attr="disabled" wire:target="move,remove,clearList,addMatching,undoAdd,retrySave,moveCheckedToTop,moveCheckedToBottom,removeChecked" :disabled="hasUnsavedChanges()" class="inline-flex flex-1 justify-center min-h-11 items-center gap-2 rounded-lg border border-slate-400 px-2 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:text-slate-100">Generate AI prompt</button>
                            @endif
                            <span data-bid-copy-status role="status" class="w-full text-sm empty:hidden"></span>
                        </div>
                        @if ($aiPrompt !== null)
                            <dialog id="bid-ai-prompt" x-ref="aiPromptDialog" wire:ignore.self aria-labelledby="bid-ai-prompt-title" @keydown.escape.stop @click="if ($event.target === $el) $el.close()" @close="$refs.aiPromptTrigger.focus()" class="fixed inset-0 m-auto max-h-[80dvh] w-[calc(100%_-_2rem)] max-w-2xl overflow-y-auto rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-950/50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                                <section class="space-y-4 p-5">
                                    <div class="flex items-center justify-between gap-3"><h3 id="bid-ai-prompt-title" class="text-lg font-semibold">AI form prompt</h3><button type="button" @click="$refs.aiPromptDialog.close()" aria-label="Close AI form prompt" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-amber-500 dark:hover:bg-slate-800"><x-heroicon-o-x-mark class="h-5 w-5" aria-hidden="true" /></button></div>
                                    <p class="text-sm text-slate-600 dark:text-slate-300">Copy this into your browser agent while on the bid form. Check the filled values before submitting.</p>
                                    <textarea id="bid-ai-prompt-text" readonly rows="10" aria-label="AI prompt for filling the bid form" class="w-full rounded-lg border border-slate-300 bg-slate-50 font-mono text-sm focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-700 dark:bg-slate-950">{{ $aiPrompt }}</textarea>
                                    <div><button type="button" data-bid-copy data-bid-copy-target="bid-ai-prompt-text" wire:loading.attr="disabled" wire:target="move,remove,clearList,addMatching,undoAdd,retrySave,moveCheckedToTop,moveCheckedToBottom,removeChecked" :disabled="hasUnsavedChanges()" class="min-h-11 rounded-lg bg-[#1B365D] px-4 font-semibold text-white disabled:opacity-50">Copy AI prompt</button><span data-bid-copy-status role="status" class="ms-2 text-sm"></span></div>
                                </section>
                            </dialog>
                        @elseif ($selections !== [])
                            <p class="text-sm text-amber-800 dark:text-amber-300">An AI form prompt is unavailable because this list has an unavailable, invalid, or repeated portal line number.</p>
                        @endif
                    @else
                        <p wire:loading wire:target="move,remove,clearList,addMatching,undoAdd,moveCheckedToTop,moveCheckedToBottom,removeChecked" role="status" class="mb-2 text-xs text-slate-500 dark:text-slate-400">Saving bid list…</p>
                        @if (! $editingList && count($selected) > 1)<p class="hidden text-xs text-slate-600 pointer-coarse:block dark:text-slate-300">Hold <span aria-hidden="true">⠿</span><span class="sr-only">the handle</span> to drag, or use Move.</p>@endif
                        {{-- Livewire only looks for handles once, so a list that starts empty must name its handle here. The touch delay keeps swipes scrolling. --}}
                        <ol id="bid-list-items" wire:key="bid-list-{{ $packageId }}-{{ $editingList ? 'select' : 'sort' }}" @unless($editingList) wire:sort="move" x-sort:config="{ handle: '[data-bid-drag-handle]', delay: 250, delayOnTouchOnly: true, touchStartThreshold: 5 }" @endunless class="space-y-2" wire:loading.class="opacity-60" wire:target="move,remove,clearList,addMatching,undoAdd,moveCheckedToTop,moveCheckedToBottom,removeChecked">
                            @forelse ($selected as $index => $line)
                                <li wire:key="rank-{{ $packageId }}-{{ $line['id'] }}" @unless($editingList) wire:sort:item="{{ $line['id'] }}" @endunless data-prediction-state="{{ $cardProjections[$line['id']]['state'] ?? 'none' }}" :data-prediction-state="lineProjection(@js($line['id']), @js($cardProjections[$line['id']] ?? null)).state" class="group/bid-choice rounded-lg border border-slate-200 p-3 transition-colors [&.sortable-chosen]:border-[#C5A059] [&.sortable-chosen]:bg-[#C5A059]/10 motion-reduce:transition-none dark:border-slate-700" @if($editingList) :class="{ 'border-[#C5A059] bg-[#C5A059]/10 dark:border-[#C5A059]': $wire.checkedSelections.includes(@js($line['id'])) }" @endif>
                                    <div class="flex flex-wrap items-center gap-2 text-sm">
                                        @if ($editingList)
                                            <label class="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center"><input type="checkbox" wire:model="checkedSelections" value="{{ $line['id'] }}" aria-label="Select {{ $line['id'] }} for bulk actions" wire:loading.attr="disabled" class="h-5 w-5 rounded border-slate-400 text-[#1B365D] focus:ring-amber-500 dark:border-slate-500 dark:bg-slate-800 dark:checked:bg-[#C5A059]"></label>
                                        @else
                                            <span wire:sort:handle data-bid-drag-handle class="inline-flex size-11 shrink-0 cursor-grab touch-manipulation select-none [-webkit-touch-callout:none] items-center justify-center text-xl text-slate-500 dark:text-slate-400" aria-hidden="true">⠿</span>
                                        @endif
                                        <span class="font-mono text-lg font-bold">{{ $index + 1 }}. {{ $line['id'] }}</span>
                                        @unless ($editingList)
                                            <details data-block-bid-refresh class="ms-auto"><summary class="min-h-11 min-w-11 cursor-pointer rounded-lg px-2 py-3 underline focus-visible:ring-2 focus-visible:ring-amber-500">Move</summary><div class="flex flex-wrap gap-2">
                                                @if ($index > 0)<button type="button" wire:click="move('{{ $line['id'] }}', {{ $index - 1 }})" class="min-h-11 min-w-11 rounded-lg px-2 underline focus-visible:ring-2 focus-visible:ring-amber-500" aria-label="Move {{ $line['id'] }} up" wire:loading.attr="disabled" wire:target="move"><span wire:loading.remove wire:target="move">Up</span><span wire:loading wire:target="move" role="status">Saving order…</span></button>@endif
                                                @if ($index < count($selected) - 1)<button type="button" wire:click="move('{{ $line['id'] }}', {{ $index + 1 }})" class="min-h-11 min-w-11 rounded-lg px-2 underline focus-visible:ring-2 focus-visible:ring-amber-500" aria-label="Move {{ $line['id'] }} down" wire:loading.attr="disabled" wire:target="move"><span wire:loading.remove wire:target="move">Down</span><span wire:loading wire:target="move" role="status">Saving order…</span></button>@endif
                                                <label class="flex items-center gap-2 text-xs">Position<select wire:change="move('{{ $line['id'] }}', $event.target.value)" wire:loading.attr="disabled" wire:target="move" class="min-h-11 rounded-lg text-base dark:bg-slate-800 sm:text-sm">@foreach ($selected as $position => $choice)<option value="{{ $position }}" @selected($position === $index)>{{ $position + 1 }}</option>@endforeach</select></label>
                                            </div></details>
                                            <button type="button" wire:click="remove('{{ $line['id'] }}')" aria-label="Remove {{ $line['id'] }}" class="min-h-11 min-w-11 rounded-lg px-2 underline focus-visible:ring-2 focus-visible:ring-amber-500" wire:loading.attr="disabled" wire:target="remove"><span wire:loading.remove wire:target="remove">Remove</span><span wire:loading wire:target="remove" role="status">Removing…</span></button>
                                        @can('use-pilot-schedule')<a href="{{ route('schedule.imports.bid-line', ['package' => $packageId, 'line' => $line['id']]) }}" data-add-line-to-schedule="{{ $line['id'] }}" aria-label="Add {{ $line['id'] }} to my schedule" class="inline-flex min-h-11 items-center px-2 underline">Add to schedule</a>@endcan
                                        @endunless
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs tabular-nums text-slate-600 dark:text-slate-300">
                                        <span class="hidden items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 font-semibold text-amber-800 group-data-[prediction-state=likely]/bid-choice:inline-flex dark:bg-amber-400/10 dark:text-amber-200"><x-heroicon-o-star class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />Current hold</span>
                                        <span class="hidden items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 font-semibold text-slate-700 group-data-[prediction-state=unavailable]/bid-choice:inline-flex dark:bg-slate-800 dark:text-slate-200"><x-heroicon-o-no-symbol class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />Projected unavailable</span>
                                        @if ($line['credit_label'] !== 'Not available')<span>Credit {{ $line['credit_label'] }}</span>@endif
                                        @if ($line['block_label'] !== 'Not available')<span>Block {{ $line['block_label'] }}</span>@endif
                                        @if (isset($line['days_off']))<span>{{ $line['days_off'] }} days off</span>@endif
                                    </div>
                                    @foreach ($line['warnings'] as $warning)<p class="mt-2 text-sm text-amber-800 dark:text-amber-300">{{ $warning }}</p>@endforeach
                                </li>
                            @empty
                                <li class="py-8 text-sm">Your bid list is empty. Return to lines and select Add to start.</li>
                            @endforelse
                        </ol>
                    @endif
                </div>
                <footer class="shrink-0 border-t border-slate-200 p-4 dark:border-slate-700">
                    @if ($dirty)<p role="status" class="mb-2 text-sm">Unsaved changes. Retry saving before continuing.</p>@endif
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                            @if ($dirty)
                                <button type="button" wire:click="retrySave" class="min-h-11 px-3 underline" wire:loading.attr="disabled" wire:target="retrySave"><span wire:loading.remove wire:target="retrySave">Retry save</span><span wire:loading wire:target="retrySave" role="status">Saving…</span></button>
                            @elseif ($showReview && $sandbox)
                                <button type="button" wire:click="submitSandboxBid" @disabled($selections === [] || $sandboxSubmitted) wire:loading.attr="disabled" class="w-full min-h-11 rounded-lg bg-[#C5A059] px-4 font-semibold text-[#0B0E14] focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50"><span wire:loading.remove wire:target="submitSandboxBid">Practice submitting</span><span wire:loading wire:target="submitSandboxBid" role="status">Practicing…</span></button>
                                <p class="w-full text-center text-xs text-slate-600 dark:text-slate-300">Nothing will be sent to Kalitta.</p>
                            @elseif ($showReview)
                                @if ($package && config('crew_bids.submission.enabled'))
                                    <form class="w-full" method="GET" action="{{ route('crew-bids.submissions.create', ['package' => $package->id, 'seat' => $seat]) }}">
                                        <button type="submit" wire:loading.attr="disabled" wire:target="move,remove,clearList,addMatching,undoAdd,retrySave,moveCheckedToTop,moveCheckedToBottom,removeChecked" :disabled="hasUnsavedChanges() || $wire.selections.length === 0" @disabled($dirty || $selections === []) class="w-full min-h-11 rounded-lg bg-[#C5A059] px-4 font-semibold text-[#0B0E14] focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50">Continue to submission</button>
                                    </form>
                                    <p class="w-full text-center text-xs text-slate-600 dark:text-slate-300">You’ll review and confirm before sending your bid to Kalitta.</p>
                                @else
                                    <button type="button" wire:click="$set('showReview', false)" class="min-h-11 w-full rounded-lg border border-slate-400 font-semibold">Back to my bid list</button>
                                @endif
                            @else
                                <button type="button" wire:click="$set('showReview', true)" class="w-full min-h-11 rounded-lg bg-[#1B365D] px-4 font-semibold text-white" @disabled($selections === []) wire:loading.attr="disabled" wire:target="showReview"><span wire:loading.remove wire:target="showReview">Review bid</span><span wire:loading wire:target="showReview" role="status">Preparing review…</span></button>
                            @endif
                        </div>
                        @unless ($showReview)
                            <div class="relative shrink-0" x-data="{ open: false }" @click.outside="open = false" @focusout="if (!$el.contains($event.relatedTarget)) open = false" @keydown.escape="if (open) { $event.stopPropagation(); open = false; $refs.moreActionsTrigger.focus() }" x-effect="if (!$wire.showList) open = false">
                                <button x-ref="moreActionsTrigger" type="button" @click="open = !open" :aria-expanded="open" aria-controls="bid-list-more-actions" aria-label="More actions" title="More actions" class="inline-flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-semibold hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-600 dark:bg-slate-800 dark:hover:bg-slate-700"><x-heroicon-o-ellipsis-horizontal class="h-5 w-5 shrink-0" aria-hidden="true" /><span class="hidden sm:inline">More actions</span></button>
                            <div id="bid-list-more-actions" data-block-bid-refresh x-cloak x-show="open" x-transition role="group" aria-label="More bid list actions" class="absolute bottom-full end-0 z-10 mb-2 w-72 max-w-[calc(100vw_-_2rem)] space-y-1 rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                @if ($package)
                                    <button type="button" wire:click="openComparison" @click="open = false" aria-haspopup="dialog" aria-controls="submitted-bid-comparison" class="inline-flex min-h-11 w-full items-center gap-3 rounded-lg px-3 py-2 text-start font-medium text-[#1B365D] hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-amber-500 dark:text-slate-200 dark:hover:bg-slate-900"><x-heroicon-o-arrows-right-left class="h-5 w-5 shrink-0" aria-hidden="true" /><span>Compare with K4</span></button>
                                @endif
                                @if ($package && ! $package->isArchived && ! $sandbox)
                                    <form method="GET" action="{{ route('crew-bids.submissions.sync.create', ['package' => $package->id, 'seat' => $seat]) }}">
                                        <button type="submit" wire:loading.attr="disabled" :disabled="hasUnsavedChanges() || pending > 0" @disabled($dirty) class="inline-flex min-h-11 w-full items-center gap-3 rounded-lg px-3 py-2 text-start font-medium text-[#1B365D] hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:text-slate-200 dark:hover:bg-slate-900"><x-heroicon-o-arrow-down-tray class="h-5 w-5 shrink-0" aria-hidden="true" /><span>Replace My bid list with K4 order</span></button>
                                    </form>
                                @endif
                                <button type="button" wire:click="addMatching" @click="open = false; $refs.moreActionsTrigger.focus()" @disabled($unselectedMatchCount === 0) wire:loading.attr="disabled" class="inline-flex min-h-11 w-full items-center gap-3 rounded-lg px-3 py-2 text-start font-medium text-[#1B365D] hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:text-slate-200 dark:hover:bg-slate-900"><x-heroicon-o-plus class="h-5 w-5 shrink-0" aria-hidden="true" /><x-crew-bids.bulk-add-label wire:loading.remove wire:target="addMatching" :matches="count($lines)" :unselected="$unselectedMatchCount" /><span wire:loading wire:target="addMatching" role="status">Adding lines…</span></button>
                                <button type="button" wire:click="clearList" @click="open = false; $refs.moreActionsTrigger.focus()" @disabled($selections === []) wire:confirm="Clear all choices from this bid list?" wire:loading.attr="disabled" class="inline-flex min-h-11 w-full items-center gap-3 rounded-lg px-3 py-2 text-start font-medium text-[#1B365D] hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:text-slate-200 dark:hover:bg-slate-900"><x-heroicon-o-trash class="h-5 w-5 shrink-0" aria-hidden="true" /><span wire:loading.remove wire:target="clearList">Clear bid list</span><span wire:loading wire:target="clearList" role="status">Clearing…</span></button>
                            </div>
                            </div>
                        @endunless
                    </div>
                </footer>
            </section>
        </div>
    @endunless
    @if ($showComparison && $package)
        <x-crew-bids.submitted-comparison :package="$package" :seat="$seat" :comparison="$comparison" :refresh="$personalRefresh" :dirty="$dirty" :locked="$bidLocked" />
    @endif
</div>
