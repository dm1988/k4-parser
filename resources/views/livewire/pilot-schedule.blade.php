<div class="mx-auto flex max-w-5xl flex-col gap-5 px-4 py-6 sm:px-6" data-pilot-schedule>
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Schedule</h1>
            <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">Your saved assignments. Planned times are UTC.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canUseBids)
                <a href="{{ route('crew-bids.index') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-[#1B365D]/25 bg-white px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    <x-heroicon-o-queue-list class="h-4 w-4" aria-hidden="true" />Add from Bidding
                </a>
            @endif
            @if ($payAuditHref)
                <a href="{{ $payAuditHref }}" wire:navigate data-schedule-pay-audit class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-[#1B365D]/25 bg-white px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    <x-heroicon-o-clipboard-document-check class="h-4 w-4" aria-hidden="true" />Prepare pay audit
                </a>
            @endif
            @if ($hasSchedule)
                <a href="{{ route('schedule.calendar') }}" data-schedule-calendar class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-[#1B365D] px-3 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059]">
                    <x-heroicon-o-calendar-days class="h-4 w-4" aria-hidden="true" />Download calendar (.ics)
                </a>
            @endif
        </div>
    </header>

    @if (session('status'))
        <p role="status" class="rounded-lg border border-[#1B365D]/15 bg-white p-3 text-sm text-[#0B0E14] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">{{ session('status') }}</p>
    @endif

    @if ($canImportRoster)
        <livewire:schedule-extractor :review-schedule="true" />
    @endif

    @if (! $editing)
        <x-input-error :messages="$errors->get('correction')" />
    @endif

    @if ($pending !== [])
        <section aria-labelledby="schedule-review-heading" class="rounded-xl border border-[#C5A059]/60 bg-amber-50/60 p-4 dark:border-amber-700/60 dark:bg-amber-950/20">
            <h2 id="schedule-review-heading" class="font-semibold text-[#1B365D] dark:text-amber-200">Needs review · {{ $pendingCount }}</h2>
            <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-300">These observations could not be matched with confidence and have not changed your schedule.</p>
            <x-input-error :messages="$errors->get('review')" class="mt-2" />
            <ul class="mt-3 flex flex-col gap-3">
                @foreach ($pending as $item)
                    <li wire:key="pending-{{ $item['id'] }}" class="rounded-lg bg-white p-3 dark:bg-slate-900">
                        <p class="font-mono text-sm font-semibold text-[#0B0E14] dark:text-slate-100">{{ $item['label'] }}</p>
                        <p class="mt-0.5 text-xs text-[#4A5568] dark:text-slate-400">{{ $item['source'] }}@if ($item['reason']) · {{ $item['reason'] }}@endif</p>
                        <div class="mt-2 flex flex-wrap gap-2" role="group" aria-label="Resolve {{ $item['label'] }}">
                            @foreach ($item['options'] as $option)
                                <button type="button" wire:click="resolve({{ $item['id'] }}, @js($option['decision']))" wire:loading.attr="disabled" wire:target="resolve"
                                    class="inline-flex min-h-9 items-center rounded-full border border-[#1B365D]/25 px-3 text-xs font-medium text-[#1B365D] hover:bg-[#1B365D]/5 focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">
                                    {{ $option['label'] }}
                                </button>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <nav aria-label="Month" class="flex items-center justify-between gap-3">
        <a href="{{ route('schedule.index', ['month' => $timeline->previousMonth]) }}" class="inline-flex min-h-10 items-center gap-1 rounded-lg px-2 text-sm text-[#4A5568] hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">
            <x-heroicon-o-chevron-left class="h-4 w-4" aria-hidden="true" /><span>Previous</span>
        </a>
        <h2 class="font-mono text-base font-semibold text-[#0B0E14] dark:text-slate-100" aria-live="polite">{{ $timeline->monthLabel }}</h2>
        <a href="{{ route('schedule.index', ['month' => $timeline->nextMonth]) }}" class="inline-flex min-h-10 items-center gap-1 rounded-lg px-2 text-sm text-[#4A5568] hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">
            <span>Next</span><x-heroicon-o-chevron-right class="h-4 w-4" aria-hidden="true" />
        </a>
    </nav>

    @if ($needingEntries->isNotEmpty())
        <section aria-labelledby="needing-entries-heading" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900" data-needing-entries>
            <h2 id="needing-entries-heading" class="font-semibold text-[#1B365D] dark:text-slate-100">Flights needing logbook entries · {{ $needingEntries->count() }}</h2>
            <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">Scheduled flights in {{ $timeline->monthLabel }} that have ended without a confirmed entry. Upcoming, proposed, and cancelled flights are not counted.</p>
            <ul class="mt-3 flex flex-col divide-y divide-[#1B365D]/10 dark:divide-slate-800">
                @foreach ($needingEntries as $leg)
                    <li wire:key="needing-{{ $leg->public_id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <a href="#leg-{{ $leg->public_id }}" class="min-w-0 rounded font-mono text-sm text-[#0B0E14] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">
                            {{ $leg->displayDesignator() }} {{ $leg->routeLabel() }} · {{ $leg->scheduled_departure_at->utc()->format('M j H:i') }}Z
                            <span class="font-sans text-xs text-[#4A5568] dark:text-slate-400">· {{ $leg->logbookEntry === null ? 'Not logged' : 'Draft entry' }}</span>
                        </a>
                        <a href="{{ $leg->logbookEntry === null ? route('logbook.entries.create', ['leg' => $leg->public_id]) : route('logbook.entries.show', $leg->logbookEntry->public_id) }}" wire:navigate
                            class="text-xs font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">
                            {{ $leg->logbookEntry !== null ? 'Continue entry' : ($leg->participation === \App\Enums\FlightParticipation::Deadhead ? 'Log positioning' : 'Log flight') }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @forelse ($timeline->days as $day)
        <section aria-labelledby="day-{{ $day['date'] }}" class="flex flex-col gap-2">
            <h3 id="day-{{ $day['date'] }}" class="font-mono text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400"><time datetime="{{ $day['date'] }}">{{ $day['label'] }}</time></h3>
            <ul class="flex flex-col gap-2">
                @foreach ($day['entries'] as $entry)
                    <li id="{{ $entry['anchor'] }}" wire:key="{{ $entry['anchor'] }}" data-schedule-entry="{{ $entry['id'] }}"
                        @class(['grid scroll-mt-24 gap-1 rounded-xl border bg-white p-3 target:ring-2 target:ring-[#C5A059] sm:grid-cols-[8.5rem_minmax(0,1fr)_auto] sm:items-center dark:bg-slate-900',
                            'border-[#1B365D]/15 dark:border-slate-700' => ! $entry['cancelled'],
                            'border-dashed border-slate-300 opacity-70 dark:border-slate-600' => $entry['cancelled']])>
                        <span class="font-mono text-sm text-[#0B0E14] dark:text-slate-200">{{ $entry['time'] }}</span>
                        <span class="min-w-0">
                            <span @class(['block truncate font-mono font-semibold', 'text-[#1B365D] dark:text-slate-100' => $entry['kind'] === 'flight', 'text-[#0B0E14] dark:text-slate-200' => $entry['kind'] !== 'flight', 'line-through' => $entry['cancelled']])>{{ $entry['title'] }}</span>
                            <span class="block text-xs text-[#4A5568] dark:text-slate-400">
                                {{ implode(' · ', array_filter([$entry['subtitle'], ...$entry['badges'], $entry['source']])) }}
                            </span>
                            @if ($entry['baseline'])<span class="block text-xs text-[#4A5568] dark:text-slate-400">{{ $entry['baseline'] }}</span>@endif
                            @if ($entry['statusNote'])<span class="block text-xs text-amber-900 dark:text-amber-200" data-status-note>{{ $entry['statusNote'] }}</span>@endif
                            @if ($entry['corrected'] !== [])
                                <span class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-[#4A5568] dark:text-slate-400" data-corrected-fields>
                                    @foreach ($entry['corrected'] as $note)
                                        <span class="inline-flex items-center gap-1"><x-heroicon-m-pencil class="h-3 w-3 text-[#C5A059]" aria-hidden="true" />{{ $note }}</span>
                                    @endforeach
                                </span>
                            @endif
                            @if ($entry['links'] !== [])
                                <span class="mt-1 flex flex-wrap gap-3 text-xs">
                                    @foreach ($entry['links'] as $link)
                                        <a href="{{ $link['href'] }}" wire:navigate class="font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">{{ $link['label'] }}</a>
                                    @endforeach
                                </span>
                            @endif
                            @if ($entry['history'] !== [])
                                <details class="mt-1 text-xs text-[#4A5568] dark:text-slate-400" data-correction-history>
                                    <summary class="w-fit cursor-pointer rounded focus-visible:ring-2 focus-visible:ring-[#C5A059]">Your changes · {{ count($entry['history']) }}</summary>
                                    <ol class="mt-1 flex flex-col gap-1 border-l border-[#1B365D]/15 pl-3 dark:border-slate-700">
                                        @foreach ($entry['history'] as $item)
                                            <li><span class="font-mono">{{ $item['when'] }}</span> · {{ $item['summary'] }}@if ($item['reason']) · “{{ $item['reason'] }}”@endif</li>
                                        @endforeach
                                    </ol>
                                </details>
                            @endif
                        </span>
                        <span class="flex items-center gap-2 sm:justify-end">
                            <span class="rounded-full px-2 py-0.5 text-xs {{ $entry['statusClasses'] }}">{{ $entry['status'] }}</span>
                            @if ($entry['removed'])
                                <button type="button" wire:click="restore(@js($entry['reference']), {{ $entry['revision'] }})" wire:loading.attr="disabled" wire:target="restore" aria-label="Restore {{ $entry['title'] }} to your schedule" title="Restore"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#4A5568] hover:bg-slate-100 hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50 dark:text-slate-400 dark:hover:bg-slate-800">
                                    <x-heroicon-o-arrow-uturn-left class="h-4 w-4" aria-hidden="true" />
                                </button>
                            @elseif (! $entry['cancelled'])
                                <button type="button" wire:click="edit(@js($entry['reference']))" aria-label="Correct {{ $entry['title'] }}" title="Correct" aria-expanded="{{ $editing === $entry['reference'] ? 'true' : 'false' }}"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#4A5568] hover:bg-slate-100 hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-400 dark:hover:bg-slate-800">
                                    <x-heroicon-o-pencil-square class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button type="button" wire:click="remove(@js($entry['reference']), {{ $entry['revision'] }})" wire:confirm="Remove {{ $entry['title'] }} from your schedule? Its imported details, logbook entry and history are kept, and you can restore it." wire:loading.attr="disabled" wire:target="remove" aria-label="Remove {{ $entry['title'] }} from your schedule" title="Remove from schedule"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#4A5568] hover:bg-slate-100 hover:text-red-700 focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-red-300">
                                    <x-heroicon-o-minus-circle class="h-4 w-4" aria-hidden="true" />
                                </button>
                            @endif
                            <a href="{{ $entry['downloadHref'] }}" aria-label="Download {{ $entry['title'] }} (.ics)" title="Download .ics" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#4A5568] hover:bg-slate-100 hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-400 dark:hover:bg-slate-800">
                                <x-heroicon-o-arrow-down-tray class="h-4 w-4" aria-hidden="true" />
                            </a>
                        </span>
                        @if ($editing === $entry['reference'])
                            <form wire:submit="saveCorrection" class="mt-2 flex flex-col gap-3 border-t border-[#1B365D]/10 pt-3 sm:col-span-3 dark:border-slate-700" aria-label="Correct {{ $entry['title'] }}" data-correction-form>
                                <p class="text-xs text-[#4A5568] dark:text-slate-400">Your correction is kept separately from the imported values. A later import that disagrees with it waits for your review.</p>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    @foreach ($correctionFields as $field => $input)
                                        <div>
                                            <x-input-label for="correction-{{ $field }}" :value="$input['label']" />
                                            @if ($input['type'] === 'participation')
                                                <select id="correction-{{ $field }}" wire:model="correction.{{ $field }}" class="mt-1 block min-h-10 w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-[#1B365D] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                                                    @foreach ($participations as $participation)
                                                        <option value="{{ $participation->value }}">{{ $participation->label() }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <x-text-input id="correction-{{ $field }}" :type="$input['type']" wire:model="correction.{{ $field }}" class="mt-1 block min-h-10 w-full font-mono text-sm" />
                                            @endif
                                            <x-input-error :messages="$errors->get('correction.'.$field)" class="mt-1" />
                                        </div>
                                    @endforeach
                                </div>
                                <div>
                                    <x-input-label for="correction-reason" value="Reason (optional)" />
                                    <x-text-input id="correction-reason" wire:model="correctionReason" maxlength="500" class="mt-1 block min-h-10 w-full text-sm" placeholder="e.g. Crew scheduling moved the departure" />
                                    <x-input-error :messages="$errors->get('correctionReason')" class="mt-1" />
                                </div>
                                <x-input-error :messages="$errors->get('correction')" />
                                <div class="flex flex-wrap items-center gap-3">
                                    <button type="submit" wire:loading.attr="disabled" wire:target="saveCorrection" class="inline-flex min-h-10 items-center rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60">Save correction</button>
                                    <button type="button" wire:click="cancelEdit" class="inline-flex min-h-10 items-center rounded-lg px-3 text-sm text-[#4A5568] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">Cancel</button>
                                </div>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <p class="rounded-xl bg-white p-5 text-sm text-[#4A5568] dark:bg-slate-900 dark:text-slate-300">
            @if ($hasSchedule)
                No saved assignments in {{ $timeline->monthLabel }}.
            @else
                Your schedule is empty. Add a selected line or verified award from Bidding, or import a roster to start.
            @endif
        </p>
    @endforelse

    @if ($imports->isNotEmpty())
        <section aria-labelledby="schedule-imports-heading" class="border-t border-[#1B365D]/10 pt-4 dark:border-slate-800">
            <h2 id="schedule-imports-heading" class="text-sm font-semibold text-[#4A5568] dark:text-slate-300">Recent imports</h2>
            <ul class="mt-2 flex flex-col gap-1 text-xs text-[#4A5568] dark:text-slate-400">
                @foreach ($imports as $import)
                    <li wire:key="import-{{ $import->public_id }}">
                        <span class="text-[#0B0E14] dark:text-slate-200">{{ $import->label }}</span>
                        · {{ $import->completeness->label() }}
                        · {{ $import->created_at?->utc()->format('M j H:i') }}Z
                        · {{ collect($import->summary)->filter()->map(fn (int $count, string $outcome): string => $count.' '.$outcome)->implode(', ') ?: 'no changes' }}
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
