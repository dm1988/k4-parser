@props(['model'])

<section
    {{ $attributes->merge(['class' => 'overflow-hidden rounded-xl border border-[#1B365D]/10 bg-[#F8F9FA] shadow-sm dark:border-slate-700 dark:bg-slate-800']) }}
    aria-label="Release summary"
>
    <div class="flex flex-col gap-4 p-4 transition-all duration-300 sm:p-5 lg:flex-row lg:items-center lg:justify-between lg:gap-8">
        <div class="flex min-w-0 items-center gap-3 lg:min-w-[280px] lg:shrink-0">
            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-[#1B365D]/10 text-[#1B365D] dark:bg-[#C5A059]/15 dark:text-[#C5A059]">
                <x-heroicon-s-paper-airplane class="h-6 w-6" aria-hidden="true" />
            </div>

            <h2 class="min-w-0 truncate font-mono text-[2rem] font-medium leading-none tracking-tighter text-[#0B0E14] dark:text-white">
                {{ $model->flightNumber() ?? 'Flight not present' }}
            </h2>

            <div class="flex shrink-0 flex-col justify-center gap-px leading-tight">
                <p class="text-xs font-extrabold uppercase text-[#4A5568] dark:text-slate-400">
                    {{ $model->aircraftType() ?? 'Aircraft not present' }}
                </p>
                <p class="font-mono text-xs font-medium text-[#4A5568] dark:text-slate-400">
                    {{ $model->tailNumber() ?? 'Tail not present' }}
                </p>
            </div>
        </div>

        <x-flight-route-summary
            :departure="$model->departure()"
            :destination="$model->destination()"
            :departure-date="$model->releaseHeaderDepartureDate()"
            :departure-time="$model->releaseHeaderDepartureTime()"
            :arrival-date="$model->releaseHeaderArrivalDate() ?? 'Date not present'"
            :arrival-time="$model->releaseHeaderArrivalTime()"
            :duration="$model->duration() !== '' ? $model->duration() : 'Duration not present'"
            :badge="$model->etopsBadgeLabel()"
            class="max-w-xl flex-1 items-center gap-3 rounded-lg bg-slate-50 p-2 backdrop-blur-sm dark:bg-slate-800/80 sm:gap-5 lg:bg-transparent lg:p-0"
        >
            <x-flight-release.planning-qualifier :show="$model->isPreliminary()" label="Preliminary route" />
        </x-flight-route-summary>

        @if ($model->releaseRevision())
            <div class="flex justify-end lg:w-28 lg:shrink-0">
                <span class="inline-flex rounded-full bg-slate-200 px-2.5 py-1 font-mono text-xs font-bold uppercase tracking-[0.12em] text-slate-700 dark:bg-slate-700 dark:text-slate-200">
                    Release revision {{ $model->releaseRevision() }}
                </span>
            </div>
        @endif
    </div>
    <x-flight-release.release-status :status="$model->releaseStatusDisplay()" class="mx-4 mb-4 sm:mx-5" />
</section>
