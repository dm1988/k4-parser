<div class="mx-auto flex max-w-2xl flex-col gap-5 px-4 py-6 sm:px-6" data-roster-import>
    <header class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Import a roster</h1>
        <a href="{{ route('schedule.index') }}" class="rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Schedule</a>
    </header>

    <section class="rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <livewire:schedule-extractor :review-schedule="true" />
    </section>

    <livewire:roster-import-queue-panel />
</div>
