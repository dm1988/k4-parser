@props(['model'])

<div {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-6 p-4 sm:p-6']) }}>
    <div class="grid min-w-0 grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4 sm:gap-5">
        <x-flight-release.overview-card
            :task="\App\Enums\FlightPlanTask::Fms"
            title="Route"
            icon="calculator"
            :availability="$model->availabilityFor(\App\Enums\FlightPlanTask::Fms)"
        >
            <x-slot:badge>
                <x-flight-release.planning-qualifier :show="$model->isPreliminary()" />
            </x-slot:badge>
            <dl class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                <x-flight-release.metric label="Alternate" :value="$model->alternate()" empty-text="Not present in this release" />
                <x-flight-release.metric label="Initial altitude" :value="$model->overviewInitialAltitude()" empty-text="Not present in this release" />
                <x-flight-release.metric label="Distance" :value="$model->overviewRouteDistance()" empty-text="Not present in this release" />
            </dl>
        </x-flight-release.overview-card>

        <x-flight-release.overview-card
            :task="\App\Enums\FlightPlanTask::ReviewMelCdl"
            title="MEL / CDL restrictions"
            icon="wrench-screwdriver"
            :availability="$model->availabilityFor(\App\Enums\FlightPlanTask::ReviewMelCdl)"
            :show-action="$model->hasOverviewMelCdlItems()"
            :show-status="false"
            :surface-classes="$model->overviewMelCdlCardClasses()"
            action-label="Review MEL / CDL Details"
        >
            @if ($model->hasOverviewMelCdlItems())
                <div class="flex flex-col gap-3">
                    <x-flight-release.overview-stat
                        :value="$model->overviewMelCdlItemCount()"
                        label="Active MEL/CDL restrictions"
                        :accessible-label="$model->overviewMelCdlItemCountLabel()"
                    />
                    <p class="text-sm font-medium leading-5 text-[#4A5568] dark:text-slate-300">
                        Review the source-listed MEL/CDL items and associated limitations.
                    </p>
                </div>
            @elseif ($model->overviewMelCdlStatus() === \App\Enums\MaintenanceListingStatus::NoneListed)
                <div class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2.5 text-sm font-medium text-[#4A5568] dark:bg-slate-800 dark:text-slate-300">
                    <x-heroicon-o-check-circle class="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                    <span><span class="font-bold">None listed.</span> The maintenance section lists no MEL/CDL restrictions.</span>
                </div>
            @else
                <p class="flex items-start gap-2 text-sm font-medium leading-5 text-amber-900 dark:text-amber-200">
                    <x-heroicon-o-exclamation-triangle class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span><span class="font-bold">Not present in this release.</span> No maintenance section was found, so MEL/CDL status is unknown.</span>
                </p>
            @endif
        </x-flight-release.overview-card>

        @if (($maintenanceNotes = $model->maintenanceRelatedNotes()) !== [])
            <x-flight-release.overview-card
                :task="\App\Enums\FlightPlanTask::Notes"
                title="Maintenance in notes"
                icon="clipboard-document-list"
                :availability="$model->availabilityFor(\App\Enums\FlightPlanTask::Notes)"
                :show-status="false"
                surface-classes="border-amber-500/30 border-l-4 border-l-amber-500 bg-amber-500/5 backdrop-blur dark:border-amber-400/30 dark:border-l-amber-400 dark:bg-amber-400/10"
                action-label="View in Notes"
            >
                <div class="flex flex-col gap-2">
                    <p class="text-xs font-medium leading-5 text-amber-900 dark:text-amber-200">
                        {{ count($maintenanceNotes) === 1 ? 'A dispatcher note mentions' : count($maintenanceNotes).' dispatcher notes mention' }} maintenance. Not listed by the release as maintenance items.
                    </p>
                    <p class="whitespace-pre-wrap break-words text-sm leading-6 text-[#0B0E14] dark:text-slate-100">{{ $maintenanceNotes[0] }}</p>
                </div>
            </x-flight-release.overview-card>
        @endif

        @if ($model->showOverviewWeightAndFuel() && $model->hasOverviewWeightBalanceAlerts())
            <x-flight-release.overview-card
                :task="\App\Enums\FlightPlanTask::WeightAndBalance"
                title="Weight & Balance"
                icon="scale"
                :availability="$model->availabilityFor(\App\Enums\FlightPlanTask::WeightAndBalance)"
                :show-status="false"
                :surface-classes="$model->overviewWeightBalanceAlertCardClasses()"
            >
                <x-flight-release.overview-stat
                    :value="$model->overviewWeightBalanceAlertCount()"
                    :label="$model->overviewWeightBalanceAlertSummary()"
                    :accessible-label="$model->overviewWeightBalanceAlertCountLabel()"
                />
            </x-flight-release.overview-card>
        @endif

        @if ($model->hasSlotTimes())
            <x-flight-release.overview-card
                :task="\App\Enums\FlightPlanTask::SlotTimes"
                title="Slot times"
                icon="clock"
                :availability="$model->availabilityFor(\App\Enums\FlightPlanTask::SlotTimes)"
                :show-status="false"
                :surface-classes="$model->overviewSlotCardClasses()"
            >
                <div class="flex flex-col gap-3">
                    <x-flight-release.overview-stat
                        :value="$model->overviewSlotCount()"
                        :label="$model->overviewSlotLabel()"
                        :accessible-label="$model->overviewSlotSummary()"
                    />
                    <ul class="flex flex-wrap gap-x-4 gap-y-1 font-mono text-sm font-semibold text-[#1B365D] dark:text-slate-100">
                        @foreach ($model->overviewSlotTimes() as $slotTime)
                            <li>{{ $slotTime }}</li>
                        @endforeach
                    </ul>
                    @foreach ($model->overviewSlotAlerts() as $alert)
                        <p class="flex items-start gap-2 text-sm font-medium text-amber-800 dark:text-amber-200">
                            <x-heroicon-o-exclamation-triangle class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>{{ $alert }}</span>
                        </p>
                    @endforeach
                </div>
            </x-flight-release.overview-card>
        @endif

        @if ($model->showOverviewWeightAndFuel())
            @php($userRampFuelCautions = $model->overviewUserRampFuelCautions())
            <x-flight-release.overview-card
                :task="\App\Enums\FlightPlanTask::FuelScore"
                title="Ramp Fuel"
                icon="chart-bar-square"
                :availability="$model->availabilityFor(\App\Enums\FlightPlanTask::FuelScore)"
                :full-card-action="false"
                :surface-classes="$userRampFuelCautions === [] ? null : 'border-amber-500/30 border-l-4 border-l-amber-500 bg-amber-500/5 backdrop-blur dark:border-amber-400/30 dark:border-l-amber-400 dark:bg-amber-400/10'"
                id="overview-ramp-fuel-card"
            >
                <x-slot:badge>
                    <x-flight-release.b44-badge :label="$model->b44BadgeLabel()" />
                </x-slot:badge>

                @if ($rampFuel = $model->overviewRampFuel())
                    <div class="flex flex-col gap-4">
                        <div class="flex flex-col gap-1">
                            <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#4A5568] dark:text-slate-400">Planned</p>
                            <x-flight-release.overview-stat
                                :value="$rampFuel['value']"
                                :unit="$rampFuel['unit']"
                                :label="$rampFuel['taxiLabel']"
                                :accessible-label="$rampFuel['accessibleLabel']"
                            />
                        </div>

                        @if ($userRampFuel = $model->overviewUserRampFuel())
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-t border-[#1B365D]/10 pt-3 dark:border-slate-700">
                                <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#4A5568] dark:text-slate-400">Your ramp fuel</p>
                                <p class="flex items-baseline gap-1.5" aria-label="{{ $userRampFuel['accessibleLabel'] }}">
                                    <span aria-hidden="true" class="font-mono text-2xl font-black text-[#1B365D] dark:text-[#C5A059]">{{ $userRampFuel['value'] }}</span>
                                    <span aria-hidden="true" class="text-sm font-medium text-[#4A5568] dark:text-slate-300">{{ $userRampFuel['unit'] }}</span>
                                </p>
                                @if ($userRampFuel['takeoffLabel'] !== null)
                                    <p class="w-full text-xs text-[#4A5568] dark:text-slate-400">{{ $userRampFuel['takeoffLabel'] }}</p>
                                @endif
                            </div>
                        @endif

                        <form wire:submit="saveUserRampFuel" class="flex flex-col gap-1.5">
                            <label for="overview-user-ramp-fuel" class="text-xs font-semibold text-[#1B365D] dark:text-slate-200">
                                {{ $userRampFuel ? 'Change your ramp fuel' : 'Enter your ramp fuel' }} ({{ $model->overviewUserRampFuelUnit() }})
                            </label>
                            <div class="flex gap-2">
                                <input
                                    id="overview-user-ramp-fuel"
                                    type="text"
                                    inputmode="decimal"
                                    autocomplete="off"
                                    placeholder="{{ $model->overviewUserRampFuelUnit() === 'LB' ? 'e.g. 165 or 165000' : 'Fuel amount' }}"
                                    wire:model="userRampFuelEntry"
                                    @error('userRampFuelEntry') aria-invalid="true" @enderror
                                    aria-describedby="overview-user-ramp-fuel-error"
                                    class="h-10 min-w-0 flex-1 rounded-lg border-slate-300 bg-white font-mono text-sm text-[#0B0E14] focus:border-[#C5A059] focus:ring-[#C5A059] aria-invalid:border-red-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:aria-invalid:border-red-400"
                                />
                                <button
                                    type="submit"
                                    wire:loading.attr="disabled"
                                    wire:target="saveUserRampFuel,clearUserRampFuel"
                                    class="h-10 shrink-0 rounded-lg bg-[#1B365D] px-3 text-xs font-bold text-white transition hover:bg-[#1B365D]/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:cursor-wait disabled:opacity-70 dark:bg-[#C5A059] dark:text-[#0B0E14] dark:hover:bg-[#C5A059]/90"
                                >
                                    Save
                                </button>
                                @if ($userRampFuel)
                                    <button
                                        type="button"
                                        wire:click="clearUserRampFuel"
                                        wire:loading.attr="disabled"
                                        wire:target="saveUserRampFuel,clearUserRampFuel"
                                        class="h-10 shrink-0 rounded-lg px-2 text-xs font-semibold text-[#4A5568] underline-offset-2 hover:underline focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:cursor-wait disabled:opacity-70 dark:text-slate-300"
                                    >
                                        Use planned
                                    </button>
                                @endif
                            </div>
                            <p id="overview-user-ramp-fuel-error" class="text-xs text-red-700 dark:text-red-400" @error('userRampFuelEntry') @else hidden @enderror>
                                @error('userRampFuelEntry'){{ $message }}@enderror
                            </p>
                        </form>

                        @if ($userRampFuelCautions !== [])
                            <ul class="flex flex-col gap-1.5" aria-label="Ramp fuel cautions">
                                @foreach ($userRampFuelCautions as $caution)
                                    <li class="flex items-start gap-2 text-sm font-medium text-amber-800 dark:text-amber-200">
                                        <x-heroicon-o-exclamation-triangle class="h-4 w-4 shrink-0" aria-hidden="true" />
                                        <span>{{ $caution }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @else
                    <p class="text-sm text-[#4A5568] dark:text-slate-300">Not present in this release</p>
                @endif
            </x-flight-release.overview-card>
        @endif

        <x-flight-release.overview-card
            :task="\App\Enums\FlightPlanTask::Overview"
            title="GENDEC"
            icon="document-text"
            :availability="$model->availabilityFor(\App\Enums\FlightPlanTask::Overview)"
            :show-action="false"
            :show-status="false"
            :surface-classes="$model->overviewGendecCardClasses()"
            id="overview-gendec-card"
        >
            <p @class([
                'flex items-start gap-2 text-sm font-medium leading-5',
                'text-amber-900 dark:text-amber-200' => $model->overviewGendecNeedsReview(),
                'text-[#4A5568] dark:text-slate-300' => ! $model->overviewGendecNeedsReview(),
            ])>
                @if ($model->overviewGendecNeedsReview())
                    <x-heroicon-o-exclamation-triangle class="h-4 w-4 shrink-0" aria-hidden="true" />
                @elseif ($model->hasGeneralDeclaration())
                    <x-heroicon-o-check-circle class="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                @endif
                <span>{{ $model->overviewGendecMessage() }}</span>
            </p>
        </x-flight-release.overview-card>

        @if ($model->shouldShowEtopsOverviewCard())
            <x-flight-release.overview-card
                :task="\App\Enums\FlightPlanTask::Etops"
                title="ETOPS evidence"
                icon="globe-alt"
                :availability="$model->availabilityFor(\App\Enums\FlightPlanTask::Etops)"
            >
                <x-slot:badge>
                    <x-flight-release.planning-qualifier :show="$model->isPreliminary()" />
                </x-slot:badge>
                @if (($etopsRatingMinutes = $model->overviewEtopsRatingMinutes()) !== null)
                    <x-flight-release.overview-stat
                        :value="$etopsRatingMinutes"
                        unit="min"
                        :label="$model->overviewEtpCountLabel() ?? 'ETP points not present in this release'"
                        :accessible-label="'ETOPS time: '.$model->overviewEtopsTime()"
                    />
                @else
                    <div class="flex flex-col gap-1 text-sm font-normal leading-5 text-[#4A5568] dark:text-slate-300">
                        <p>ETOPS time: Not present in this release</p>
                        <p>{{ $model->overviewEtpCountLabel() ?? 'ETP points: Not present in this release' }}</p>
                    </div>
                @endif
            </x-flight-release.overview-card>
        @endif
    </div>

    <section aria-labelledby="overview-support-status-heading" class="overflow-hidden rounded-xl border border-[#1B365D]/10 bg-white dark:border-slate-700 dark:bg-slate-900">
        <header class="border-b border-[#1B365D]/10 bg-[#F8F9FA] px-4 py-3 dark:border-slate-700 dark:bg-slate-800">
            <h3 id="overview-support-status-heading" class="text-xs font-bold uppercase tracking-[0.16em] text-[#1B365D] dark:text-slate-200">
                Operational support status
            </h3>
        </header>

        <div class="grid grid-cols-1 gap-px bg-[#1B365D]/10 dark:bg-slate-700 sm:grid-cols-2 xl:grid-cols-[repeat(auto-fit,minmax(0,1fr))]">
            @foreach ($model->overviewUnsupportedIndicators() as $indicator)
                <div class="flex min-w-0 items-center justify-between gap-3 bg-white px-4 py-3 dark:bg-slate-900">
                    <span class="shrink-0 text-sm font-semibold text-[#0B0E14] dark:text-slate-100">{{ $indicator['label'] }}</span>
                    <x-flight-release.status
                        :availability="$indicator['availability']"
                        :label="$indicator['statusLabel'] ?? null"
                        :compact="true"
                        :show-available="true"
                        :tone="$indicator['tone'] ?? null"
                        :wrap="true"
                    />
                </div>
            @endforeach
        </div>
    </section>

    <details class="group overflow-hidden rounded-xl border border-[#1B365D]/10 bg-white dark:border-slate-700 dark:bg-slate-900">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 bg-[#F8F9FA] px-4 py-3 text-left focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#C5A059] dark:bg-slate-800 [&::-webkit-details-marker]:hidden">
            <span class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.16em] text-[#1B365D] dark:text-slate-200">
                <x-heroicon-o-building-office-2 class="h-4 w-4" />
                Airport details
            </span>
            <x-heroicon-o-chevron-down class="h-4 w-4 text-[#4A5568] transition group-open:rotate-180 dark:text-slate-400" />
        </summary>

        <div class="grid divide-y divide-[#1B365D]/10 border-t border-[#1B365D]/10 dark:divide-slate-700 dark:border-slate-700 md:grid-cols-3 md:divide-x md:divide-y-0">
            <x-flight-release.airport-detail-column
                label="Departure"
                :airport="$model->departureAirport()"
                fallback="Airport details unavailable."
            />
            <x-flight-release.airport-detail-column
                label="Destination"
                :airport="$model->destinationAirport()"
                fallback="Airport details unavailable."
            />
            <x-flight-release.airport-detail-column
                label="Alternate"
                :airport="$model->alternateAirport()"
                :fallback="$model->alternateAirportFallback()"
                :muted="true"
            />
        </div>
    </details>
</div>
