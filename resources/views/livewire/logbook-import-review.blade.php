@php($clock = fn (?int $seconds): string => \App\Services\Logbook\LogbookDuration::clock($seconds))
<div class="mx-auto flex max-w-6xl flex-col gap-5 px-4 py-6 sm:px-6" data-logbook-import-review>
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Review LogTen Pro import</h1>
            <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">{{ $import->source_logbook }} · {{ $import->record_count }} records · Clock times read as {{ $import->time_basis }} · {{ $import->status->label() }}</p>
        </div>
        <a href="{{ route('logbook.index') }}" wire:navigate class="rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Logbook</a>
    </header>

    @if (session('status'))
        <p role="status" class="rounded-lg border border-[#1B365D]/15 bg-white p-3 text-sm text-[#0B0E14] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">{{ session('status') }}</p>
    @endif
    @if ($blocking)
        <p role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200">{{ $blocking }}</p>
    @endif
    @foreach ($fileNotes as $note)
        <p class="text-xs text-[#4A5568] dark:text-slate-400">{{ $note }}</p>
    @endforeach
    <x-input-error :messages="$errors->get('apply')" />

    <section aria-labelledby="import-outcomes-heading" class="flex flex-col gap-3">
        <h2 id="import-outcomes-heading" class="sr-only">Outcomes</h2>
        <div class="flex flex-wrap gap-2" role="group" aria-label="Show records by outcome">
            <button type="button" wire:click="$set('show', '')" @class(['inline-flex min-h-9 items-center rounded-full border px-3 text-xs font-medium focus-visible:ring-2 focus-visible:ring-[#C5A059]', 'border-[#1B365D] bg-[#1B365D] text-white' => $show === '', 'border-[#1B365D]/25 text-[#1B365D] dark:border-slate-600 dark:text-slate-200' => $show !== ''])>All · {{ array_sum($counts) }}</button>
            @foreach ($outcomes as $outcome)
                @if (($counts[$outcome->value] ?? 0) > 0)
                    <button type="button" wire:click="$set('show', @js($outcome->value))" data-outcome-count="{{ $outcome->value }}" @class(['inline-flex min-h-9 items-center rounded-full border px-3 text-xs font-medium focus-visible:ring-2 focus-visible:ring-[#C5A059]', 'border-[#1B365D] bg-[#1B365D] text-white' => $show === $outcome->value, 'border-[#1B365D]/25 text-[#1B365D] dark:border-slate-600 dark:text-slate-200' => $show !== $outcome->value])>{{ $outcome->label() }} · {{ $counts[$outcome->value] }}</button>
                @endif
            @endforeach
        </div>
        @if ($appliedCount > 0)
            <p class="text-xs text-[#4A5568] dark:text-slate-400">{{ $appliedCount }} {{ \Illuminate\Support\Str::plural('record', $appliedCount) }} already applied from this import.</p>
        @endif
        @if (isset($import->summary['totals']))
            <p class="text-xs text-[#4A5568] dark:text-slate-400" data-import-totals>
                Logbook totals before → after the last apply:
                @foreach ($import->summary['totals']['after'] as $kind => $after)
                    {{ \App\Enums\LogbookEntryKind::from($kind)->label() }} {{ $clock($import->summary['totals']['before'][$kind]['total'] ?? 0) ?: '0:00' }} → {{ $clock($after['total']) ?: '0:00' }}@if (! $loop->last) · @endif
                @endforeach
            </p>
        @endif
    </section>

    <section aria-labelledby="import-selection-heading" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <div>
            <h2 id="import-selection-heading" class="text-sm font-semibold text-[#1B365D] dark:text-slate-100">Selected · {{ count($selected) }}</h2>
            <p class="mt-1 font-mono text-xs text-[#4A5568] dark:text-slate-400" data-selection-totals>
                @forelse ($selection as $total)
                    {{ $total['label'] }} {{ $total['entries'] }} · {{ $clock($total['total']) ?: '0:00' }}@if (! $loop->last) · @endif
                @empty
                    Nothing selected.
                @endforelse
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @foreach ([\App\Enums\LogbookImportOutcome::New, \App\Enums\LogbookImportOutcome::Changed, \App\Enums\LogbookImportOutcome::PossibleMatch] as $selectable)
                @if (($counts[$selectable->value] ?? 0) > 0)
                    <button type="button" wire:click="selectOutcome(@js($selectable->value))" class="inline-flex min-h-9 items-center rounded-full border border-[#1B365D]/25 px-3 text-xs font-medium text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-200">Select all {{ strtolower($selectable->label()) }}</button>
                @endif
            @endforeach
            <button type="button" wire:click="clearSelection" class="inline-flex min-h-9 items-center rounded-full px-3 text-xs font-medium text-[#4A5568] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">Clear</button>
            <button type="button" wire:click="apply" wire:loading.attr="disabled" @disabled($blocking || $import->status === \App\Enums\LogbookImportStatus::Discarded) data-apply-import class="inline-flex min-h-10 items-center rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50">
                <span wire:loading.remove wire:target="apply">Apply selected</span>
                <span wire:loading wire:target="apply" role="status">Applying…</span>
            </button>
            @if ($import->status !== \App\Enums\LogbookImportStatus::Discarded)
                <button type="button" wire:click="discard" wire:confirm="Discard this import? Rows you have not applied are removed; applied entries stay in your logbook." class="inline-flex min-h-10 items-center rounded-lg px-3 text-sm font-medium text-red-700 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-red-300 dark:hover:bg-red-950/40">Discard</button>
            @endif
        </div>
    </section>

    <div class="overflow-x-auto rounded-xl border border-[#1B365D]/15 bg-white dark:border-slate-700 dark:bg-slate-900">
        <table class="min-w-full text-left text-sm">
            <caption class="sr-only">Import records</caption>
            <thead class="border-b border-[#1B365D]/10 text-xs uppercase tracking-wide text-[#4A5568] dark:border-slate-700 dark:text-slate-400">
                <tr>
                    <th scope="col" class="px-3 py-2"><span class="sr-only">Select</span></th>
                    <th scope="col" class="px-3 py-2">Record</th>
                    <th scope="col" class="px-3 py-2">Date</th>
                    <th scope="col" class="px-3 py-2">Flight</th>
                    <th scope="col" class="px-3 py-2">Type</th>
                    <th scope="col" class="px-3 py-2">Total</th>
                    <th scope="col" class="px-3 py-2">Outcome</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#1B365D]/10 dark:divide-slate-800">
                @foreach ($rows as $row)
                    @php($attributes = $row->normalized['attributes'] ?? null)
                    <tr wire:key="import-row-{{ $row->id }}" data-import-row="{{ $row->record_number }}" data-outcome="{{ $row->outcome->value }}">
                        <td class="px-3 py-2">
                            @if ($row->outcome->isSelectable() && $row->applied_at === null)
                                <input type="checkbox" wire:model.live="selected" value="{{ $row->id }}" aria-label="Select record {{ $row->record_number }}" class="rounded border-gray-300 text-[#1B365D] focus:ring-[#C5A059] dark:border-gray-600 dark:bg-gray-800">
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-xs text-[#4A5568] dark:text-slate-400">{{ $row->record_number }}</td>
                        <td class="px-3 py-2 font-mono">{{ $attributes['flight_date'] ?? '—' }}</td>
                        <td class="px-3 py-2 font-mono">{{ implode(' · ', array_filter([$attributes['flight_designator'] ?? null, isset($attributes['origin']) || isset($attributes['destination']) ? ($attributes['origin'] ?? '—').'–'.($attributes['destination'] ?? '—') : null, $attributes['tail_number'] ?? null])) ?: '—' }}</td>
                        <td class="px-3 py-2">{{ \App\Enums\LogbookEntryKind::tryFrom((string) ($attributes['kind'] ?? ''))?->label() ?? '—' }}</td>
                        <td class="px-3 py-2 font-mono">{{ $clock($attributes['total_seconds'] ?? null) ?: '—' }}</td>
                        <td class="px-3 py-2">
                            <span class="rounded-full px-2 py-0.5 text-xs {{ $row->outcome->badgeClasses() }}">{{ $row->outcome->label() }}</span>
                            @if ($row->applied_outcome)
                                <span class="ms-1 text-xs text-[#4A5568] dark:text-slate-400">Applied: {{ $row->applied_outcome }}</span>
                            @endif
                            @foreach ([...($row->reasons ?? []), ...($row->normalized['notes'] ?? [])] as $reason)
                                <span class="mt-1 block text-xs text-[#4A5568] dark:text-slate-400">{{ $reason }}</span>
                            @endforeach
                            @if (($row->normalized['evidence'] ?? []) !== [])
                                <span class="mt-1 block text-xs text-[#4A5568] dark:text-slate-400">{{ count($row->normalized['evidence']) }} other {{ \Illuminate\Support\Str::plural('field', count($row->normalized['evidence'])) }} kept privately; they do not count toward totals.</span>
                            @endif
                            @if ($match = $reconciliation[$row->id]['leg'] ?? null)
                                <label class="mt-1 flex items-start gap-2 text-xs text-[#0B0E14] dark:text-slate-200" data-import-leg="{{ $row->record_number }}">
                                    <input type="checkbox" wire:model.live="linkLegs" value="{{ $row->id }}" class="mt-0.5 rounded border-gray-300 text-[#1B365D] focus:ring-[#C5A059] dark:border-gray-600 dark:bg-gray-800">
                                    <span>Link to your schedule if added: <a href="{{ $match['href'] }}" class="font-mono underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059]">{{ $match['label'] }}</a></span>
                                </label>
                            @endif
                        </td>
                    </tr>
                    @if (($reconciliation[$row->id]['candidates'] ?? []) !== [])
                        <tr wire:key="import-row-{{ $row->id }}-matches" data-import-matches="{{ $row->record_number }}">
                            <td></td>
                            <td colspan="6" class="px-3 pb-3">
                                <div class="flex flex-col gap-2">
                                    @foreach ($reconciliation[$row->id]['candidates'] as $candidate)
                                        <div class="rounded-lg border border-[#C5A059]/50 bg-[#F8F9FA] p-3 dark:border-amber-800/60 dark:bg-slate-950/40" data-import-candidate="{{ $candidate['entry']['publicId'] }}">
                                            <p class="text-xs font-semibold text-[#1B365D] dark:text-slate-100">
                                                Possible match: <a href="{{ $candidate['entry']['href'] }}" wire:navigate class="font-mono underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059]">{{ $candidate['entry']['title'] }}</a> · {{ $candidate['entry']['date'] }}
                                            </p>
                                            <p class="mt-0.5 text-xs text-[#4A5568] dark:text-slate-400">Your entry: {{ $candidate['entry']['provenance'] }}@if ($candidate['entry']['schedule']) · {{ $candidate['entry']['schedule'] }}@endif</p>
                                            <p class="mt-0.5 text-xs text-[#4A5568] dark:text-slate-400">Why it may be the same flight: {{ $candidate['evidence'] }}</p>
                                            <div class="mt-2"><x-logbook.match-fields :fields="$candidate['fields']" first-label="This record" second-label="Your entry" /></div>
                                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                                <button type="button" wire:click="matchToEntry({{ $row->id }}, @js($candidate['entry']['publicId']), {{ $candidate['entry']['revisionId'] }})" wire:loading.attr="disabled" data-match-link
                                                    class="inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 bg-white px-3 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">Same flight · keep my entry</button>
                                                @if ($candidate['differences'] !== [])
                                                    <button type="button" wire:click="matchToEntry({{ $row->id }}, @js($candidate['entry']['publicId']), {{ $candidate['entry']['revisionId'] }}, true)" wire:loading.attr="disabled" data-match-amend
                                                        wire:confirm="Update your entry with this record's values? These differ: {{ implode(', ', $candidate['differences']) }}. Blank imported fields keep your values, and the current revision stays in the entry's history."
                                                        class="inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 bg-white px-3 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">Same flight · update my entry with these values</button>
                                                @endif
                                                <span class="text-xs text-[#4A5568] dark:text-slate-400">Or select the record and apply to add a separate entry.</span>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $rows->links() }}
</div>
