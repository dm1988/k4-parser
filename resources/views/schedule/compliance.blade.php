<div wire:key="checks-{{ $entry['id'] }}" class="space-y-3 rounded-lg bg-slate-50 p-3 text-sm text-slate-800 dark:bg-slate-950 dark:text-slate-200"
    x-data="{
        supply(field) {
            const input = document.getElementById('fact-' + field);
            for (let parent = input?.parentElement; parent; parent = parent.parentElement) {
                if (parent.tagName === 'DETAILS') parent.open = true;
            }
            input?.scrollIntoView({ block: 'center' });
            input?.focus();
        },
    }">
    @if ($missingEvidence !== [])
        @php
            $conflicts = count(array_keys(array_column($findings, 'status'), 'Potential conflict', true));
        @endphp
        <section aria-labelledby="missing-evidence-heading" data-missing-evidence class="rounded-lg border border-[#C5A059]/60 bg-amber-50 p-3 dark:border-amber-700/60 dark:bg-amber-950/30">
            <h4 id="missing-evidence-heading" class="font-semibold text-amber-900 dark:text-amber-200">Insufficient data. {{ count($missingEvidence) }} {{ Str::plural('item', count($missingEvidence)) }} needed</h4>
            @if ($conflicts)
                <p class="mt-1 font-semibold text-red-700 dark:text-red-300">{{ $conflicts }} potential {{ Str::plural('conflict', $conflicts) }} already found. See the findings below.</p>
            @endif
            <ul class="mt-2 flex flex-col gap-1">
                @foreach ($missingEvidence as $item)
                    <li class="flex flex-wrap items-center justify-between gap-x-3">
                        <span>{{ $item['label'] }}</span>
                        @if ($item['field'])
                            <button type="button" x-on:click="supply('{{ $item['field'] }}')" class="min-h-9 rounded text-xs font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">Add<span class="sr-only"> {{ $item['label'] }}</span></button>
                        @else
                            <span class="w-full text-xs text-[#4A5568] dark:text-slate-300">{{ $item['action'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (array_intersect_key($inherited, array_flip(['bounds', 'crew', 'authority', 'cargo', 'agreement', 'sameElection'])))
        <p class="text-xs">From company settings and schedule · {{ implode(' · ', array_filter([
            $inherited['bounds'] ?? null,
            !empty($inherited['sameElection']) ? 'Same Part 117 election for both cargo categories' : null,
            isset($inherited['crew']) ? $inherited['crew'].' operating pilots' : null,
            ['standard' => 'Supplemental', 'domestic' => 'Domestic', 'flag' => 'Flag', 'other' => 'Alternate rules'][$inherited['authority'] ?? ''] ?? null,
            isset($inherited['cargo']) ? ($inherited['cargo'] === 'other_cargo' ? 'Other cargo' : 'US government contract') : null,
            !empty($inherited['agreement']) ? 'Kalitta 2021 Part I' : null,
        ])) }}</p>
    @endif
    @if (array_diff_key($facts, ['complete' => true]))
        <p class="text-xs font-semibold">Event overrides take priority · {{ count(array_diff_key($facts, ['complete' => true])) }} saved</p>
    @endif
    <form wire:submit="checkSchedule('{{ $entry['reference'] }}')" x-data="{ changed: false }" x-on:input="changed = true" x-on:submit="changed = false">
        <details>
            <summary class="cursor-pointer rounded font-semibold focus-visible:ring-2 focus-visible:ring-[#C5A059]">Event overrides and missing evidence</summary>
            <p class="my-2 text-xs">Use records effective on the assignment date. Check carrier elections and all legs before confirming. Saved answers apply only to this assignment. Verify coverage each time. Leave unknown facts blank.</p>
            @if (!empty($inherited['unlinked']))
                <p class="mb-2 text-xs">No linked duty. For a single-leg duty, enter confirmed UTC bounds. For multiple legs, import the duty period.</p>
                <div class="mb-3 grid gap-2 sm:grid-cols-2">
                    @foreach (['report' => 'Report', 'release' => 'Release'] as $key => $label)
                        <label>{{ $label }} (UTC)<input id="fact-{{ $key }}" type="datetime-local" wire:model="facts.{{ $key }}" class="block w-full rounded-md text-sm dark:bg-slate-900"></label>
                    @endforeach
                </div>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                @php
                    $options = [
                    'authority' => ['Confirmed all-cargo rules', ['standard' => 'Supplemental · standard (§121.513 excluded)', 'domestic' => 'Domestic · §121.471', 'flag' => 'Flag · two pilots', 'other' => 'Alternate, deviation or other']],
                    'cargo' => ['Part 117 election category', ['government_contract_cargo' => 'US government contract', 'other_cargo' => 'Other cargo']],
                    'crew' => ['Operating pilots throughout duty', [2 => '2', 3 => '3', 4 => '4', 5 => '5 or more']],
                    'concurrence' => ['Crew concurrence for a later extension', ['yes' => 'Confirmed', 'no' => 'Declined']],
                    'offBase' => ['Confirmed §18.C.4 deadhead exception into days off away from base', ['yes' => 'Applies', 'no' => 'Does not apply']],
                    'captains' => ['Captains on board', ['two' => 'At least two', 'one' => 'Fewer than two']],
                    'pairing' => ['Previous pairing including deadheads', ['domestic' => 'Wholly domestic', 'international' => 'International or mixed']],
                    'priorCrew' => ['Previous duty pilots', [2 => '2', 3 => '3', 4 => '4 or more']],
                    'contact' => ['During rest', ['clear' => 'No required restart', 'restart' => 'Unwaived interruption']],
                    'notice' => ['1-in-7 assignment', ['valid' => 'Original or moved with advance notice', 'late' => 'Retroactive or moved without advance notice']],
                    ];
                    $required = array_diff_key(array_flip(['authority', 'cargo', 'crew', 'notice']), $inherited);
                    if (!empty($inherited['sameElection'])) {
                        unset($required['cargo']);
                    }
                    if (empty($inherited['marker'])) {
                        unset($required['notice'], $options['notice']);
                    }
                    if (!empty($inherited['relief'])) {
                        $options = array_intersect_key($options, array_flip(['authority','cargo','notice','crew']));
                        if (($facts['authority'] ?? $inherited['authority'] ?? null) !== 'flag') {
                            unset($required['crew']);
                        }
                    }
                @endphp
                @foreach ([array_intersect_key($options, $required), array_diff_key($options, $required)] as $group)
                    @if ($loop->last)
                        <details class="sm:col-span-2">
                            <summary class="cursor-pointer">Change defaults or add exceptions</summary>
                            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    @endif
                    @foreach ($group as $key => [$label, $choices])
                        <label class="text-xs">{{ $label }}
                            <select id="fact-{{ $key }}" wire:model="facts.{{ $key }}" class="mt-1 block w-full rounded-md text-sm dark:bg-slate-900">
                                <option value="">{{ isset($inherited[$key]) ? 'Use default' : 'Unknown' }}</option>
                                @foreach ($choices as $value => $choice)
                                    <option value="{{ $value }}">{{ $choice }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                    @if ($loop->last)
                            </div>
                        </details>
                    @endif
                @endforeach
                @if (empty($inherited['relief']))
                <details class="sm:col-span-2">
                    <summary class="cursor-pointer">Additional flight, travel and rest evidence</summary>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2">
                @foreach ([
                    'travel' => 'Required nonlocal travel began before report (UTC)',
                    'deck' => 'Peak scheduled flight deck minutes in 24 h',
                    'aloft' => 'Peak scheduled aloft minutes in 24 h',
                    'beforeBreak' => 'Minutes flown since rest before intervening relief',
                    'breakAfter' => 'Scheduled flight duty minutes before relief',
                    'breakLength' => 'Intervening relief minutes',
                    'flown' => 'Peak actual flight minutes in 24 h before rest', 'extension' => 'Prior extension minutes with extra rest requested', 'ground' => 'Actual uninterrupted ground rest began (UTC)', 'checkin' => 'Company check-in (UTC)', 'room' => 'Room assigned (UTC)', 'assignment' => 'Earlier assignment after check-in (UTC)', 'restart' => 'Last rest restart (UTC)', 'change' => 'Positive contact for change ≥10 h before departure (UTC)'] as $key => $label)
                    <label class="text-xs">{{ $label }}
                        <input id="fact-{{ $key }}" type="{{ in_array($key, ['flown', 'extension', 'deck', 'aloft', 'beforeBreak', 'breakAfter', 'breakLength'], true) ? 'number' : 'datetime-local' }}" wire:model="facts.{{ $key }}" class="mt-1 block w-full rounded-md text-sm dark:bg-slate-900">
                    </label>
                @endforeach
                    </div>
                </details>
                @endif
            </div>
            @foreach (['agreement' => 'The 2021 Kalitta Part I clauses apply after checking amendments and letters.', 'utc' => 'The applicable FAR seven-day window uses UTC calendar days.', 'complete' => 'I verified continuous coverage from six UTC days before through six days after this date, including other flying, travel, releases, reserve, rest and any changes.'] as $key => $label)
                @if (!empty($inherited[$key]))
                    <details class="mt-2 text-xs"><summary class="cursor-pointer">{{ $key === 'agreement' ? 'Change agreement confirmation' : 'Change UTC confirmation' }}</summary><label>{{ $label }}
                        <select id="fact-{{ $key }}" wire:model="facts.{{ $key }}" class="block rounded-md text-xs dark:bg-slate-900">
                            <option value="">Use company confirmation</option>
                            <option value="0">Unconfirmed for this event</option>
                        </select>
                    </label></details>
                    @continue
                @endif
                <label class="mt-3 flex items-start gap-2 text-xs"><input id="fact-{{ $key }}" type="checkbox" wire:model="facts.{{ $key }}">{{ $label }}</label>
            @endforeach
            <button type="submit" wire:loading.attr="disabled" wire:target="checkSchedule('{{ $entry['reference'] }}')" class="mt-3 rounded-lg bg-[#1B365D] px-4 py-2 font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:cursor-wait disabled:opacity-60">Save and recalculate</button>
            <button type="button" wire:click="clearEvidence" class="ml-2 text-xs underline">Clear event overrides</button>
        </details>
        <p x-show="changed" x-cloak class="mt-2 text-xs">Recalculate to apply changes.</p>
        <x-input-error :messages="$errors->all()" />
        <p class="mt-3 text-xs text-[#4A5568] dark:text-slate-400">Scheduled estimates · UTC · Each finding covers only the cited rule. Times are hours and minutes. Weekly results show the shortest relief across seven windows containing this UTC date.</p>
        <ul x-show="!changed" aria-live="polite" class="mt-2 divide-y divide-slate-200 dark:divide-slate-700">
            @foreach ($findings as $finding)
                <li class="py-2">
                    <div class="flex flex-wrap justify-between gap-1">
                        <strong>{{ $finding['rule'] }}</strong>
                        <span @class(['font-semibold', 'text-red-700 dark:text-red-300' => $finding['status'] === 'Potential conflict'])>{{ $finding['status'] }}</span>
                    </div>
                    <p class="mt-1 text-xs tabular-nums">{{ $finding['detail'] }}</p>
                </li>
            @endforeach
        </ul>
    </form>
</div>
