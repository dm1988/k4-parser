@props(['files', 'bugReportAddress'])

<form id="schedule-import-form" wire:submit="extractRoster" aria-label="Import schedule"
    class="flex flex-col gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
    <div class="flex flex-wrap items-center gap-3">
        <label for="schedule-import-files"
            class="relative inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg bg-[#1B365D] px-4 py-2 text-sm font-semibold text-white hover:bg-[#142a49] focus-within:ring-2 focus-within:ring-[#C5A059] focus-within:ring-offset-2 dark:bg-[#C5A059] dark:text-[#0B0E14] dark:hover:bg-[#d3b271] dark:focus-within:ring-offset-slate-900">
            <input id="schedule-import-files" type="file" wire:model="files" multiple
                accept="image/png,image/jpeg,image/webp,application/pdf" aria-describedby="schedule-import-help"
                wire:loading.attr="disabled" wire:target="files, extractRoster"
                class="absolute inset-0 h-full w-full cursor-pointer opacity-0 disabled:cursor-wait">
            <x-heroicon-o-arrow-up-tray class="h-4 w-4 shrink-0" aria-hidden="true" />
            {{ $files === [] ? 'Import schedule' : 'Choose more files' }}
        </label>
        <p id="schedule-import-help" class="text-sm text-[#4A5568] dark:text-slate-300">Choose one roster PDF or up to five screenshots.</p>
    </div>

    <p wire:loading wire:target="files" role="status" class="text-sm text-[#4A5568] dark:text-slate-300">Reading your upload…</p>

    <x-extract.uploaded-files :files="$files" :bug-report-address="$bugReportAddress" />

    @if ($files !== [])
        <button type="submit" wire:loading.attr="disabled" wire:target="files, extractRoster"
            class="inline-flex min-h-11 items-center self-start rounded-lg bg-[#C5A059] px-4 py-2 text-sm font-semibold text-[#0B0E14] hover:bg-[#D4AF37] focus-visible:ring-2 focus-visible:ring-[#C5A059] focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-60 dark:focus-visible:ring-offset-slate-900">
            <span wire:loading.remove wire:target="extractRoster">Review {{ count($files) }} {{ \Illuminate\Support\Str::plural('file', count($files)) }}</span>
            <span wire:loading wire:target="extractRoster" role="status">Preparing schedule review…</span>
        </button>
    @endif
</form>
