@props([
    'tasks',
    'activeTask',
    'model',
    'fuelCalculatorUrl' => null,
    'flightPlanKey' => null,
])

@php
    $availability = $model->availabilityFor($activeTask);
    $listingStatus = $activeTask === \App\Enums\FlightPlanTask::ReviewMelCdl && $availability === \App\Enums\FlightPlanTaskAvailability::Available
        ? $model->maintenanceItemStatus()
        : null;
@endphp

<div {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-4']) }} x-data="{ releaseHeaderInView: true }">
    <x-flight-release.release-header
        id="release-summary"
        class="scroll-mt-6"
        :model="$model"
        x-intersect:enter="releaseHeaderInView = true"
        x-intersect:leave="releaseHeaderInView = false"
    />

    <div class="min-w-0 rounded-xl border border-[#1B365D]/10 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900 lg:grid lg:grid-cols-[15rem_minmax(0,1fr)]">
        <x-flight-release.task-navigator
            :tasks="$tasks"
            :active-task="$activeTask"
            :model="$model"
            :show-planning-indicators="$activeTask !== \App\Enums\FlightPlanTask::Overview || $model->showOverviewWeightAndFuel()"
        />

        <section
            id="flight-plan-task-panel"
            wire:key="flight-plan-task-panel-{{ $activeTask->value }}"
            class="min-w-0 lg:border-l lg:border-[#1B365D]/10 lg:dark:border-slate-700"
            aria-labelledby="flight-plan-task-title-{{ $activeTask->value }}"
        >
            <x-flight-release.section-header
                class="lg:rounded-tr-xl"
                id="flight-plan-task-title-{{ $activeTask->value }}"
                :title="$activeTask->label()"
                :icon="$activeTask->icon()"
                :availability="$availability"
                :status-label="$listingStatus?->label()"
                :status-tone="$listingStatus?->tone()"
                :preliminary="$model->hasPreliminaryPlanningData($activeTask)"
                hide-title-on-mobile
            />

            @switch(true)
                @case($activeTask === \App\Enums\FlightPlanTask::DelayReporting)
                    <x-flight-release.delay-reporting :flight-plan-key="$flightPlanKey" />
                    @break

                @case($availability === \App\Enums\FlightPlanTaskAvailability::NotPresent)
                    <x-flight-release.empty-state
                        title="Not present in this release"
                        :message="$activeTask->label().' data was not found in the confirmed release fields. No value or status has been inferred.'"
                        icon="document-magnifying-glass"
                    />
                    @break

                @case($availability === \App\Enums\FlightPlanTaskAvailability::NotSupported)
                    <x-flight-release.empty-state
                        title="Not supported yet"
                        :message="$activeTask->label().' is not yet available for this kind of release.'"
                        icon="wrench-screwdriver"
                    />
                    @break

                @case($activeTask === \App\Enums\FlightPlanTask::JeppPdPro)
                    <div class="p-3 sm:p-4">
                        <x-dynamic-component
                            :component="$activeTask->componentName()"
                            :model="$model"
                            :departure-airport="$model->departureAirport()"
                            :destination-airport="$model->destinationAirport()"
                            :alternate-airport="$model->alternateAirport()"
                        />
                    </div>
                    @break

                @case($activeTask->requiresAirports())
                    <x-dynamic-component
                        :component="$activeTask->componentName()"
                        :model="$model"
                        :departure-airport="$model->departureAirport()"
                        :destination-airport="$model->destinationAirport()"
                        :alternate-airport="$model->alternateAirport()"
                    />
                    @break

                @case($activeTask === \App\Enums\FlightPlanTask::FuelScore)
                    <x-flight-release.fuel-score :model="$model" :calculator-url="$fuelCalculatorUrl" />
                    @break

                @default
                    <x-dynamic-component :component="$activeTask->componentName()" :model="$model" />
            @endswitch
        </section>
    </div>
</div>
