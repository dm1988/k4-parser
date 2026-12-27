@props(['model', 'calculatorUrl' => null])

<div {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-5 p-3 sm:p-5']) }}>
    <section aria-labelledby="fuel-score-summary-heading" class="flex min-w-0 flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#4A5568] dark:text-slate-400">Source release fields</p>
                <h3 id="fuel-score-summary-heading" class="text-base font-bold text-[#1B365D] dark:text-slate-100">Fuel summary <x-flight-release.planning-qualifier :show="$model->isPreliminary()" /></h3>
            </div>

            @if ($calculatorUrl)
                <a href="{{ $calculatorUrl }}" target="_blank" rel="noopener noreferrer"
                    class="ms-auto inline-flex w-fit items-center gap-2 rounded-lg bg-[#1B365D] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#142a49] focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059] focus-visible:ring-offset-2 dark:bg-[#C5A059] dark:text-[#0B0E14] dark:hover:bg-[#d3b271] dark:focus-visible:ring-offset-slate-900">
                    Open offline fuel calculator <span class="sr-only">(opens in a new tab)</span>
                </a>
            @endif
        </div>

        <dl class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($model->fuelScoreFields() as $field)
                <div class="flex min-w-0 flex-col gap-1 rounded-lg border border-[#1B365D]/10 bg-white px-3 py-2.5 dark:border-slate-700 dark:bg-slate-900">
                    <dt class="text-xs font-normal uppercase tracking-[0.16em] text-[#4A5568] dark:text-slate-400">
                        {{ $field['label'] }}
                    </dt>
                    <dd class="flex flex-wrap items-baseline gap-1 break-words font-mono leading-tight text-[#0B0E14] dark:text-slate-100">
                        <span class="text-xl font-bold">{{ $field['value'] ?? 'Not present in this release' }}</span>
                        @if ($field['unit'])
                            <span class="text-xs font-normal text-[#4A5568]/70 dark:text-slate-500">{{ $field['unit'] }}</span>
                        @endif
                    </dd>
                    @if ($field['userValue'] !== null)
                        <dd class="text-xs text-[#4A5568] dark:text-slate-400">
                            <span class="font-semibold text-[#1B365D] dark:text-[#C5A059]">Yours</span>
                            <span class="font-mono">{{ $field['userValue'] }}</span>
                        </dd>
                    @endif
                </div>
            @endforeach
        </dl>
    </section>

    @if ($model->fuelScoreWaypoints() !== [])
        @php
            $waypoints = $model->fuelScoreWaypoints();
            $firCrossingCount = count(array_filter($waypoints, fn (array $waypoint): bool => $waypoint['kind'] === 'fir'));
            $hasCalculatedFuel = in_array(true, array_column($waypoints, 'remainingFuelCalculated'), true);
        @endphp

        <section aria-labelledby="fuel-waypoint-heading" class="flex min-w-0 flex-col gap-3" x-data="{ showFirCrossings: false }">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#4A5568] dark:text-slate-400">Release waypoints</p>
                    <h3 id="fuel-waypoint-heading" class="text-base font-bold text-[#1B365D] dark:text-slate-100">Waypoint fuel <x-flight-release.planning-qualifier :show="$model->isPreliminary()" /></h3>
                </div>

                @if ($firCrossingCount > 0)
                    <button
                        type="button"
                        x-on:click="showFirCrossings = ! showFirCrossings"
                        x-bind:aria-pressed="showFirCrossings.toString()"
                        aria-pressed="false"
                        class="min-h-11 rounded-lg px-3 text-sm font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-4 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200"
                    >
                        <span x-text="showFirCrossings ? 'Hide FIR crossings' : 'Show FIR crossings ({{ $firCrossingCount }})'">Show FIR crossings ({{ $firCrossingCount }})</span>
                    </button>
                @endif
            </div>

            <div class="overflow-x-auto rounded-lg border border-[#1B365D]/10 bg-white dark:border-slate-700 dark:bg-slate-900">
                <table class="min-w-full divide-y divide-[#1B365D]/10 text-left text-xs dark:divide-slate-700">
                    <thead class="bg-[#F4F7FA] text-xs uppercase tracking-[0.14em] text-[#4A5568] max-sm:tracking-normal dark:bg-slate-800 dark:text-slate-400">
                        <tr>
                            <th class="px-2 py-2 font-semibold sm:px-3" scope="col">Waypoint</th>
                            <th class="px-2 py-2 font-semibold max-sm:hidden sm:px-3" scope="col">Leg</th>
                            <th class="px-2 py-2 font-semibold sm:px-3" scope="col">Cumulative</th>
                            <th class="px-2 py-2 font-semibold sm:px-3" scope="col">Remaining fuel</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#1B365D]/10 font-mono text-[#0B0E14] dark:divide-slate-800 dark:text-slate-100">
                        @foreach ($waypoints as $waypoint)
                            <tr
                                @if ($waypoint['kind'] === 'fir')
                                    hidden
                                    x-bind:hidden="! showFirCrossings"
                                    class="text-[#4A5568] dark:text-slate-400"
                                @endif
                            >
                                @if ($waypoint['isEtopsBoundary'])
                                    <th class="whitespace-nowrap border-l-4 border-[#C5A059] px-2 py-2 text-left font-bold text-[#1B365D] sm:px-3 dark:text-[#C5A059]" scope="row">
                                        {{ $waypoint['displayLabel'] }}
                                        <span class="block text-xs font-normal text-[#4A5568] dark:text-slate-400">{{ $waypoint['identifier'] }}</span>
                                    </th>
                                @else
                                    <th class="whitespace-nowrap px-2 py-2 text-left font-bold sm:px-3" scope="row">{{ $waypoint['displayLabel'] }}</th>
                                @endif
                                <td class="whitespace-nowrap px-2 py-2 max-sm:hidden sm:px-3">{{ $waypoint['legDurationMinutes'] === null ? '—' : $waypoint['legDurationMinutes'].' min' }}</td>
                                <td class="whitespace-nowrap px-2 py-2 sm:px-3">{{ $waypoint['cumulativeDurationMinutes'] === null ? '—' : $waypoint['cumulativeDurationMinutes'].' min' }}</td>
                                <td class="whitespace-nowrap px-2 py-2 sm:px-3">
                                    {{ $waypoint['remainingFuel'] ?? '—' }}
                                    @if ($waypoint['remainingFuelCalculated'])
                                        <span class="ms-1 font-sans text-xs text-[#4A5568] max-sm:ms-0 max-sm:block dark:text-slate-400">calc</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="text-xs leading-5 text-[#4A5568] dark:text-slate-400">
                — means the release doesn't list that value.
                @if ($hasCalculatedFuel)
                    <span class="font-semibold">calc</span>: takeoff fuel minus the release's planned burn (TBO), rounded to the nearest 100.
                @endif
            </p>
        </section>
    @endif

    <aside class="rounded-lg border border-amber-300/70 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-400/25 dark:bg-amber-400/10 dark:text-amber-100">
        <div class="flex items-start gap-3">
            <x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" />
            <div class="flex min-w-0 flex-col gap-1">
                <p class="font-bold">Release values and simple calculations</p>
                <p class="leading-5">Fuel quantities come from the release. Remaining fuel marked calc is worked out from release values. This view does not determine compliance or assess dispatchability.</p>
            </div>
        </div>
    </aside>
</div>
