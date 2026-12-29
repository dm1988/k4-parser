<div class="mx-auto flex max-w-5xl flex-col gap-4 px-4 py-6 text-slate-900 dark:text-slate-100 sm:px-6" data-pilot-schedule
    x-data="{
        roster: 'all',
        labels: { all: '', scheduled: 'scheduled ', proposed: 'proposed ', inactive: 'cancelled ' },
        matching(types) { return types.filter((type) => this.roster === 'all' || this.roster === type) },
        summary(types) { const count = this.matching(types).length; return count + ' ' + this.labels[this.roster] + (count === 1 ? 'assignment' : 'assignments') },
        details: { open: null, loading: null, failed: null, cards: {}, version: 0 },
        async toggleDetails(reference) {
            this.details.open = this.details.open === reference ? null : reference;
            await this.loadDetails();
        },
        async loadDetails() {
            const { open, version } = this.details;
            if (open === null || open in this.details.cards || this.details.loading === open) return;
            this.details.loading = open;
            this.details.failed = null;
            try {
                const card = await window.Livewire.getByName('schedule-entry-details')[0].show(open);
                if (version === this.details.version) this.details.cards[open] = card;
            } catch {
                if (version === this.details.version) this.details.failed = open;
            } finally {
                if (version === this.details.version && this.details.loading === open) this.details.loading = null;
            }
        },
        refreshDetails() {
            this.details.version++;
            this.details.cards = {};
            this.details.loading = null;
            this.loadDetails();
        },
    }" x-on:schedule-changed.window="refreshDetails()">
    <livewire:schedule-entry-details />
    @php
        // Rendered once: a Blade icon component per roster row is the page's main view cost.
        $icons = collect([
            'edit' => 'heroicon-o-pencil-square', 'remove' => 'heroicon-o-minus-circle', 'restore' => 'heroicon-o-arrow-uturn-left',
            'download' => 'heroicon-o-arrow-down-tray', 'day' => 'heroicon-o-calendar',
        ])->map(fn (string $icon) => svg($icon, 'h-4 w-4', ['aria-hidden' => 'true']))
            ->put('details', svg('heroicon-o-chevron-down', 'size-3', ['aria-hidden' => 'true']))
            ->put('corrected', svg('heroicon-m-pencil', 'h-3 w-3 text-[#C5A059]', ['aria-hidden' => 'true']));
        $latestImport = $imports->first();
    @endphp
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="mb-3 font-mono text-sm uppercase tracking-[.18em] text-indigo-700 dark:text-indigo-300">Flight operations</p>
            <h1 class="text-4xl tracking-tight font-bold text-[#1B365D] dark:text-slate-100">Schedule</h1>
            <p class="mt-3 text-base text-[#4A5568] dark:text-slate-300">Your saved assignments. Planned times are UTC.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($hasSchedule)
                <a href="{{ route('schedule.calendar') }}" data-schedule-calendar class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059]">
                    <x-heroicon-o-arrow-down-tray class="h-4 w-4" aria-hidden="true" />Download calendar (.ics)
                </a>
            @endif
        </div>
    </header>

    @if (session('status'))
        <p role="status" class="rounded-lg border border-[#1B365D]/15 bg-white p-3 text-sm text-[#0B0E14] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">{{ session('status') }}</p>
    @endif

    @if ($hasSchedule)
        <section aria-label="Schedule summary" data-schedule-summary class="grid gap-x-6 gap-y-3 rounded-xl border border-slate-200 bg-white p-4 text-sm sm:grid-cols-2 dark:border-slate-700 dark:bg-slate-900">
            <div class="min-w-0" data-next-scheduled>
                <h2 class="text-xs font-semibold text-[#4A5568] dark:text-slate-400">Next scheduled</h2>
                @if ($nextAssignment)
                    <a href="{{ $nextAssignment->href }}" class="mt-1 block truncate rounded font-mono font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">{{ $nextAssignment->title }}</a>
                    <p class="mt-1 font-mono text-[#0B0E14] dark:text-slate-200"><time datetime="{{ $nextAssignment->datetime }}">{{ $nextAssignment->when }}</time></p>
                    @if ($nextAssignment->note)<p class="text-xs text-[#4A5568] dark:text-slate-400">{{ $nextAssignment->note }}</p>@endif
                @else
                    <p class="mt-1 text-[#4A5568] dark:text-slate-300">No upcoming scheduled assignment is saved.</p>
                @endif
            </div>
            @if ($latestImport)
                @php($partialImport = $latestImport->completeness === \App\Enums\ImportCompleteness::Partial)
                <div class="min-w-0" data-import-freshness>
                    <h2 class="text-xs font-semibold text-[#4A5568] dark:text-slate-400">Latest import</h2>
                    <p class="mt-1 flex flex-wrap items-center gap-2">
                        <time datetime="{{ $latestImport->created_at?->utc()->toIso8601String() }}" class="font-mono text-[#0B0E14] dark:text-slate-200">{{ $latestImport->created_at?->utc()->format('M j, Y H:i') }}Z</time>
                        <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-amber-50 text-amber-900 ring-1 ring-inset ring-[#C5A059]/60 dark:bg-amber-950/40 dark:text-amber-200' => $partialImport, 'bg-[#1B365D]/10 text-[#1B365D] dark:bg-blue-900/40 dark:text-blue-200' => ! $partialImport])>{{ $partialImport ? 'Partial import' : $latestImport->completeness->label() }}</span>
                    </p>
                    <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">
                        {{ $latestImport->label }}{{ $partialImport ? '. Some assignments may be missing.' : '.' }}
                        <a href="#schedule-imports-heading" class="font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Import history</a>
                    </p>
                </div>
            @endif
        </section>
    @endif

    <div class="my-3 grid gap-5 md:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <nav aria-label="Month" class="flex items-center justify-end gap-3">
                <a href="{{ route('schedule.index', ['month' => $timeline->previousMonth]) }}" class="inline-flex min-h-10 items-center gap-1 rounded-lg px-2 text-sm text-[#4A5568] hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">
                    <x-heroicon-o-chevron-left class="h-4 w-4" aria-hidden="true" /><span class="sr-only">Previous</span>
                </a>
                <h2 class="order-first mr-auto font-mono text-base font-semibold text-[#0B0E14] dark:text-slate-100" aria-live="polite">{{ $timeline->monthLabel }}</h2>
                <a href="{{ route('schedule.index', ['month' => $timeline->nextMonth]) }}" class="inline-flex min-h-10 items-center gap-1 rounded-lg px-2 text-sm text-[#4A5568] hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">
                    <span class="sr-only">Next</span><x-heroicon-o-chevron-right class="h-4 w-4" aria-hidden="true" />
                </a>
            </nav>

            <div class="mt-3 grid grid-cols-7 text-center font-mono text-sm">
                @foreach (['MO','TU','WE','TH','FR','SA','SU'] as $weekday)
                    <span class="pb-2 text-xs text-slate-500 dark:text-slate-400">{{ $weekday }}</span>
                @endforeach
                @for ($i = 1; $i < $monthStart->isoWeekday(); $i++)
                    <span></span>
                @endfor
                @for ($i = 1; $i <= $monthStart->daysInMonth; $i++)
                    @php($date = $monthStart->day($i)->toDateString())
                    @if (isset($calendar[$date]))
                        <a wire:key="cell-{{ $date }}-{{ implode('-', $calendar[$date]) }}" x-data="{ types: @js($calendar[$date]) }"
                            href="#day-{{ $date }}" aria-label="{{ $monthStart->day($i)->format('M j') }}, {{ count($calendar[$date]) }} {{ Str::plural('assignment', count($calendar[$date])) }}"
                            x-bind:href="matching(types).length ? '#day-{{ $date }}' : null"
                            x-bind:aria-label="matching(types).length ? '{{ $monthStart->day($i)->format('M j') }}, ' + summary(types) : null"
                            x-bind:class="matching(types).length ? 'bg-indigo-100 text-indigo-900 hover:ring-1 hover:ring-indigo-400 dark:bg-indigo-400/15 dark:text-indigo-200' : 'text-slate-600 dark:text-slate-300'"
                            class="relative grid h-11 place-items-center rounded-md focus-visible:ring-2 focus-visible:ring-[#C5A059]">
                            {{ $i }}
                            <span class="absolute bottom-1.5 flex gap-1" aria-hidden="true">
                                @foreach (array_unique($calendar[$date]) as $type)
                                    <span x-show="roster === 'all' || roster === '{{ $type }}'" @class(['size-1 rounded-full', 'bg-[#C5A059]' => $type === 'proposed', 'bg-indigo-500 dark:bg-indigo-300' => $type === 'scheduled', 'bg-slate-400' => $type === 'inactive'])></span>
                                @endforeach
                            </span>
                        </a>
                    @else
                        <span class="grid h-11 place-items-center text-slate-600 dark:text-slate-300">{{ $i }}</span>
                    @endif
                @endfor
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pb-2 pt-4 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-400">
                <span class="size-1.5 rounded-full bg-indigo-500 dark:bg-indigo-300"></span> Scheduled
                <span class="ml-2 size-1.5 rounded-full bg-[#C5A059]"></span> Proposed bid
                <span class="ml-2 size-1.5 rounded-full bg-slate-400"></span> {{ $filters['inactive'] }}
            </div>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <h2 class="mb-2 font-semibold">Schedule tools</h2>
            @if ($canImportRoster)
                <details wire:ignore.self>
                    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-center gap-2 rounded-lg bg-[#C5A059] px-4 py-2 text-sm font-semibold text-[#0B0E14] hover:bg-[#d3b271] focus-visible:ring-2 focus-visible:ring-[#C5A059] [&::-webkit-details-marker]:hidden">
                        <x-heroicon-o-arrow-up-tray class="h-4 w-4 shrink-0" aria-hidden="true" />Import schedule
                    </summary>
                    <div class="mt-3"><livewire:schedule-extractor lazy :review-schedule="true" /></div>
                </details>
            @endif
            <div class="mt-3 divide-y divide-slate-200 text-sm dark:divide-slate-700">
                @if ($canUseBids)
                    <a href="{{ route('crew-bids.index') }}" class="flex min-h-11 items-center gap-2 px-2 hover:underline"><x-heroicon-o-queue-list class="size-4" />Add from Bidding<x-heroicon-o-chevron-right class="ml-auto size-3" /></a>
                @endif
                @if ($hasSchedule)
                    <a href="{{ route('flights.search') }}" class="flex min-h-11 items-center gap-2 px-2 hover:underline"><x-heroicon-o-magnifying-glass class="size-4" />Search flights<x-heroicon-o-chevron-right class="ml-auto size-3" /></a>
                @endif
                <details class="px-2" wire:ignore.self>
                    <summary class="flex min-h-11 cursor-pointer items-center gap-2 hover:underline">
                        <x-heroicon-o-cog-6-tooth class="size-4" /> Company settings · {{ $airline }}
                        <x-heroicon-o-chevron-down class="ml-auto size-3" />
                    </summary>
                    <livewire:schedule-company-settings lazy />
                </details>
            </div>
        </section>
    </div>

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

    <div class="flex items-start justify-between">
        <div>
            <h2 class="text-2xl font-bold tracking-tight">Monthly roster</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $timeline->monthLabel }} · {{ $timeline->entryCount }} {{ Str::plural('assignment', $timeline->entryCount) }}</p>
        </div>
        <span class="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs dark:border-slate-700 dark:bg-slate-900"><x-heroicon-o-clock class="size-4" /> UTC</span>
    </div>
    <div role="group" aria-label="Filter roster" class="flex flex-wrap gap-1 border-b border-slate-200 pb-3 dark:border-slate-700">
        @foreach ($filters as $type => $label)
            <button type="button" x-on:click="roster = '{{ $type }}'" x-bind:aria-pressed="roster === '{{ $type }}'"
                class="inline-flex min-h-11 items-center gap-2 rounded-lg px-2 text-sm font-semibold text-slate-600 aria-pressed:bg-indigo-100 aria-pressed:text-indigo-900 sm:px-4 dark:text-slate-400 dark:aria-pressed:bg-indigo-300/20 dark:aria-pressed:text-indigo-100">
                {{ $label }} <span class="rounded-md bg-slate-500/20 px-1.5 py-0.5 font-mono text-xs">{{ $counts[$type] }}</span>
            </button>
        @endforeach
    </div>
    @if ($timeline->entryCount)
        <p x-cloak x-show="(roster === 'scheduled' && !{{ $counts['scheduled'] }}) || (roster === 'proposed' && !{{ $counts['proposed'] }}) || (roster === 'inactive' && !{{ $counts['inactive'] }})">No matching assignments this month.</p>
    @endif
    @forelse ($timeline->days as $day)
        <section aria-labelledby="day-{{ $day['date'] }}" wire:key="day-{{ $day['date'] }}-{{ implode('-', $calendar[$day['date']]) }}" x-data="{ types: @js($calendar[$day['date']]) }" x-show="matching(types).length" class="rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
            <h3 id="day-{{ $day['date'] }}" class="flex scroll-mt-24 items-center gap-2 rounded-t-xl bg-slate-50 px-4 py-3 font-mono text-sm font-semibold uppercase tracking-wide dark:bg-slate-800/50 dark:text-slate-300">
                {{ $icons['day'] }}<time datetime="{{ $day['date'] }}">{{ $day['label'] }}</time>
                <span class="ml-auto font-sans text-xs font-normal normal-case tracking-normal text-slate-500 dark:text-slate-400" x-text="summary(types)"></span>
            </h3>
            <ul class="divide-y divide-slate-200 border-t border-slate-200 dark:divide-slate-700 dark:border-slate-700">
                @foreach ($day['entries'] as $entry)
                    <li x-show="roster === 'all' || roster === '{{ $entry['filter'] }}'" id="{{ $entry['anchor'] }}" wire:key="{{ $entry['anchor'] }}" data-schedule-entry="{{ $entry['id'] }}"
                        @class(['grid scroll-mt-24 gap-1 p-4 target:ring-2 target:ring-[#C5A059] sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center',
                            'border-[#1B365D]/15 dark:border-slate-700' => ! $entry['cancelled'],
                            'border-dashed border-slate-300 opacity-70 dark:border-slate-600' => $entry['cancelled']])>
                        <span class="font-mono text-sm text-[#0B0E14] dark:text-slate-200">{{ $entry['time'] }}</span>
                        <span class="min-w-0 sm:col-start-1">
                            <span @class(['block truncate font-mono font-semibold', 'text-[#1B365D] dark:text-slate-100' => $entry['kind'] === 'flight', 'text-[#0B0E14] dark:text-slate-200' => $entry['kind'] !== 'flight', 'line-through' => $entry['cancelled']])>{{ $entry['title'] }}</span>
                            <span class="block text-sm text-[#4A5568] dark:text-slate-400">
                                {{ implode(' · ', array_filter([$entry['subtitle'], ...$entry['badges'], $entry['source']])) }}
                            </span>
                            <button type="button" x-on:click="toggleDetails('{{ $entry['reference'] }}')"
                                aria-expanded="false" x-bind:aria-expanded="(details.open === '{{ $entry['reference'] }}').toString()" aria-controls="details-{{ $entry['id'] }}"
                                class="mt-1 inline-flex min-h-8 items-center gap-1 rounded text-xs font-semibold text-[#1B365D] hover:underline focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-indigo-200">
                                {{ $icons['details'] }}
                                <span x-text="details.open === '{{ $entry['reference'] }}' ? 'Hide details' : 'View details'">View details</span>
                                <span class="sr-only">{{ $entry['title'] }}</span>
                            </button>
                            @if ($entry['baseline'])<span class="block text-sm text-[#4A5568] dark:text-slate-400">{{ $entry['baseline'] }}</span>@endif
                            @if ($entry['corrected'] !== [])
                                <span class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-[#4A5568] dark:text-slate-400" data-corrected-fields>
                                    @foreach ($entry['corrected'] as $note)
                                        <span class="inline-flex items-center gap-1">{{ $icons['corrected'] }}{{ $note }}</span>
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
                                    <summary class="w-fit cursor-pointer rounded focus-visible:ring-2 focus-visible:ring-[#C5A059]">History · {{ count($entry['history']) }}</summary>
                                    <ol class="mt-1 flex flex-col gap-1 border-l border-[#1B365D]/15 pl-3 dark:border-slate-700">
                                        @foreach ($entry['history'] as $item)
                                            <li><span class="font-mono">{{ $item['when'] }}</span> · {{ $item['summary'] }}@if ($item['reason']) · “{{ $item['reason'] }}”@endif</li>
                                        @endforeach
                                    </ol>
                                </details>
                            @endif
                        </span>
                        <span class="flex items-center gap-2 sm:col-start-2 sm:row-start-1 sm:row-span-2 sm:justify-end">
                            <span class="rounded-full px-2 py-0.5 text-xs {{ $entry['statusClasses'] }}">{{ $entry['status'] }}</span>
                            @if ($entry['removed'])
                                <button type="button" wire:click="restore(@js($entry['reference']), {{ $entry['revision'] }})" wire:loading.attr="disabled" wire:target="restore" aria-label="Restore {{ $entry['title'] }} to your schedule" title="Restore"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#4A5568] hover:bg-slate-100 hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50 dark:text-slate-400 dark:hover:bg-slate-800">
                                    {{ $icons['restore'] }}
                                </button>
                            @elseif (! $entry['cancelled'])
                                <button type="button" wire:click="edit(@js($entry['reference']))" aria-label="Correct {{ $entry['title'] }}" title="Correct" aria-expanded="{{ $editing === $entry['reference'] ? 'true' : 'false' }}"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#4A5568] hover:bg-slate-100 hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-400 dark:hover:bg-slate-800">
                                    {{ $icons['edit'] }}
                                </button>
                                <button type="button" wire:click="remove(@js($entry['reference']), {{ $entry['revision'] }})" wire:confirm="Remove {{ $entry['title'] }} from your schedule? Its imported details and history are kept, and you can restore it." wire:loading.attr="disabled" wire:target="remove" aria-label="Remove {{ $entry['title'] }} from your schedule" title="Remove from schedule"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#4A5568] hover:bg-slate-100 hover:text-red-700 focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-red-300">
                                    {{ $icons['remove'] }}
                                </button>
                            @endif
                            <a href="{{ $entry['downloadHref'] }}" aria-label="Download {{ $entry['title'] }} (.ics)" title="Download .ics" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#4A5568] hover:bg-slate-100 hover:text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-400 dark:hover:bg-slate-800">
                                {{ $icons['download'] }}
                            </a>
                        </span>
                        <div id="details-{{ $entry['id'] }}" wire:ignore x-cloak x-show="details.open === '{{ $entry['reference'] }}'" class="min-w-0 sm:col-span-2">
                            <p role="status" x-text="details.loading === '{{ $entry['reference'] }}' ? 'Loading details…' : (details.failed === '{{ $entry['reference'] }}' ? 'Details could not be loaded. Close and open them to try again.' : '')" class="text-xs text-[#4A5568] dark:text-slate-300"></p>
                            <div x-html="details.cards['{{ $entry['reference'] }}'] ?? ''"></div>
                        </div>
                        @if ($entry['filter'] === 'scheduled')
                            <div class="sm:col-span-2">
                                <button type="button" aria-expanded="{{ $checking === $entry['reference'] ? 'true' : 'false' }}"
                                    wire:click="{{ $checking === $entry['reference'] ? 'closeCheck' : "checkSchedule('".$entry['reference']."')" }}"
                                    wire:loading.attr="disabled" wire:target="checkSchedule('{{ $entry['reference'] }}')"
                                    class="min-h-9 rounded text-xs font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:cursor-wait disabled:opacity-60 dark:text-slate-200">
                                    {{ $checking === $entry['reference'] ? 'Close duty and rest checks' : 'Check duty and rest' }}
                                    <span class="sr-only">{{ $entry['title'] }}</span>
                                </button>
                                <span wire:loading wire:target="checkSchedule('{{ $entry['reference'] }}')" role="status" class="ml-2 text-xs text-[#4A5568] dark:text-slate-300">Checking duty and rest…</span>
                                @if ($checking === $entry['reference'])
                                    @include('schedule.compliance')
                                @endif
                            </div>
                        @endif
                        @if ($editing === $entry['reference'])
                            <form wire:submit="saveCorrection" class="mt-2 flex flex-col gap-3 border-t border-[#1B365D]/10 pt-3 sm:col-span-2 dark:border-slate-700" aria-label="Correct {{ $entry['title'] }}" data-correction-form>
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
            <h2 id="schedule-imports-heading" class="scroll-mt-24 text-sm font-semibold text-[#4A5568] dark:text-slate-300">Recent imports</h2>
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
