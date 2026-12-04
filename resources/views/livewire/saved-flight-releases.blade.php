<div class="mx-auto flex max-w-5xl flex-col gap-5 px-4 py-6 sm:px-6" data-saved-releases>
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Saved releases</h1>
            <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">Releases you saved to your timeline. They stay here when you clear or replace the active brief. Times are UTC.</p>
        </div>
        <a href="{{ route('flight-release.index') }}" wire:navigate class="rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Flight Plan Brief</a>
    </header>

    @if (session('status'))
        <p role="status" class="rounded-lg border border-[#1B365D]/15 bg-white p-3 text-sm text-[#0B0E14] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">{{ session('status') }}</p>
    @endif
    <x-input-error :messages="$errors->get('releases')" />
    @if ($release !== '')
        <p class="text-sm"><a href="{{ route('flight-release.saved.index') }}" wire:navigate class="font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Show all saved releases</a></p>
    @endif

    <ul class="flex flex-col gap-3">
        @forelse ($releases as $saved)
            <li id="release-{{ $saved->public_id }}" wire:key="release-{{ $saved->public_id }}" data-saved-release="{{ $saved->public_id }}"
                class="scroll-mt-24 rounded-xl border border-[#1B365D]/15 bg-white p-4 target:ring-2 target:ring-[#C5A059] dark:border-slate-700 dark:bg-slate-900">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-bold text-[#1B365D] dark:text-slate-100">{{ $saved->displayDesignator() }}</span>
                            <span class="font-mono text-[#0B0E14] dark:text-slate-200">{{ $saved->routeLabel() }}</span>
                            <span class="rounded-full px-2 py-0.5 text-xs {{ $saved->link_status->badgeClasses() }}">{{ $saved->link_status->label() }}</span>
                            @if ($saved->isSelected())
                                <span class="rounded-full bg-[#C5A059]/20 px-2 py-0.5 text-xs font-semibold text-[#0B0E14] dark:text-amber-200">Selected release</span>
                            @endif
                        </p>
                        <p class="mt-1 font-mono text-sm text-[#0B0E14] dark:text-slate-200">
                            {{ $saved->flight_date?->format('D, M j, Y') ?? 'Date unknown' }}
                            @if ($saved->estimated_departure_at) · ETD {{ $saved->estimated_departure_at->utc()->format('H:i') }}Z @endif
                            @if ($saved->estimated_arrival_at) · ETA {{ $saved->estimated_arrival_at->utc()->format('M j H:i') }}Z @endif
                        </p>
                        <p class="mt-0.5 text-xs text-[#4A5568] dark:text-slate-400">
                            {{ $saved->release_status->savedLabel() }}
                            @if ($saved->trip_number) · Trip {{ $saved->trip_number }} @endif
                            @if ($saved->recall_number) · Recall {{ $saved->recall_number }} @endif
                            @if ($saved->tail_number) · Release tail <span class="font-mono">{{ $saved->tail_number }}</span> @endif
                            · Saved {{ $saved->created_at?->utc()->format('M j H:i') }}Z
                        </p>
                        @if ($saved->leg)
                            <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">
                                Flight: <a href="{{ route('schedule.index', ['month' => $saved->leg->service_date->format('Y-m')]) }}#leg-{{ $saved->leg->public_id }}" class="font-mono text-[#1B365D] underline underline-offset-2 dark:text-slate-200">{{ $saved->leg->displayDesignator() }} {{ $saved->leg->routeLabel() }} · {{ $saved->leg->scheduled_departure_at->utc()->format('M j H:i') }}Z</a>
                            </p>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Actions for {{ $saved->displayDesignator() }} {{ $saved->routeLabel() }}">
                        @if ($saved->link_status === \App\Enums\ReleaseLinkStatus::Linked && ! $saved->isSelected())
                            <button type="button" wire:click="select(@js($saved->public_id))" class="inline-flex min-h-9 items-center rounded-full border border-[#1B365D]/25 px-3 text-xs font-medium text-[#1B365D] hover:bg-[#1B365D]/5 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-200">Use this release</button>
                        @endif
                        @if ($canLog && $saved->leg)
                            <a href="{{ route('logbook.entries.create', ['leg' => $saved->leg->public_id]) }}" wire:navigate class="inline-flex min-h-9 items-center rounded-full border border-[#1B365D]/25 px-3 text-xs font-medium text-[#1B365D] hover:bg-[#1B365D]/5 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-200">Log flight</a>
                        @endif
                        @if (isset($delays[$saved->source_flight_plan_key]))
                            <a href="{{ route('flight-delays.show', $delays[$saved->source_flight_plan_key]) }}" wire:navigate class="inline-flex min-h-9 items-center rounded-full border border-[#1B365D]/25 px-3 text-xs font-medium text-[#1B365D] hover:bg-[#1B365D]/5 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-200">Delay report</a>
                        @endif
                        <button type="button" wire:click="reopen(@js($saved->public_id))" wire:confirm="Open this release in Flight Plan Brief? It replaces the brief that is open now." class="inline-flex min-h-9 items-center rounded-full border border-[#1B365D]/25 px-3 text-xs font-medium text-[#1B365D] hover:bg-[#1B365D]/5 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-200">Open in brief</button>
                        @if ($saved->leg)
                            <button type="button" wire:click="unlink(@js($saved->public_id))" class="inline-flex min-h-9 items-center rounded-full px-3 text-xs font-medium text-[#4A5568] hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300 dark:hover:bg-slate-800">Unlink</button>
                        @endif
                        <button type="button" wire:click="delete(@js($saved->public_id))" wire:confirm="Delete this saved release? Your active brief and delay reports stay as they are." class="inline-flex min-h-9 items-center rounded-full px-3 text-xs font-medium text-red-700 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-red-300 dark:hover:bg-red-950/40">Delete</button>
                    </div>
                </div>

                @if (isset($suggestions[$saved->id]))
                    <div class="mt-3 border-t border-[#1B365D]/10 pt-3 dark:border-slate-800">
                        @if ($suggestions[$saved->id]->isEmpty())
                            <p class="text-xs text-[#4A5568] dark:text-slate-400">No flight in your schedule around this date has the same flight number or route.</p>
                        @else
                            <p class="text-xs font-semibold text-[#4A5568] dark:text-slate-300">Link to a flight</p>
                            <div class="mt-2 flex flex-wrap gap-2" role="group" aria-label="Link {{ $saved->displayDesignator() }} to a flight">
                                @foreach ($suggestions[$saved->id] as $leg)
                                    <button type="button" wire:key="link-{{ $saved->public_id }}-{{ $leg->public_id }}" wire:click="link(@js($saved->public_id), @js($leg->public_id))"
                                        class="inline-flex min-h-9 items-center rounded-full border border-[#1B365D]/25 px-3 font-mono text-xs text-[#1B365D] hover:bg-[#1B365D]/5 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-200">
                                        {{ $leg->displayDesignator() }} {{ $leg->routeLabel() }} · {{ $leg->scheduled_departure_at->utc()->format('M j H:i') }}Z
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </li>
        @empty
            <li class="rounded-xl bg-white p-5 text-sm text-[#4A5568] dark:bg-slate-900 dark:text-slate-300">No saved releases yet. Open a release in Flight Plan Brief and choose Save to timeline.</li>
        @endforelse
    </ul>
    {{ $releases->links() }}
</div>
