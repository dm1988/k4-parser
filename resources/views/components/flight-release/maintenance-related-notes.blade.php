@props(['notes'])

@if ($notes !== [])
    <section aria-labelledby="maintenance-related-notes-heading" {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-3 rounded-lg border border-amber-500/30 border-l-4 border-l-amber-500 bg-amber-500/5 p-4 dark:border-amber-400/30 dark:border-l-amber-400 dark:bg-amber-400/10']) }}>
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="flex min-w-0 items-start gap-2">
                <x-heroicon-o-exclamation-triangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-700 dark:text-amber-300" aria-hidden="true" />
                <div class="min-w-0">
                    <h3 id="maintenance-related-notes-heading" class="text-sm font-bold text-amber-900 dark:text-amber-100">
                        {{ count($notes) === 1 ? 'A dispatcher note mentions maintenance' : count($notes).' dispatcher notes mention maintenance' }}
                    </h3>
                    <p class="text-xs leading-5 text-amber-900/80 dark:text-amber-200/80">From Notes. The release does not list {{ count($notes) === 1 ? 'it' : 'them' }} as maintenance items.</p>
                </div>
            </div>
            <button
                type="button"
                wire:click="selectTask('{{ \App\Enums\FlightPlanTask::Notes->value }}')"
                wire:loading.attr="disabled"
                wire:target="selectTask('{{ \App\Enums\FlightPlanTask::Notes->value }}')"
                class="inline-flex min-h-11 shrink-0 items-center gap-1 rounded-md px-2 text-xs font-bold text-[#1B365D] underline decoration-[#C5A059] underline-offset-4 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:cursor-wait disabled:opacity-70 dark:text-[#C5A059]"
            >
                View in Notes
                <x-heroicon-o-arrow-right class="h-4 w-4 shrink-0" aria-hidden="true" />
            </button>
        </div>
        <ul class="flex flex-col gap-2">
            @foreach ($notes as $note)
                <li class="whitespace-pre-wrap rounded-md bg-white/70 px-3 py-2 text-sm leading-6 text-[#0B0E14] dark:bg-slate-900/60 dark:text-slate-100">{{ $note }}</li>
            @endforeach
        </ul>
    </section>
@endif
