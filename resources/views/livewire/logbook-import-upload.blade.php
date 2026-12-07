<div class="mx-auto flex max-w-3xl flex-col gap-5 px-4 py-6 sm:px-6" data-logbook-import-upload>
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Import from LogTen Pro</h1>
            <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">In LogTen Pro, open Reports → Exporters → Export Flights (Tab) and upload the .txt file. You review every record before anything is added.</p>
        </div>
        <a href="{{ route('logbook.index') }}" wire:navigate class="rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Logbook</a>
    </header>

    <form wire:submit="preview" class="flex flex-col gap-4 rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <div>
            <x-input-label for="logbook-export" value="Export file" />
            <input id="logbook-export" type="file" wire:model="export" accept=".txt,.tsv,.tab,text/plain,text/tab-separated-values" class="mt-1 block w-full text-sm text-[#0B0E14] file:me-3 file:rounded-md file:border-0 file:bg-[#1B365D] file:px-3 file:py-2 file:text-sm file:font-semibold file:text-white dark:text-slate-200">
            <x-input-error :messages="$errors->get('export')" class="mt-1" />
        </div>
        <div>
            <x-input-label for="logbook-time-basis" value="Clock times in this export are" />
            <select id="logbook-time-basis" wire:model="timeBasis" class="mt-1 block w-full rounded-md border-gray-300 bg-white text-gray-900 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100" aria-describedby="logbook-time-basis-help">
                @foreach ($timeZones as $zone)
                    <option value="{{ $zone }}">{{ $zone === 'UTC' ? 'UTC (Zulu)' : $zone }}</option>
                @endforeach
            </select>
            <p id="logbook-time-basis-help" class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">Check how this export recorded OUT, OFF, ON, and IN. Times near a daylight-saving change stay in review.</p>
            <x-input-error :messages="$errors->get('timeBasis')" class="mt-1" />
        </div>
        <div>
            <x-input-label for="logbook-source" value="Source logbook name" />
            <x-text-input id="logbook-source" wire:model="sourceLogbook" maxlength="64" class="mt-1 block w-full" aria-describedby="logbook-source-help" />
            <p id="logbook-source-help" class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">Use the same name for repeat exports so previously imported flights are recognized.</p>
            <x-input-error :messages="$errors->get('sourceLogbook')" class="mt-1" />
        </div>
        <div>
            <button type="submit" wire:loading.attr="disabled" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60">
                <span wire:loading.remove wire:target="preview,export">Preview import</span>
                <span wire:loading wire:target="preview,export" role="status">Reading the export…</span>
            </button>
        </div>
    </form>

    @if ($imports->isNotEmpty())
        <section aria-labelledby="logbook-imports-heading">
            <h2 id="logbook-imports-heading" class="text-sm font-semibold text-[#4A5568] dark:text-slate-300">Recent imports</h2>
            <ul class="mt-2 flex flex-col gap-1 text-sm">
                @foreach ($imports as $import)
                    <li wire:key="logbook-import-{{ $import->public_id }}">
                        <a href="{{ route('logbook.imports.show', $import->public_id) }}" wire:navigate class="text-[#1B365D] underline underline-offset-2 dark:text-slate-200">{{ $import->source_logbook }} · {{ $import->record_count }} records · {{ $import->status->label() }} · {{ $import->created_at?->utc()->format('M j H:i') }}Z</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
