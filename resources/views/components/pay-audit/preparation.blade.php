@props(['preparation', 'report', 'showDetails' => false, 'reviewEntry' => null, 'reviewLeg' => null, 'reviewDate' => null, 'reviewType' => null, 'bulk' => []])

@php
    $muted = 'text-[#4A5568] dark:text-slate-400';
    $link = 'inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 px-3 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-100';
    $blockRows = array_values(array_filter($report->groups['included'], fn (array $row): bool => $row['completed'] && $row['block'] === null));
    $inclusionRows = array_values(array_filter($report->actionRows, fn (array $row): bool => $row['inclusion'] === 'needs_review'));
    $deadheadActions = array_values(array_filter($report->deadheadRows, fn (array $row): bool => $row['needsAction']));
    $deadheadConfirmed = array_values(array_filter($report->deadheadRows, fn (array $row): bool => ! $row['needsAction']));
    $results = $preparation['results'];
    $columnLabels = $report->table ? collect($report->table->columns)->pluck('label', 'code')->all() : [];
    $bulkType = $bulk['type'] ?? null;
    $otherBulkTypes = ['vacation_status' => 'Vacation or Personal Days', 'sick_status' => 'Sick leave', 'cbt_status' => 'Computer Based Training', 'one_in_seven' => 'One-in-sevens'];
@endphp

<section aria-labelledby="pay-audit-preparation-heading" class="flex flex-col gap-4 print:hidden" data-pay-audit-preparation>
    <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="pay-audit-preparation-heading" class="text-lg font-semibold text-[#1B365D] dark:text-slate-100">Audit preparation</h2>
            <p class="text-sm {{ $muted }}" data-pay-audit-progress>
                {{ $preparation['complete'] }} of {{ $preparation['counted'] }} tasks complete
                @if ($preparation['open'] > 0) · {{ $preparation['open'] }} {{ $preparation['open'] === 1 ? 'needs' : 'need' }} you @endif
                @if ($preparation['unsupported'] > 0) · {{ $preparation['unsupported'] }} unsupported @endif
            </p>
        </div>
        <p class="text-xs {{ $muted }}">Saved as you go. Come back any time to continue.</p>
    </div>

    @if ($bulk['status'] ?? null)
        <p role="status" class="rounded-lg border border-emerald-600/25 bg-emerald-50 p-3 text-sm text-emerald-950 dark:border-emerald-500/30 dark:bg-emerald-950/40 dark:text-emerald-100" data-pay-audit-bulk-status>{{ $bulk['status'] }}</p>
    @endif

    <ol class="flex flex-col gap-3">
        @foreach ($preparation['steps'] as $step)
            <li wire:key="pay-audit-step-{{ $step['key'] }}">
                <section aria-labelledby="pay-audit-step-{{ $step['key'] }}" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900" data-pay-audit-step="{{ $step['key'] }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 id="pay-audit-step-{{ $step['key'] }}" class="font-semibold text-[#1B365D] dark:text-slate-100"><span class="font-mono text-[#C5A059]" aria-hidden="true">{{ $step['letter'] }}</span><span class="sr-only">Step {{ $step['letter'] }}:</span> {{ $step['title'] }}</h3>
                        <x-pay-audit.task-status :status="$step['status']" />
                    </div>
                    @if ($step['note'])
                        <p class="mt-1 text-xs {{ $muted }}">{{ $step['note'] }}</p>
                    @endif

                    <ul class="mt-3 flex flex-col divide-y divide-[#1B365D]/10 dark:divide-slate-800">
                        @foreach ($step['tasks'] as $task)
                            @php($open = $task['status']->isOpen() || $task['status'] === \App\Enums\PayAuditTaskStatus::Unsupported)
                            <li wire:key="pay-audit-task-{{ $task['key'] }}" class="flex flex-col gap-2 py-3 first:pt-0 last:pb-0" data-pay-audit-task="{{ $task['key'] }}">
                                <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-semibold text-[#0B0E14] dark:text-slate-100">{{ $task['title'] }}</p>
                                        <p class="text-sm text-[#0B0E14] dark:text-slate-200" data-pay-audit-task-summary>{{ $task['summary'] }}</p>
                                    </div>
                                    <x-pay-audit.task-status :status="$task['status']" />
                                </div>

                                @if ($open || $task['status'] === \App\Enums\PayAuditTaskStatus::IfApplicable)
                                    <p class="text-xs {{ $muted }}"><span class="font-semibold">Why it matters:</span> {{ $task['why'] }}</p>
                                @endif

                                @if ($task['items'] !== [] && ($open || $task['action'] === null))
                                    <ul class="flex flex-col gap-1 text-sm" aria-label="Affected by {{ $task['title'] }}">
                                        @foreach ($task['items'] as $item)
                                            <li wire:key="pay-audit-item-{{ $task['key'] }}-{{ $item['key'] }}" class="flex flex-wrap items-center gap-x-3 gap-y-1" data-pay-audit-task-item="{{ $item['key'] }}">
                                                <span class="font-mono">{{ $item['label'] }}</span>
                                                @if ($item['detail'])<span class="text-xs {{ $muted }}">{{ $item['detail'] }}</span>@endif
                                                @if ($item['action'] && isset($item['action']['href']))
                                                    <a href="{{ $item['action']['href'] }}" wire:navigate class="text-xs font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">{{ $item['action']['label'] }}<span class="sr-only"> {{ $item['label'] }}</span></a>
                                                @elseif ($item['action'] && isset($item['action']['day']))
                                                    <button type="button" x-data x-on:click="await $wire.startDayReview(@js($item['action']['day']['type']), @js($item['action']['day']['date'])); document.getElementById('pay-audit-day-question')?.focus()"
                                                        wire:loading.attr="disabled" wire:target="startDayReview"
                                                        class="text-xs font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60 dark:text-slate-200">{{ $item['action']['label'] }}<span class="sr-only"> {{ $task['title'] }} for {{ $item['label'] }}</span></button>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                @if ($bulkType !== null && $bulkType === $task['key'])
                                    <x-pay-audit.bulk-form :type="$bulkType" :options="$bulk['options']" :preview="$bulk['preview']" :value="$bulk['value']" :source="$bulk['source']" :reason="$bulk['reason']" />
                                @elseif ($task['bulk'] && $task['status']->isOpen())
                                        <div><button type="button" wire:click="startBulk('{{ $task['bulk'] }}')" wire:loading.attr="disabled" wire:target="startBulk" class="{{ $link }}" data-pay-audit-bulk-start="{{ $task['bulk'] }}">{{ $task['bulk'] === 'deadhead_carrier' ? 'Confirm several deadheads at once' : 'Record several days at once' }}</button></div>
                                @endif

                                @if ($task['inline'] === 'days')
                                    @if (isset($otherBulkTypes[$bulkType]))
                                        <x-pay-audit.bulk-form :type="$bulkType" :options="$bulk['options']" :preview="$bulk['preview']" :value="$bulk['value']" :source="$bulk['source']" :reason="$bulk['reason']" />
                                    @else
                                        <div x-data="{ type: 'vacation_status' }" class="flex flex-wrap items-end gap-2">
                                            <div>
                                                <x-input-label for="pay-audit-bulk-other" value="Several days of" />
                                                <select id="pay-audit-bulk-other" x-model="type" class="mt-1 block rounded-md border-gray-300 bg-white text-sm text-gray-900 shadow-sm focus:border-[#1B365D] focus:ring-[#C5A059] dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                                                    @foreach ($otherBulkTypes as $value => $label)
                                                        <option value="{{ $value }}">{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <button type="button" x-on:click="$wire.startBulk(type)" wire:loading.attr="disabled" wire:target="startBulk" class="{{ $link }}" data-pay-audit-bulk-start="other">Choose days</button>
                                        </div>
                                    @endif
                                @endif

                                @if ($task['inline'] === 'inclusion' && ($inclusionRows !== [] || $report->confirmedRows !== []))
                                    @if ($inclusionRows !== [])
                                        <ul class="flex flex-col gap-2">
                                            @foreach ($inclusionRows as $row)
                                                <x-pay-audit.review-row :row="$row" :review-entry="$reviewEntry" :review-type="$reviewType" />
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($report->confirmedRows !== [])
                                        <details @if (in_array($reviewEntry, array_column($report->confirmedRows, 'entryPublicId'), true)) open @endif class="rounded-lg border border-[#1B365D]/15 p-3 dark:border-slate-700" data-pay-audit-confirmed>
                                            <summary class="cursor-pointer rounded text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">Your confirmations · {{ count($report->confirmedRows) }}</summary>
                                            <ul class="mt-2 flex flex-col gap-2">
                                                @foreach ($report->confirmedRows as $row)
                                                    <x-pay-audit.review-row :row="$row" :review-entry="$reviewEntry" :review-type="$reviewType" />
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endif
                                @elseif ($task['inline'] === 'block' && $blockRows !== [])
                                    <ul class="flex flex-col gap-2">
                                        @foreach ($blockRows as $row)
                                            <x-pay-audit.review-row :row="$row" :review-entry="$reviewEntry" :review-type="$reviewType" />
                                        @endforeach
                                    </ul>
                                @elseif ($task['inline'] === 'deadhead' && $report->deadheadRows !== [])
                                    @if ($deadheadActions !== [])
                                        <ul class="flex flex-col gap-2">
                                            @foreach ($deadheadActions as $row)
                                                <x-pay-audit.deadhead-row :row="$row" :review-leg="$reviewLeg" />
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($deadheadConfirmed !== [])
                                        <details @if (in_array($reviewLeg, array_column($deadheadConfirmed, 'legPublicId'), true)) open @endif class="rounded-lg border border-[#1B365D]/15 p-3 dark:border-slate-700" data-pay-audit-deadhead-confirmed>
                                            <summary class="cursor-pointer rounded text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">Credited deadheads · {{ count($deadheadConfirmed) }}</summary>
                                            <ul class="mt-2 flex flex-col gap-2">
                                                @foreach ($deadheadConfirmed as $row)
                                                    <x-pay-audit.deadhead-row :row="$row" :review-leg="$reviewLeg" />
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endif
                                @elseif ($task['inline'] === 'days' && $report->table)
                                    <x-pay-audit.day-statements :report="$report" :review-date="$reviewDate" :review-type="$reviewType" />
                                @endif

                                @if ($task['action'])
                                    <div><a href="{{ $task['action']['href'] }}" wire:navigate class="{{ $link }}">{{ $task['action']['label'] }}</a></div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            </li>
        @endforeach

        <li>
            <section aria-labelledby="pay-audit-step-results" class="flex flex-col gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900" data-pay-audit-step="results">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 id="pay-audit-step-results" class="font-semibold text-[#1B365D] dark:text-slate-100"><span class="font-mono text-[#C5A059]" aria-hidden="true">E</span><span class="sr-only">Step E:</span> Review supported results</h3>
                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-900 ring-1 ring-inset ring-amber-600/30 dark:bg-amber-950 dark:text-amber-200" data-pay-audit-preview>Partial preview</span>
                </div>
                <p class="text-sm text-[#0B0E14] dark:text-slate-200" data-pay-audit-readiness>
                    @if ($preparation['open'] > 0)
                        {{ $preparation['open'] }} preparation {{ \Illuminate\Support\Str::plural('task', $preparation['open']) }} still {{ $preparation['open'] === 1 ? 'needs' : 'need' }} you, so some values below are missing or rest on assumptions.
                    @else
                        Your preparation tasks are done. This is still not a complete gross-pay audit: compare what is not calculated with Rainmaker yourself.
                    @endif
                </p>

                <x-logbook.duplicates-notice :count="$preparation['duplicates']" />

                @if ($report->table)
                    <dl class="grid gap-3 text-sm sm:grid-cols-2" data-pay-audit-results>
                        <div>
                            <dt class="font-semibold text-[#1B365D] dark:text-slate-100">Calculated</dt>
                            <dd class="mt-1 flex flex-col gap-0.5" data-pay-audit-results-group="calculated">
                                @forelse ($results['calculated'] as $code)
                                    <span><span class="font-mono font-semibold">{{ $code }}</span> <span class="font-mono"><x-pay-audit.cell :cell="$report->table->totals[$code]" inline /></span> <span class="text-xs {{ $muted }}">{{ $columnLabels[$code] ?? '' }}</span></span>
                                @empty
                                    <span class="{{ $muted }}">No calculated values yet.</span>
                                @endforelse
                                @if ($results['zero'] !== [])
                                    <span class="text-xs {{ $muted }}">Known zero: <span class="font-mono">{{ implode(', ', $results['zero']) }}</span></span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-[#1B365D] dark:text-slate-100">Conditional</dt>
                            <dd class="mt-1 flex flex-col gap-0.5" data-pay-audit-results-group="conditional">
                                @forelse ($results['conditional'] as $code => $dates)
                                    <span><span class="font-mono font-semibold">{{ $code }}</span> <span class="font-mono"><x-pay-audit.cell :cell="$report->table->totals[$code]" inline /></span> <span class="text-xs {{ $muted }}">rests on an assumption on {{ count($dates) }} {{ \Illuminate\Support\Str::plural('day', count($dates)) }}</span></span>
                                @empty
                                    <span class="{{ $muted }}">No value rests on an assumption.</span>
                                @endforelse
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-[#1B365D] dark:text-slate-100">Waiting on inputs</dt>
                            <dd class="mt-1 flex flex-col gap-0.5" data-pay-audit-results-group="waiting">
                                @forelse ($results['waiting'] as $code)
                                    <span><span class="font-mono font-semibold">{{ $code }}</span> <span class="text-xs text-amber-900 dark:text-amber-200">{{ $report->table->totals[$code]['label'] }}</span> <span class="text-xs {{ $muted }}">{{ $report->table->totals[$code]['reason'] }}</span></span>
                                @empty
                                    <span class="{{ $muted }}">Nothing is waiting on an input.</span>
                                @endforelse
                                @foreach ($report->table->header as $item)
                                    @if (str_starts_with($item['label'], 'Line Guarantee') && $item['cell']['state'] !== 'known')
                                        <span><span class="font-semibold">{{ $item['label'] }}</span> <span class="text-xs text-amber-900 dark:text-amber-200">{{ $item['cell']['label'] }}</span></span>
                                    @endif
                                @endforeach
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-[#1B365D] dark:text-slate-100">Not calculated by this version</dt>
                            <dd class="mt-1 flex flex-col gap-0.5" data-pay-audit-results-group="unsupported">
                                @foreach ($results['notCalculated'] as $label)
                                    <span>{{ $label }}</span>
                                @endforeach
                                @if ($results['unsupported'] !== [])
                                    <span class="text-xs {{ $muted }}">Columns: <span class="font-mono">{{ implode(', ', $results['unsupported']) }}</span></span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                @endif

                <div>
                    <button type="button" wire:click="$toggle('showDetails')" aria-expanded="{{ $showDetails ? 'true' : 'false' }}" data-pay-audit-details-toggle
                        class="{{ $link }}">{{ $showDetails ? 'Hide' : 'Show' }} daily table, summary and rules</button>
                </div>
            </section>
        </li>
    </ol>
</section>
