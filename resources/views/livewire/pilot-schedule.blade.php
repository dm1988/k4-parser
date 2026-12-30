<div class="mx-auto flex max-w-5xl flex-col gap-4 px-4 py-4 text-slate-900 dark:text-slate-100 sm:px-6" data-pilot-schedule
    x-data="{
        roster: 'all',
        labels: { all: '', scheduled: 'scheduled ', proposed: 'proposed ', inactive: 'cancelled ' },
        matching(types) { return types.filter((type) => this.roster === 'all' || this.roster === type) },
        summary(types) { const count = this.matching(types).length; return count + ' ' + this.labels[this.roster] + (count === 1 ? 'assignment' : 'assignments') },
        menu: null,
        closeMenu(actions) {
            if (this.menu === null) return;
            this.menu = null;
            actions.querySelector('[data-schedule-menu]').focus();
        },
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
        detailsStatus(reference) {
            if (this.details.loading === reference) return 'Loading details…';
            return this.details.failed === reference ? 'Details could not be loaded. Close and open them to try again.' : '';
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
        // One hidden sprite; each roster row only references its icons.
        $sprite = [
            'edit' => ['heroicon-o-pencil-square', 'h-4 w-4'], 'remove' => ['heroicon-o-minus-circle', 'h-4 w-4'],
            'restore' => ['heroicon-o-arrow-uturn-left', 'h-4 w-4'], 'download' => ['heroicon-o-arrow-down-tray', 'h-4 w-4'],
            'day' => ['heroicon-o-calendar', 'h-4 w-4'], 'details' => ['heroicon-o-chevron-down', 'size-4 transition-transform motion-reduce:transition-none'],
            'menu' => ['heroicon-o-ellipsis-vertical', 'size-5'],
            'corrected' => ['heroicon-m-pencil', 'h-3 w-3 text-[#C5A059]'],
        ];
        $icons = collect($sprite)->map(fn (array $icon, string $name) => new \Illuminate\Support\HtmlString(
            '<svg class="'.$icon[1].'" aria-hidden="true"><use href="#schedule-icon-'.$name.'"/></svg>'
        ));
        $latestImport = $imports->first();
        $markers = [
            'scheduled' => 'size-1.5 rounded-full bg-indigo-600 dark:bg-indigo-300',
            'proposed' => 'size-1.5 rotate-45 bg-amber-700 dark:bg-[#C5A059]',
            'inactive' => 'h-0.5 w-2 rounded-full bg-slate-600 dark:bg-slate-300',
        ];
    @endphp
    <svg class="hidden" aria-hidden="true">
        @foreach ($sprite as $name => [$icon])
            {!! str_replace(['<svg', '</svg>'], ['<symbol id="schedule-icon-'.$name.'"', '</symbol>'], svg($icon)->toHtml()) !!}
        @endforeach
    </svg>
    <header class="flex items-center justify-between gap-3">
        <div class="flex flex-col gap-x-4 sm:flex-row sm:items-baseline">
            <h1 class="text-2xl font-bold tracking-tight text-[#1B365D] sm:text-3xl dark:text-slate-100">Schedule</h1>
            <p class="text-xs text-[#4A5568] sm:text-sm dark:text-slate-400">Planned times in UTC</p>
        </div>
        @if ($hasSchedule)
            <a href="{{ route('schedule.calendar') }}" data-schedule-calendar class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-lg bg-[#1B365D] px-3 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059] sm:px-4">
                <x-heroicon-o-arrow-down-tray class="size-4" aria-hidden="true" />
                <span>Download <span class="max-sm:sr-only">calendar </span>(.ics)</span>
            </a>
        @endif
    </header>

    @if (session('status'))
        <p role="status" class="rounded-lg border border-[#1B365D]/15 bg-white p-3 text-sm text-[#0B0E14] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">{{ session('status') }}</p>
    @endif

    @if ($hasSchedule)
        <section aria-label="Schedule summary" data-schedule-summary class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-900">
            <div data-next-scheduled class="relative grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1 sm:grid-cols-[minmax(10rem,1fr)_minmax(16rem,2fr)_auto] sm:gap-x-6 lg:gap-x-12">
                <h2 class="text-xs font-semibold text-[#4A5568] sm:self-end dark:text-slate-400">Next scheduled</h2>
                @if ($nextAssignment)
                    <a href="{{ $nextAssignment->href }}" class="inline-flex items-center gap-1 text-xs font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-4 after:absolute after:-inset-2 after:rounded-lg hover:decoration-2 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-[#C5A059] sm:col-start-3 sm:row-span-2 sm:row-start-1 dark:text-slate-200">
                        View in roster <span class="sr-only">{{ $nextAssignment->title }}, {{ $nextAssignment->when }}</span><x-heroicon-o-chevron-right class="size-3" aria-hidden="true" />
                    </a>
                    @php($route = $nextAssignment->route)
                    <div @class(['col-span-full sm:col-start-1 sm:row-start-2 sm:self-start', 'sm:col-span-1' => $route !== null, 'sm:col-span-2' => $route === null])>
                        @if ($route)
                            <div class="flex flex-wrap items-center gap-x-2">
                                <x-heroicon-s-paper-airplane class="size-5 text-[#C5A059]" aria-hidden="true" />
                                <span class="font-mono text-xl font-semibold tracking-tight text-[#1B365D] dark:text-slate-100">{{ $route['designator'] }}</span>
                                @if ($route['participation'])
                                    <span class="text-xs text-[#4A5568] dark:text-slate-300">{{ $route['participation'] }}</span>
                                @endif
                            </div>
                        @else
                            <p class="text-lg font-bold wrap-anywhere text-[#1B365D] dark:text-slate-100">{{ $nextAssignment->title }}</p>
                            <time class="block font-mono" datetime="{{ $nextAssignment->datetime }}">{{ $nextAssignment->when }}</time>
                        @endif
                        @if ($nextAssignment->note)
                            <p class="font-mono text-xs text-[#4A5568] dark:text-slate-300">{{ $nextAssignment->note }}</p>
                        @endif
                    </div>
                    @if ($route)
                        <x-flight-route-summary
                            :departure="$route['origin']"
                            :destination="$route['destination']"
                            :departure-date="$route['departure']->format('D, M j')"
                            :departure-time="$route['departure']->format('Hi')"
                            :arrival-date="$route['arrival']?->format('D, M j')"
                            :arrival-time="$route['arrival']?->format('Hi')"
                            :duration="$route['duration']"
                            class="col-span-full items-center gap-2 sm:col-span-1 sm:col-start-2 sm:row-span-2 sm:row-start-1 sm:gap-4"
                        />
                    @endif
                @else
                    <p class="col-span-full text-[#4A5568] dark:text-slate-300">No upcoming scheduled assignment is saved.</p>
                @endif
            </div>
        </section>
        @include('schedule.month-summary')
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <nav aria-label="Month" class="flex flex-wrap items-center gap-1">
                <h2 class="mr-auto font-mono text-base font-semibold text-[#0B0E14] dark:text-slate-100" aria-live="polite">{{ $timeline->monthLabel }}</h2>
                <div class="ml-auto flex items-center gap-1">
                    @if (! $today->isSameMonth($monthStart))
                        <a href="{{ route('schedule.index') }}" aria-label="Today (UTC)" class="inline-flex min-h-11 items-center rounded-lg px-2 text-sm font-semibold text-[#1B365D] hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200 dark:hover:bg-slate-800">Today</a>
                    @endif
                    <a href="{{ route('schedule.index', ['month' => $timeline->previousMonth]) }}" aria-label="Previous month" class="grid size-11 place-items-center rounded-lg border border-slate-200 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-700 dark:hover:bg-slate-800">
                        <x-heroicon-o-chevron-left class="size-4" aria-hidden="true" />
                    </a>
                    <a href="{{ route('schedule.index', ['month' => $timeline->nextMonth]) }}" aria-label="Next month" class="grid size-11 place-items-center rounded-lg border border-slate-200 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-700 dark:hover:bg-slate-800">
                        <x-heroicon-o-chevron-right class="size-4" aria-hidden="true" />
                    </a>
                </div>
            </nav>

            <div class="mt-3 grid grid-cols-7 gap-1 text-center font-mono text-sm">
                @foreach (['MO','TU','WE','TH','FR','SA','SU'] as $weekday)
                    <span class="pb-2 text-xs text-slate-500 dark:text-slate-400">{{ $weekday }}</span>
                @endforeach
                @for ($i = 1; $i < $monthStart->isoWeekday(); $i++)
                    <span></span>
                @endfor
                @for ($i = 1; $i <= $monthStart->daysInMonth; $i++)
                    @php($day = $monthStart->day($i))
                    @php($date = $day->toDateString())
                    <time datetime="{{ $date }}" aria-current="{{ $day->isSameDay($today) ? 'date' : 'false' }}"
                        class="grid h-11 rounded-lg text-slate-600 aria-[current=date]:font-bold aria-[current=date]:outline-2 aria-[current=date]:outline-[#C5A059] dark:text-slate-300">
                        @if (isset($calendar[$date]))
                            <a wire:key="cell-{{ $date }}-{{ implode('-', $calendar[$date]) }}" x-data="{ types: @js($calendar[$date]) }"
                                href="#day-{{ $date }}" aria-label="{{ $day->format('M j') }}, {{ count($calendar[$date]) }} {{ Str::plural('assignment', count($calendar[$date])) }}"
                                x-bind:href="matching(types).length ? '#day-{{ $date }}' : null"
                                x-bind:aria-label="matching(types).length ? '{{ $day->format('M j') }}, ' + summary(types) : null"
                                x-bind:class="matching(types).length ? 'bg-indigo-50 text-indigo-950 hover:bg-indigo-100 dark:bg-indigo-400/15 dark:text-indigo-100 dark:hover:bg-indigo-400/25' : ''"
                                class="relative grid place-items-center rounded-lg pb-1 transition-colors focus-visible:ring-2 focus-visible:ring-indigo-500 dark:focus-visible:ring-indigo-300">
                                {{ $i }}
                                <span class="absolute bottom-1.5 flex items-center gap-1" aria-hidden="true">
                                    @foreach (array_unique($calendar[$date]) as $type)
                                        <span x-show="roster === 'all' || roster === '{{ $type }}'" class="{{ $markers[$type] }}"></span>
                                    @endforeach
                                </span>
                            </a>
                        @else
                            <span class="grid place-items-center pb-1">{{ $i }}</span>
                        @endif
                    </time>
                @endfor
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-slate-200 pt-3 text-xs text-slate-600 sm:text-sm dark:border-slate-700 dark:text-slate-300">
                @foreach ($markers as $type => $marker)
                    <span class="inline-flex items-center gap-2"><span aria-hidden="true" class="{{ $marker }}"></span>{{ $filters[$type] }}</span>
                @endforeach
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
            @if ($latestImport)
                @php($partialImport = $latestImport->completeness === \App\Enums\ImportCompleteness::Partial)
                <div data-import-freshness class="mt-3 border-b border-slate-200 pb-3 text-xs text-[#4A5568] dark:border-slate-700 dark:text-slate-400">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <h3 class="font-semibold text-slate-800 dark:text-slate-200">Latest import</h3>
                        <a href="#schedule-imports-heading" class="rounded font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Import history</a>
                    </div>
                    <p class="mt-1 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <time datetime="{{ $latestImport->created_at?->utc()->toIso8601String() }}" class="font-mono text-slate-800 dark:text-slate-200">{{ $latestImport->created_at?->utc()->format('M j, Y H:i') }}Z</time>
                        <span @class(['font-semibold', 'text-amber-800 dark:text-amber-300' => $partialImport])>{{ $partialImport ? 'Partial import' : $latestImport->completeness->label() }}</span>
                    </p>
                    <p class="mt-1">{{ $latestImport->label }}{{ $partialImport ? '. Some assignments may be missing.' : '.' }}</p>
                </div>
            @endif
            <div class="mt-2 divide-y divide-slate-200 text-sm dark:divide-slate-700">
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
    <div class="flex flex-col gap-2">
        @forelse ($timeline->days as $day)
            <section aria-labelledby="day-{{ $day['date'] }}" wire:key="day-{{ $day['date'] }}-{{ implode('-', $calendar[$day['date']]) }}" x-data="{ types: @js($calendar[$day['date']]) }" x-show="matching(types).length" class="rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                <h3 id="day-{{ $day['date'] }}" class="flex scroll-mt-24 items-center gap-2 rounded-t-xl bg-slate-50 px-3 py-1.5 font-mono text-sm font-semibold uppercase tracking-wide sm:px-4 dark:bg-slate-800/50 dark:text-slate-300">
                    {{ $icons['day'] }}<time datetime="{{ $day['date'] }}">{{ $day['label'] }}</time>
                    <span class="ml-auto font-sans text-xs font-normal normal-case tracking-normal text-slate-500 dark:text-slate-400" x-text="summary(types)"></span>
                </h3>
                <ul class="divide-y divide-slate-200 border-t border-slate-200 dark:divide-slate-700 dark:border-slate-700">
                    @foreach ($day['entries'] as $entry)
                        @include('schedule.roster-entry')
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
    </div>

    @if ($imports->isNotEmpty())
        <section aria-labelledby="schedule-imports-heading" class="border-t border-[#1B365D]/10 pt-4 dark:border-slate-800">
            <h2 id="schedule-imports-heading" class="scroll-mt-24 text-sm font-semibold text-[#4A5568] dark:text-slate-300">Recent imports</h2>
            <ul class="mt-2 flex flex-col gap-1 text-xs text-[#4A5568] dark:text-slate-400">
                @foreach ($imports as $import)
                    <li wire:key="import-{{ $import->public_id }}">
                        <a href="{{ route('schedule.imports.receipt', ['import' => $import->public_id]) }}" class="wrap-anywhere rounded text-[#0B0E14] underline decoration-[#C5A059] underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">{{ $import->label }}</a>
                        · {{ $import->completeness->label() }}
                        · {{ $import->created_at?->utc()->format('M j H:i') }}Z
                        · {{ $import->outcome() }}
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
