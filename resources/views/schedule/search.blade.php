<x-app-layout>
    <div class="mx-auto flex max-w-5xl flex-col gap-5 px-4 py-6 sm:px-6">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Search flights</h1>
                <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">Find a flight in your saved schedule. Every filter applies to the same flight. Dates and times are UTC.</p>
            </div>
            <a href="{{ route('schedule.index') }}" class="rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Schedule</a>
        </header>

        <form method="GET" action="{{ route('flights.search') }}" role="search" aria-label="Search saved flights"
            class="grid gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 sm:grid-cols-2 lg:grid-cols-6 dark:border-slate-700 dark:bg-slate-900">
            @php($value = fn (string $field): string => (string) old($field, $criteria[$field] ?? ''))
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
            <div class="flex items-end gap-3 lg:col-span-2">
                <x-primary-button class="min-h-11">Search</x-primary-button>
                @if ($results !== null)
                    <a href="{{ route('flights.search') }}" class="min-h-11 content-center rounded text-sm text-[#4A5568] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">Clear</a>
                @endif
            </div>
        </form>

        @if ($results === null)
            <p class="rounded-xl bg-white p-5 text-sm text-[#4A5568] dark:bg-slate-900 dark:text-slate-300">Enter a flight number, airport, tail number, or date to search proposed and scheduled flights you saved to your schedule.</p>
        @else
            <section aria-labelledby="search-results-heading" class="flex flex-col gap-3">
                <h2 id="search-results-heading" class="text-sm font-semibold text-[#4A5568] dark:text-slate-300" role="status">
                    {{ trans_choice('{0} No saved flights match|{1} :count saved flight matches|[2,*] :count saved flights match', $results->total(), ['count' => $results->total()]) }}
                </h2>
                <ul class="flex flex-col gap-2">
                    @forelse ($rows as $row)
                        <li>
                            <a href="{{ $row->href }}" data-search-result="{{ $row->id }}"
                                class="grid gap-1 rounded-xl border border-[#1B365D]/15 bg-white p-4 transition hover:border-[#1B365D]/40 focus-visible:ring-2 focus-visible:ring-[#C5A059] sm:grid-cols-[minmax(0,1fr)_auto] dark:border-slate-700 dark:bg-slate-900">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono font-bold text-[#1B365D] dark:text-slate-100">{{ $row->designator }}</span>
                                    <span class="font-mono text-[#0B0E14] dark:text-slate-200">{{ $row->route }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-xs {{ $row->statusClasses }}">{{ $row->status }}</span>
                                    @if ($row->participation)<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $row->participation }}</span>@endif
                                </span>
                                <span class="font-mono text-sm text-[#0B0E14] sm:text-end dark:text-slate-200">{{ $row->date }} · {{ $row->departure }}</span>
                                <span class="text-xs text-[#4A5568] dark:text-slate-400">{{ $row->source }}@if ($row->tail) · Tail <span class="font-mono">{{ $row->tail }}</span>@endif · Matched on {{ $matchedOn }}</span>
                                <span class="text-xs text-[#4A5568] sm:text-end dark:text-slate-400">{{ $row->dateBasis }}</span>
                            </a>
                        </li>
                    @empty
                        <li class="rounded-xl bg-white p-5 text-sm text-[#4A5568] dark:bg-slate-900 dark:text-slate-300">Try fewer filters or a wider date range. Search covers flights saved to your schedule; previews you have not saved stay in their tools.</li>
                    @endforelse
                </ul>
                {{ $results->links() }}
            </section>
        @endif
    </div>
</x-app-layout>
