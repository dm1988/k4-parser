@php
    $inputClass = 'mt-1 block w-full font-mono';
    $hint = fn (string $field): ?string => $prefilledFrom[$field] ?? null;
    $clockLabels = ['out' => 'OUT', 'off' => 'OFF', 'on' => 'ON', 'in' => 'IN'];
    $durationLabels = ['total' => 'Total', 'air' => 'Air time', 'pic' => 'PIC', 'sic' => 'SIC', 'night' => 'Night', 'cross_country' => 'Cross-country', 'actual_instrument' => 'Actual instrument', 'simulated_instrument' => 'Simulated instrument'];
    $countLabels = ['day_takeoffs' => 'Day takeoffs', 'night_takeoffs' => 'Night takeoffs', 'day_landings' => 'Day landings', 'night_landings' => 'Night landings'];
    $flightFields = ['flight_date' => ['Flight date (UTC)', 'date'], 'flight' => ['Flight number', 'text'], 'origin' => ['From', 'text'], 'destination' => ['To', 'text'], 'tail_number' => ['Tail number', 'text'], 'aircraft_type' => ['Aircraft type', 'text']];
    $operatingOnly = ['pic', 'sic', 'night', 'cross_country', 'actual_instrument', 'simulated_instrument', 'pilot_flying', ...array_keys($countLabels)];
    $hideOperating = $isPositioning && collect($operatingOnly)->every(fn (string $field): bool => ($form[$field] ?? '') === '');
    $changeLabels = ['kind' => 'Entry type', ...array_map(fn (array $field) => $field[0], $flightFields), ...$clockLabels, ...$durationLabels, ...$countLabels, 'pilot_flying' => 'Pilot flying', 'holds' => 'Holds', 'approaches' => 'Approaches', 'remarks' => 'Remarks'];
@endphp
<div class="mx-auto flex max-w-5xl flex-col gap-5 px-4 py-6 sm:px-6" data-logbook-entry="{{ $entry?->public_id }}">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">{{ $entry === null ? 'New logbook entry' : 'Logbook entry' }}</h1>
            <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">
                @if ($entry)
                    <span data-entry-status>{{ $entry->statusLabel() }}</span>@if ($entry->currentRevision) · Revision {{ $entry->currentRevision->number }} · {{ $entry->currentRevision->source->label() }}@endif ·
                @endif
                Times are UTC on the flight date; a time earlier than the one before it rolls to the next day.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            @if ($auditReturnHref)
                <a href="{{ $auditReturnHref }}" wire:navigate data-audit-return class="inline-flex items-center gap-1 rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">
                    <x-heroicon-o-arrow-uturn-left class="h-4 w-4" aria-hidden="true" />Return to audit preparation
                </a>
            @endif
            <a href="{{ route('logbook.index') }}" wire:navigate class="rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Logbook</a>
        </div>
    </header>

    @if (session('status'))
        <div role="status" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[#1B365D]/15 bg-white p-3 text-sm text-[#0B0E14] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
            <p>{{ session('status') }}</p>
            @if ($auditReturnHref)
                <a href="{{ $auditReturnHref }}" wire:navigate class="inline-flex min-h-9 items-center rounded-lg bg-[#1B365D] px-3 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059]">Return to audit preparation</a>
            @endif
        </div>
    @endif
    <x-input-error :messages="$errors->get('form')" />

    @if ($entry?->isMarkedDuplicate())
        <section role="note" aria-labelledby="entry-duplicate-heading" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#C5A059]/60 bg-white p-4 text-sm dark:border-amber-800/60 dark:bg-slate-900" data-entry-duplicate>
            <div>
                <h2 id="entry-duplicate-heading" class="font-semibold text-[#1B365D] dark:text-slate-100">Marked as a duplicate · not counted</h2>
                <p class="mt-1 text-[#4A5568] dark:text-slate-300">
                    You kept
                    @if ($duplicateOf)
                        <a href="{{ route('logbook.entries.show', $duplicateOf->public_id) }}" wire:navigate class="font-semibold text-[#1B365D] underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">the other entry</a>
                    @else
                        another entry
                    @endif
                    for this flight. This entry and its history stay here but are left out of totals, reports, exports, and the pay audit.
                </p>
            </div>
            <button type="button" wire:click="restoreDuplicate" wire:loading.attr="disabled" data-restore-duplicate class="inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 bg-white px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">Restore this entry</button>
        </section>
    @endif

    @if ($scheduleLeg || $release)
        <section aria-labelledby="entry-context-heading" class="rounded-xl border border-dashed border-[#1B365D]/25 bg-[#F8F9FA] p-4 text-sm dark:border-slate-600 dark:bg-slate-800/50">
            <h2 id="entry-context-heading" class="text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400">Planned, not flown</h2>
            @if ($scheduleLeg)
                <p class="mt-1 font-mono text-[#0B0E14] dark:text-slate-200">
                    Schedule · {{ $scheduleLeg->displayDesignator() }} {{ $scheduleLeg->routeLabel() }} · {{ $scheduleLeg->scheduled_departure_at->utc()->format('M j H:i') }}Z @if ($scheduleLeg->scheduled_arrival_at)– {{ $scheduleLeg->scheduled_arrival_at->utc()->format('M j H:i') }}Z @endif · {{ $scheduleLeg->disposition->label() }}
                </p>
            @endif
            @if ($release)
                <p class="mt-1 font-mono text-[#0B0E14] dark:text-slate-200">
                    Release · Recall {{ $release->recall_number ?? '—' }} · {{ $release->release_status->savedLabel() }}
                    @if ($release->estimated_departure_at) · ETD {{ $release->estimated_departure_at->utc()->format('H:i') }}Z @endif
                    @if ($release->estimated_arrival_at) · ETA {{ $release->estimated_arrival_at->utc()->format('H:i') }}Z @endif
                    @if ($release->tail_number) · Tail {{ $release->tail_number }} @endif
                </p>
            @endif
            <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">These planned times are shown for reference and are never copied into your actual times.</p>
            @if ($scheduleDiscrepancy)
                <div class="mt-3 rounded-lg border border-[#C5A059]/60 bg-amber-50 p-3 text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/30 dark:text-amber-200" data-schedule-discrepancy>
                    <p class="font-semibold">Your schedule shows this flight as {{ strtolower($scheduleDiscrepancy->disposition->label()) }}.</p>
                    <p class="mt-1 text-xs">Record it only if you actually flew it. Your schedule is not changed, and the entry notes the status it had when you confirmed it.</p>
                    <label class="mt-2 flex min-h-9 items-center gap-2 text-sm font-medium">
                        <input type="checkbox" wire:model="flownDespiteSchedule" class="h-5 w-5 rounded border-slate-400 text-[#1B365D] focus:ring-[#C5A059]">
                        I flew this flight
                    </label>
                    <x-input-error :messages="$errors->get('flownDespiteSchedule')" class="mt-1" />
                </div>
            @endif
            @if ($entry?->leg)
                <button type="button" wire:click="unlinkLeg" class="mt-2 text-xs font-semibold text-[#1B365D] underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Unlink from this flight</button>
            @endif
        </section>
    @elseif ($linkableLegs->isNotEmpty())
        <section aria-labelledby="entry-link-heading" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <h2 id="entry-link-heading" class="text-sm font-semibold text-[#1B365D] dark:text-slate-100">Link to a scheduled flight</h2>
            <div class="mt-2 flex flex-wrap gap-2" role="group" aria-label="Link this entry to a scheduled flight">
                @foreach ($linkableLegs as $candidate)
                    <button type="button" wire:key="link-leg-{{ $candidate->public_id }}" wire:click="linkLeg(@js($candidate->public_id))" @if ($candidate->id === $suggestedLegId) data-suggested-leg @endif
                        @class(['inline-flex min-h-9 items-center gap-2 rounded-full border px-3 font-mono text-xs text-[#1B365D] hover:bg-[#1B365D]/5 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200',
                            'border-[#C5A059] ring-1 ring-inset ring-[#C5A059]/60' => $candidate->id === $suggestedLegId,
                            'border-[#1B365D]/25 dark:border-slate-600' => $candidate->id !== $suggestedLegId])>
                        {{ $candidate->displayDesignator() }} {{ $candidate->routeLabel() }} · {{ $candidate->scheduled_departure_at->utc()->format('M j H:i') }}Z
                        @if ($candidate->id === $suggestedLegId)
                            <span class="font-sans font-semibold text-[#4A5568] dark:text-slate-300">Likely this flight</span>
                        @endif
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    <form wire:submit="confirm" class="flex flex-col gap-5" novalidate>
        <section aria-labelledby="entry-needs-heading" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 text-sm dark:border-slate-700 dark:bg-slate-900" data-entry-needs>
            <h2 id="entry-needs-heading" class="font-semibold text-[#1B365D] dark:text-slate-100">What this entry needs</h2>
            <dl class="mt-2 grid gap-2 sm:grid-cols-[10rem_minmax(0,1fr)]">
                <dt class="text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400">To confirm</dt>
                <dd class="text-[#0B0E14] dark:text-slate-200">Entry type and flight date (UTC).</dd>
                <dt class="text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400">For the pay audit</dt>
                <dd>
                    <ul class="flex flex-col gap-1">
                        @foreach ($payNeeds as $need)
                            <li class="flex items-start gap-2 text-[#0B0E14] dark:text-slate-200">
                                @if ($need['met'])
                                    <x-heroicon-m-check-circle class="mt-0.5 h-4 w-4 shrink-0 text-[#1B365D] dark:text-blue-300" aria-hidden="true" /><span class="sr-only">Ready:</span>
                                @else
                                    <x-heroicon-o-exclamation-circle class="mt-0.5 h-4 w-4 shrink-0 text-[#C5A059]" aria-hidden="true" /><span class="sr-only">Missing:</span>
                                @endif
                                <span>{{ $need['text'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </dd>
                <dt class="text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400">Optional</dt>
                <dd class="text-[#4A5568] dark:text-slate-300">Everything else is logbook detail: roles, landings, night, instrument, approaches, and remarks.</dd>
            </dl>
        </section>

        <fieldset class="grid gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-700 dark:bg-slate-900">
            <legend class="px-1 text-sm font-semibold text-[#1B365D] dark:text-slate-100">Flight</legend>
            <div>
                <x-input-label for="entry-kind">Entry type <span class="text-xs font-normal text-[#4A5568] dark:text-slate-400">· required</span></x-input-label>
                <select id="entry-kind" wire:model.live.change="form.kind" class="mt-1 block w-full rounded-md border-gray-300 bg-white text-gray-900 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                    @foreach ($kinds as $kind)
                        <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('form.kind')" class="mt-1" />
                @if ($isPositioning)
                    <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-400" data-positioning-note>Positioning (deadhead) is reported as non-flying time, separate from your flight totals. Linked to a deadhead leg, the pay audit credits it under the deadhead rule.</p>
                @endif
            </div>
            @foreach ($flightFields as $field => [$label, $type])
                <div>
                    <x-input-label for="entry-{{ $field }}">{{ $label }}@if ($field === 'flight_date') <span class="text-xs font-normal text-[#4A5568] dark:text-slate-400">· required</span>@endif</x-input-label>
                    <x-text-input id="entry-{{ $field }}" type="{{ $type }}" wire:model.live.blur="form.{{ $field }}" autocomplete="off" :class="$type === 'text' ? $inputClass.' uppercase' : $inputClass" aria-describedby="entry-{{ $field }}-hint" />
                    @if ($hint($field))<p id="entry-{{ $field }}-hint" class="mt-1 text-xs text-[#4A5568] dark:text-slate-400" data-prefilled="{{ $field }}">{{ $hint($field) }}</p>@endif
                    <x-input-error :messages="$errors->get('form.'.$field)" class="mt-1" />
                </div>
            @endforeach
        </fieldset>

        <fieldset class="grid grid-cols-2 gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 sm:grid-cols-4 dark:border-slate-700 dark:bg-slate-900">
            <legend class="px-1 text-sm font-semibold text-[#1B365D] dark:text-slate-100">Actual times (UTC)</legend>
            @foreach ($clockLabels as $field => $label)
                <div>
                    <x-input-label for="entry-{{ $field }}">{{ $label }}@if (in_array($field, ['out', 'in'], true)) <span class="text-xs font-normal text-[#4A5568] dark:text-slate-400">· for pay</span>@endif</x-input-label>
                    <x-text-input id="entry-{{ $field }}" wire:model.live.blur="form.{{ $field }}" inputmode="numeric" placeholder="HH:MM" autocomplete="off" :class="$inputClass" />
                    <x-input-error :messages="$errors->get('form.'.$field)" class="mt-1" />
                </div>
            @endforeach
            @if ($actualTimes !== [])
                <div class="col-span-full flex flex-col gap-1 rounded-lg bg-[#F8F9FA] p-3 font-mono text-xs text-[#0B0E14] dark:bg-slate-800/60 dark:text-slate-200" data-actual-times aria-live="polite">
                    <p class="flex flex-wrap gap-x-4 gap-y-1">
                        @foreach ($actualTimes as $time)
                            <span>{{ $time['label'] }} {{ $time['at'] }}@if ($time['nextDay']) <span class="font-sans text-[#4A5568] dark:text-slate-400">(next day)</span>@endif</span>
                        @endforeach
                    </p>
                    @if ($calculatedTimes !== [])
                        <p class="flex flex-wrap gap-x-4 gap-y-1" data-calculated-times>
                            @isset($calculatedTimes['total'])<span>Block (OUT to IN) {{ $calculatedTimes['total'] }}</span>@endisset
                            @isset($calculatedTimes['air'])<span>Air (OFF to ON) {{ $calculatedTimes['air'] }}</span>@endisset
                        </p>
                    @endif
                </div>
            @endif
        </fieldset>

        <fieldset class="grid grid-cols-2 gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 sm:grid-cols-4 dark:border-slate-700 dark:bg-slate-900">
            <legend class="px-1 text-sm font-semibold text-[#1B365D] dark:text-slate-100">Logged time (H:MM or decimal hours)</legend>
            @foreach ($durationLabels as $field => $label)
                @continue($hideOperating && in_array($field, $operatingOnly, true))
                <div>
                    <x-input-label for="entry-{{ $field }}" :value="$label" />
                    <x-text-input id="entry-{{ $field }}" wire:model.live.blur="form.{{ $field }}" inputmode="decimal" autocomplete="off" :class="$inputClass" />
                    <x-input-error :messages="$errors->get('form.'.$field)" class="mt-1" />
                </div>
            @endforeach
            @if ($canUseCalculatedTimes)
                <button type="button" wire:click="useCalculatedTimes" wire:loading.attr="disabled" class="col-span-full w-fit rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60 dark:text-slate-200">
                    Use calculated times
                </button>
            @endif
            @if ($discrepancies !== [])
                <ul class="col-span-full flex flex-col gap-1 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200" data-discrepancies role="status">
                    @foreach ($discrepancies as $discrepancy)
                        <li>{{ $discrepancy }}</li>
                    @endforeach
                </ul>
            @endif
        </fieldset>

        @unless ($hideOperating)
        <fieldset class="grid grid-cols-2 gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 sm:grid-cols-3 lg:grid-cols-5 dark:border-slate-700 dark:bg-slate-900" data-role-and-counts>
            <legend class="px-1 text-sm font-semibold text-[#1B365D] dark:text-slate-100">Role and counts</legend>
            <div>
                <x-input-label for="entry-pilot_flying" value="Pilot flying" />
                <select id="entry-pilot_flying" wire:model.live.change="form.pilot_flying" class="mt-1 block w-full rounded-md border-gray-300 bg-white text-gray-900 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                    <option value="">Not recorded</option>
                    <option value="pf">PF</option>
                    <option value="pm">PM</option>
                </select>
            </div>
            @foreach ($countLabels as $field => $label)
                <div>
                    <x-input-label for="entry-{{ $field }}" :value="$label" />
                    <x-text-input id="entry-{{ $field }}" type="number" min="0" max="99" wire:model.live.blur="form.{{ $field }}" :class="$inputClass" />
                    <x-input-error :messages="$errors->get('form.'.$field)" class="mt-1" />
                </div>
            @endforeach
        </fieldset>
        @endunless

        <details wire:ignore.self class="rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <summary class="cursor-pointer rounded text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">More details</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                <div>
                    <x-input-label for="entry-holds" value="Holds" />
                    <x-text-input id="entry-holds" type="number" min="0" max="99" wire:model.live.blur="form.holds" :class="$inputClass" />
                    <x-input-error :messages="$errors->get('form.holds')" class="mt-1" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="entry-approaches" value="Approaches (comma separated)" />
                    <x-text-input id="entry-approaches" wire:model.live.blur="form.approaches" autocomplete="off" :class="$inputClass" />
                    <x-input-error :messages="$errors->get('form.approaches')" class="mt-1" />
                </div>
                <div class="col-span-full">
                    <x-input-label for="entry-remarks" value="Remarks (private)" />
                    <textarea id="entry-remarks" wire:model.live.blur="form.remarks" rows="3" class="mt-1 block w-full rounded-md border-gray-300 bg-white text-gray-900 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"></textarea>
                    <x-input-error :messages="$errors->get('form.remarks')" class="mt-1" />
                </div>
            </div>
        </details>

        @if ($entry?->isConfirmed())
            <div class="rounded-xl border border-[#C5A059]/60 bg-amber-50/60 p-4 dark:border-amber-700/60 dark:bg-amber-950/20">
                <p class="text-xs text-[#4A5568] dark:text-slate-300">Totals and exports use revision {{ $entry->currentRevision?->number }} until you confirm.</p>
                @if ($amendmentChanges !== [])
                    <ul class="mt-2 space-y-1 text-sm text-[#0B0E14] dark:text-slate-200" aria-label="Changes to confirm">
                        @foreach ($amendmentChanges as $field => $change)
                            <li>
                                <strong>{{ $changeLabels[$field] }}</strong>
                                @if ($field === 'remarks')
                                    updated
                                @else
                                    <span class="break-words font-mono">{{ $change['before'] === '' ? 'Blank' : $change['before'] }}</span>
                                    <span aria-hidden="true">→</span><span class="sr-only">to</span>
                                    <span class="break-words font-mono">{{ $change['after'] === '' ? 'Blank' : $change['after'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <details wire:ignore.self class="mt-2">
                    <summary class="w-fit cursor-pointer rounded text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">Add a note (optional)</summary>
                    <x-input-label for="entry-amendment-reason" value="Private amendment note" class="mt-2" />
                    <x-text-input id="entry-amendment-reason" wire:model="amendmentReason" maxlength="500" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('amendmentReason')" class="mt-1" />
                </details>
            </div>
        @endif

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" wire:loading.attr="disabled" data-confirm-entry class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60">
                <x-heroicon-o-check-circle class="h-4 w-4" aria-hidden="true" />{{ $entry?->isConfirmed() ? 'Confirm amendment' : 'Confirm entry' }}
            </button>
            <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="inline-flex min-h-11 items-center rounded-lg border border-[#1B365D]/25 bg-white px-4 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">Save draft</button>
            @if ($entry && (! $entry->isConfirmed() || $entry->hasDraft()))
                <button type="button" wire:click="discardDraft" wire:confirm="{{ $entry->isConfirmed() ? 'Discard this amendment draft?' : 'Discard this draft entry?' }}" class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-red-700 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-red-300 dark:hover:bg-red-950/40">{{ $entry->isConfirmed() ? 'Discard amendment' : 'Discard draft' }}</button>
            @endif
            @if ($entry?->isConfirmed())
                <a href="{{ route('logbook.export', ['entry' => $entry->public_id]) }}" class="ms-auto text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Download entry (.csv)</a>
            @endif
        </div>
    </form>

    @if ($revisions->isNotEmpty())
        <section aria-labelledby="entry-history-heading" class="border-t border-[#1B365D]/10 pt-4 dark:border-slate-800">
            <h2 id="entry-history-heading" class="text-sm font-semibold text-[#4A5568] dark:text-slate-300">Revision history</h2>
            <ol class="mt-2 flex flex-col gap-1 text-xs text-[#4A5568] dark:text-slate-400">
                @foreach ($revisions as $revision)
                    <li wire:key="revision-{{ $revision->id }}" data-revision="{{ $revision->number }}">
                        <span class="font-semibold text-[#0B0E14] dark:text-slate-200">Revision {{ $revision->number }}</span>
                        · {{ $revision->source->label() }} · Confirmed {{ $revision->confirmed_at->utc()->format('M j, Y H:i') }}Z
                        · Total {{ \App\Services\Logbook\LogbookDuration::clock($revision->total_seconds) ?: '—' }}
                        @if ($revision->amendment_reason) · Reason: {{ $revision->amendment_reason }} @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
