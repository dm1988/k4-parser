@props([
    'tasks',
    'activeTask',
    'model',
    'showPlanningIndicators' => true,
])

@php
    $flightSummary = $model->stickyFlightSummary();
@endphp

<div {{ $attributes->merge(['class' => 'min-w-0 max-lg:sticky max-lg:top-0 max-lg:z-30 lg:border-r lg:border-[#1B365D]/10 lg:dark:border-slate-700']) }}>
    <nav
        class="hidden min-w-0 bg-white dark:bg-slate-900 lg:sticky lg:top-0 lg:block lg:max-h-dvh lg:rounded-l-xl lg:overflow-y-auto"
        aria-labelledby="flight-plan-task-navigation-heading"
    >
        <div class="flex min-h-11 items-center justify-between gap-2 rounded-tl-xl border-b border-[#1B365D]/10 bg-[#F8F9FA] px-4 py-2 dark:border-slate-700 dark:bg-slate-800">
            <h2
                id="flight-plan-task-navigation-heading"
                class="text-xs font-bold uppercase tracking-[0.18em] text-[#1B365D] dark:text-slate-200"
            >
                Task
            </h2>

            @if ($flightSummary !== '')
                <button
                    type="button"
                    hidden
                    x-bind:hidden="releaseHeaderInView"
                    x-on:click="$dispatch('scroll-to-release-summary')"
                    class="min-w-0 truncate rounded font-mono text-xs font-bold text-[#1B365D] hover:underline focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200"
                    aria-label="{{ $flightSummary }}, back to release summary"
                >
                    {{ $flightSummary }}
                </button>
            @endif
        </div>

        <div class="flex flex-col gap-1 p-3">
            @foreach ($tasks as $task)
                <x-flight-release.task-navigation-item
                    :task="$task"
                    :is-active="$task === $activeTask"
                    :model="$model"
                    :show-indicators="$showPlanningIndicators || ! in_array($task, [\App\Enums\FlightPlanTask::FuelScore, \App\Enums\FlightPlanTask::WeightAndBalance], true)"
                />
            @endforeach
        </div>
    </nav>

    <nav
        x-data="flightPlanTaskMenu"
        x-on:keydown.escape="dismissMenu"
        x-on:click.outside="closeMenu({ restoreFocus: false })"
        x-on:focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) closeMenu({ restoreFocus: false })"
        class="min-w-0 lg:hidden"
        aria-label="Flight plan tasks"
    >
        <div class="flex items-center gap-3 rounded-t-xl border-b border-[#1B365D]/10 bg-white px-4 py-3 dark:border-slate-700 dark:bg-slate-900">
            <div class="min-w-0 flex-1">
                <p class="truncate text-xs font-bold uppercase tracking-[0.18em] text-[#C5A059]">
                    <span x-bind:hidden="! releaseHeaderInView">Active Task</span>
                    @if ($flightSummary !== '')
                        <button
                            type="button"
                            hidden
                            x-bind:hidden="releaseHeaderInView"
                            x-on:click="$dispatch('scroll-to-release-summary')"
                            class="rounded font-mono normal-case tracking-normal text-[#1B365D] focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300"
                            aria-label="{{ $flightSummary }}, back to release summary"
                        >
                            {{ $flightSummary }}
                        </button>
                    @endif
                </p>
                <p class="truncate text-base font-bold text-[#1B365D] dark:text-slate-100">{{ $activeTask->label() }}</p>
            </div>

            <button
                x-ref="trigger"
                type="button"
                class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-[#1B365D]/15 text-[#1B365D] transition hover:bg-[#1B365D]/7 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059] focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-offset-slate-900"
                aria-label="Toggle task menu"
                aria-controls="flight-plan-mobile-task-menu"
                aria-expanded="false"
                x-bind:aria-expanded="open.toString()"
                x-on:click="open ? dismissMenu() : openMenu()"
            >
                <x-heroicon-o-bars-3 x-show="!open" class="h-6 w-6" aria-hidden="true" />
                <x-heroicon-o-x-mark x-cloak x-show="open" class="h-6 w-6" aria-hidden="true" />
            </button>
        </div>

        <div
            x-cloak
            x-show="open"
            id="flight-plan-mobile-task-menu"
            x-ref="taskList"
            class="max-h-[50dvh] overflow-y-auto overscroll-contain border-b border-[#1B365D]/10 bg-white p-3 dark:border-slate-700 dark:bg-slate-900"
        >
            <div class="grid gap-1 sm:grid-cols-2">
                @foreach ($tasks as $task)
                    <x-flight-release.task-navigation-item
                        :task="$task"
                        :is-active="$task === $activeTask"
                        :model="$model"
                        :show-indicators="$showPlanningIndicators || ! in_array($task, [\App\Enums\FlightPlanTask::FuelScore, \App\Enums\FlightPlanTask::WeightAndBalance], true)"
                        mobile
                    />
                @endforeach
            </div>
        </div>
    </nav>
</div>
