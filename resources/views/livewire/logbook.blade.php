@php($clock = fn (?int $seconds): string => \App\Services\Logbook\LogbookDuration::clock($seconds))
<div class="mx-auto flex max-w-5xl flex-col gap-5 px-4 py-6 sm:px-6" data-logbook>
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Logbook</h1>
            <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">What you flew. Totals count confirmed entries only. Dates are UTC.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('logbook.imports.create') }}" wire:navigate class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-[#1B365D]/25 bg-white px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                <x-heroicon-o-arrow-up-tray class="h-4 w-4" aria-hidden="true" />Import LogTen Pro
            </a>
            @if ($totals !== [])
                <a href="{{ route('reports.flight-time') }}" wire:navigate data-logbook-report class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-[#1B365D]/25 bg-white px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    <x-heroicon-o-chart-bar class="h-4 w-4" aria-hidden="true" />Period report
                </a>
                <form method="GET" action="{{ route('logbook.export') }}" data-logbook-export class="inline-flex min-h-10 items-stretch overflow-hidden rounded-lg border border-[#1B365D]/25 bg-white dark:border-slate-600 dark:bg-slate-900">
                    @foreach ($exportQuery as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <label class="inline-flex items-center gap-2 border-e border-[#1B365D]/15 px-3 text-xs font-medium text-[#4A5568] dark:border-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="remarks" value="1" class="rounded border-slate-300 text-[#1B365D] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-800">Include remarks
                    </label>
                    <button type="submit" class="inline-flex items-center gap-2 px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#C5A059] dark:text-slate-100">
                        <x-heroicon-o-arrow-down-tray class="h-4 w-4" aria-hidden="true" />Download CSV
                    </button>
                </form>
            @endif
            <a href="{{ route('logbook.entries.create') }}" wire:navigate class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-[#1B365D] px-3 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059]">
                <x-heroicon-o-plus class="h-4 w-4" aria-hidden="true" />New entry
            </a>
        </div>
    </header>

    @if (session('status'))
        <p role="status" class="rounded-lg border border-[#1B365D]/15 bg-white p-3 text-sm text-[#0B0E14] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">{{ session('status') }}</p>
    @endif

    @if ($totals !== [])
        <section aria-labelledby="logbook-totals-heading">
            <h2 id="logbook-totals-heading" class="sr-only">Totals</h2>
            <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($totals as $total)
                    <div class="rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900" data-logbook-total="{{ $total['kind']->value }}">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400">{{ $total['kind']->label() }} · {{ $total['entries'] }} {{ \Illuminate\Support\Str::plural('entry', $total['entries']) }}</dt>
                        <dd class="mt-1 font-mono text-2xl font-bold text-[#1B365D] dark:text-slate-100">{{ $clock($total['durations']['total_seconds']) ?: '0:00' }}</dd>
                        <dd class="mt-1 font-mono text-xs text-[#4A5568] dark:text-slate-400">PIC {{ $clock($total['durations']['pic_seconds']) ?: '0:00' }} · SIC {{ $clock($total['durations']['sic_seconds']) ?: '0:00' }} · Night {{ $clock($total['durations']['night_seconds']) ?: '0:00' }} (H:MM)</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    <div class="grid gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 sm:grid-cols-3 dark:border-slate-700 dark:bg-slate-900" role="search" aria-label="Filter logbook">
        <div>
            <x-input-label for="logbook-kind" value="Type" />
            <select id="logbook-kind" wire:model.live="kind" class="mt-1 block w-full rounded-md border-gray-300 bg-white text-gray-900 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                <option value="">All types</option>
                @foreach ($kinds as $kindOption)
                    <option value="{{ $kindOption->value }}">{{ $kindOption->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="logbook-status" value="Status" />
            <select id="logbook-status" wire:model.live="status" class="mt-1 block w-full rounded-md border-gray-300 bg-white text-gray-900 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                <option value="">All</option>
                <option value="confirmed">Confirmed</option>
                <option value="amending">Amendment in progress</option>
                <option value="draft">Draft</option>
            </select>
        </div>
        <div>
            <x-input-label for="logbook-tail" value="Aircraft (tail)" />
            <x-text-input id="logbook-tail" wire:model.live.debounce.400ms="tail" placeholder="N773CK" autocomplete="off" class="mt-1 block w-full font-mono uppercase" />
        </div>
    </div>

    <ul class="flex flex-col gap-2">
        @forelse ($entries as $entry)
            @php($revision = $entry->currentRevision)
            <li wire:key="entry-{{ $entry->public_id }}">
                <a href="{{ route('logbook.entries.show', $entry->public_id) }}" wire:navigate data-logbook-row="{{ $entry->public_id }}"
                    class="grid gap-1 rounded-xl border border-[#1B365D]/15 bg-white p-3 transition hover:border-[#1B365D]/40 focus-visible:ring-2 focus-visible:ring-[#C5A059] sm:grid-cols-[8rem_minmax(0,1fr)_auto] sm:items-center dark:border-slate-700 dark:bg-slate-900">
                    <span class="font-mono text-sm text-[#0B0E14] dark:text-slate-200">{{ $entry->flight_date->format('M j, Y') }}</span>
                    <span class="min-w-0">
                        <span class="block truncate font-mono font-semibold text-[#1B365D] dark:text-slate-100">{{ implode(' · ', array_filter([$revision?->displayDesignator(), $revision?->routeLabel()])) ?: $entry->kind->label() }}</span>
                        <span class="block text-xs text-[#4A5568] dark:text-slate-400">{{ implode(' · ', array_filter([$entry->kind->label(), $revision?->tail_number, $revision?->source->label(), $entry->leg ? 'Linked to schedule' : null])) }}</span>
                    </span>
                    <span class="flex items-center gap-2 sm:justify-end">
                        <span class="font-mono text-sm text-[#0B0E14] dark:text-slate-200">{{ $clock($revision?->total_seconds) ?: '—' }}</span>
                        <span @class(['rounded-full px-2 py-0.5 text-xs',
                            'bg-[#1B365D]/10 text-[#1B365D] dark:bg-blue-900/40 dark:text-blue-200' => $entry->isConfirmed() && ! $entry->hasDraft(),
                            'bg-amber-50 text-amber-900 ring-1 ring-inset ring-[#C5A059]/60 dark:bg-amber-950/40 dark:text-amber-200' => ! $entry->isConfirmed() || $entry->hasDraft()])>{{ $entry->statusLabel() }}</span>
                    </span>
                </a>
            </li>
        @empty
            <li class="rounded-xl bg-white p-5 text-sm text-[#4A5568] dark:bg-slate-900 dark:text-slate-300">No logbook entries match. Log a flight from Dispatch or your schedule, add a manual entry, or import a LogTen Pro export.</li>
        @endforelse
    </ul>
    {{ $entries->links() }}
</div>
