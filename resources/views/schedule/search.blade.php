<x-app-layout>
    <div class="mx-auto flex max-w-5xl flex-col gap-5 px-4 py-6 sm:px-6">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Search flights</h1>
                <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">Find a flight in your saved schedule, saved releases, and confirmed logbook. Use Advanced search to combine filters; every filter applies to the same record. Dates and times are UTC.</p>
            </div>
            <a href="{{ route('schedule.index') }}" class="rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Schedule</a>
        </header>

        @if ($errors->has('q'))
            <p role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">{{ $errors->first('q') }}</p>
        @endif

        @if ($activeFilters !== [])
            <ul aria-label="Active filters" class="flex flex-wrap gap-2" data-active-filters>
                @foreach ($activeFilters as $filter)
                    <li>
                        <a href="{{ $filter['href'] }}" data-remove-filter="{{ $filter['label'] }}"
                            class="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-[#1B365D]/20 bg-white py-1 ps-3 pe-2 text-sm text-[#0B0E14] hover:border-[#1B365D]/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                            <span class="text-xs text-[#4A5568] dark:text-slate-400">{{ $filter['label'] }}</span>
                            <span class="font-mono font-semibold">{{ $filter['value'] }}</span>
                            <x-heroicon-o-x-mark class="h-4 w-4 text-[#4A5568] dark:text-slate-400" aria-hidden="true" />
                            <span class="sr-only">Remove {{ $filter['label'] }} filter</span>
                        </a>
                    </li>
                @endforeach
                @if (count($activeFilters) > 1)
                    <li><a href="{{ route('flights.search') }}" class="inline-flex min-h-9 items-center rounded px-1 text-sm text-[#4A5568] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">Clear all</a></li>
                @endif
            </ul>
        @endif

        <details data-advanced-search="{{ $advancedOpen ? 'open' : 'closed' }}" @if ($advancedOpen) open @endif
            class="group rounded-xl border border-[#1B365D]/15 bg-white dark:border-slate-700 dark:bg-slate-900">
            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 rounded-xl px-4 text-sm font-semibold text-[#1B365D] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059] dark:text-slate-100 [&::-webkit-details-marker]:hidden">
                <span class="flex items-center gap-2">
                    <x-heroicon-o-adjustments-horizontal class="h-5 w-5" aria-hidden="true" />
                    Advanced search
                </span>
                <x-heroicon-o-chevron-down class="h-4 w-4 transition-transform group-open:rotate-180" aria-hidden="true" />
            </summary>

            <form method="GET" action="{{ route('flights.search') }}" role="search" aria-label="Advanced flight search"
                class="grid gap-3 border-t border-[#1B365D]/10 p-4 sm:grid-cols-2 lg:grid-cols-6 dark:border-slate-800">
                @php($value = fn (string $field): string => (string) old($field, $criteria[$field] ?? ''))
                @if ($value('q') !== '')
                    <input type="hidden" name="q" value="{{ $value('q') }}">
                @endif
                <div class="lg:col-span-2">
                    <x-input-label for="search-flight" value="Flight number" />
                    <x-text-input id="search-flight" name="flight" :value="$value('flight')" placeholder="K4 255" autocomplete="off" class="mt-1 block w-full font-mono uppercase" aria-describedby="search-flight-help" />
                    <p id="search-flight-help" class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">K4 255-2, K4255-2, or 255</p>
                    <x-input-error :messages="$errors->get('flight')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="search-from" value="Departure" />
                    <x-text-input id="search-from" name="from" :value="$value('from')" placeholder="ANC" maxlength="4" autocomplete="off" class="mt-1 block w-full font-mono uppercase" />
                    <x-input-error :messages="$errors->get('from')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="search-to" value="Destination" />
                    <x-text-input id="search-to" name="to" :value="$value('to')" placeholder="YHM" maxlength="4" autocomplete="off" class="mt-1 block w-full font-mono uppercase" />
                    <x-input-error :messages="$errors->get('to')" class="mt-1" />
                </div>
                <div class="lg:col-span-2">
                    <x-input-label for="search-tail" value="Tail number" />
                    <x-text-input id="search-tail" name="tail" :value="$value('tail')" placeholder="N773CK" autocomplete="off" class="mt-1 block w-full font-mono uppercase" />
                    <x-input-error :messages="$errors->get('tail')" class="mt-1" />
                </div>
                <div class="lg:col-span-2">
                    <x-input-label for="search-date-from" value="Date (UTC)" />
                    <x-text-input id="search-date-from" type="date" name="date_from" :value="$value('date_from')" class="mt-1 block w-full font-mono" />
                    <x-input-error :messages="$errors->get('date_from')" class="mt-1" />
                </div>
                <div class="lg:col-span-2">
                    <x-input-label for="search-date-to" value="Through (optional)" />
                    <x-text-input id="search-date-to" type="date" name="date_to" :value="$value('date_to')" class="mt-1 block w-full font-mono" />
                    <x-input-error :messages="$errors->get('date_to')" class="mt-1" />
                </div>
                @if (count($sources) > 1)
                    <div class="lg:col-span-2">
                        <x-input-label for="search-source" value="Source" />
                        <select id="search-source" name="source" class="mt-1 block w-full rounded-md border-gray-300 bg-white text-gray-900 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                            <option value="">All sources</option>
                            @foreach ($sources as $option)
                                <option value="{{ $option }}" @selected(old('source', $source) === $option)>{{ \App\View\Models\FlightSearchResultViewModel::SOURCE_LABELS[$option] }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="flex items-end lg:col-span-2">
                    <x-primary-button class="min-h-11">Search</x-primary-button>
                </div>
            </form>
        </details>

        @if ($results === null)
            <p class="rounded-xl bg-white p-5 text-sm text-[#4A5568] dark:bg-slate-900 dark:text-slate-300">Enter a flight number, airport, tail number, or date to search your saved schedule, saved releases, and confirmed logbook entries.</p>
        @else
            <section aria-labelledby="search-results-heading" class="flex flex-col gap-3">
                <h2 id="search-results-heading" class="text-sm font-semibold text-[#4A5568] dark:text-slate-300" role="status">
                    {{ trans_choice('{0} No saved flights match|{1} :count saved flight matches|[2,*] :count saved flights match', $results->total(), ['count' => $results->total()]) }}
                </h2>
                <ul class="flex flex-col gap-2">
                    @forelse ($rows as $row)
                        <li data-search-result="{{ $row->id }}" class="flex flex-col gap-2 rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="font-mono font-bold text-[#1B365D] dark:text-slate-100">{{ $row->designator }}</span>
                                <span class="font-mono text-[#0B0E14] dark:text-slate-200">{{ $row->route }}</span>
                                @if ($row->status)<span class="rounded-full px-2 py-0.5 text-xs {{ $row->statusClasses }}">{{ $row->status }}</span>@endif
                                @if ($row->participation)<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $row->participation }}</span>@endif
                            </span>
                            <ul class="flex flex-col gap-1">
                                @foreach ($row->matches as $match)
                                    <li data-search-match="{{ $match['source'] }}">
                                        <a href="{{ $match['href'] }}" class="grid gap-x-3 rounded-lg px-2 py-1 text-sm hover:bg-[#1B365D]/5 focus-visible:ring-2 focus-visible:ring-[#C5A059] sm:grid-cols-[minmax(0,1fr)_auto] dark:hover:bg-slate-800">
                                            <span class="text-xs font-semibold text-[#1B365D] dark:text-slate-200">{{ $match['label'] }}@if ($match['detail']) <span class="font-normal text-[#4A5568] dark:text-slate-400">· {{ $match['detail'] }}</span>@endif</span>
                                            <span class="font-mono text-sm text-[#0B0E14] sm:text-end dark:text-slate-200">{{ $match['date'] }}@if ($match['time']) · {{ $match['time'] }}@endif</span>
                                            <span class="text-xs text-[#4A5568] dark:text-slate-400">@if ($match['tail'])Tail <span class="font-mono">{{ $match['tail'] }}</span> · @endif Matched on {{ $match['matchedOn'] }}</span>
                                            <span class="text-xs text-[#4A5568] sm:text-end dark:text-slate-400">{{ $match['dateBasis'] }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($row->links !== [])
                                <p class="flex flex-wrap gap-3 border-t border-[#1B365D]/10 pt-2 text-xs dark:border-slate-800">
                                    <span class="text-[#4A5568] dark:text-slate-400">Open</span>
                                    @foreach ($row->links as $link)
                                        <a href="{{ $link['href'] }}" class="font-semibold text-[#1B365D] underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">{{ $link['label'] }}</a>
                                    @endforeach
                                </p>
                            @endif
                        </li>
                    @empty
                        <li class="rounded-xl bg-white p-5 text-sm text-[#4A5568] dark:bg-slate-900 dark:text-slate-300">Remove a filter above, or refine with Advanced search: try fewer filters or a wider date range. Search covers your saved schedule, saved releases, and confirmed logbook entries; previews and drafts stay in their tools.</li>
                    @endforelse
                </ul>
                {{ $results->links() }}
            </section>
        @endif
    </div>
</x-app-layout>
