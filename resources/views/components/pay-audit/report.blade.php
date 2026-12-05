@props(['report', 'live' => false, 'reviewEntry' => null, 'reviewType' => null])

@php
    $groupTitles = [
        'needs_review' => ['Needs review', 'Flights the audit cannot place yet. They are not in the subtotal.'],
        'included' => ['Included flights', 'Confirmed flights counted for Kalitta.'],
        'other' => ['Excluded or paid under another rule', 'Not part of the flight block subtotal.'],
        'context' => ['Same trip, outside these dates', 'Shown so a trip that crosses the selection edge stays visible. Not counted.'],
    ];
    $badge = [
        'included' => 'bg-emerald-50 text-emerald-900 ring-emerald-600/20 dark:bg-emerald-950 dark:text-emerald-200',
        'needs_review' => 'bg-amber-50 text-amber-900 ring-amber-600/20 dark:bg-amber-950 dark:text-amber-200',
        'excluded' => 'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300',
        'separate_rule' => 'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300',
    ];
@endphp

<div class="flex flex-col gap-5" data-pay-audit-report>
    <section aria-labelledby="pay-audit-result-heading" class="grid gap-3 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <article class="flex flex-col gap-2 rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <h2 id="pay-audit-result-heading" class="text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400">Completed flight block · generated</h2>
            <p class="font-mono text-3xl font-bold text-[#1B365D] dark:text-slate-100" data-pay-audit-subtotal>
                {{ $report->subtotalClock }} <span class="text-base font-semibold text-[#4A5568] dark:text-slate-400">({{ $report->subtotalDecimal }} h)</span>
            </p>
            <p class="text-sm text-[#4A5568] dark:text-slate-300">Actual OUT–IN block of included flights through the actuals cutoff. It is not payable credit or pay: guarantees, deadhead, reserve and other credits are not calculated yet.</p>
            @if (count($report->byPeriod) > 1 || ($report->byPeriod !== [] && $report->byPeriod[0]['label'] === 'No published month'))
                <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-1 border-t border-[#1B365D]/10 pt-2 text-sm dark:border-slate-800" data-pay-audit-by-period>
                    @foreach ($report->byPeriod as $period)
                        <dt class="text-[#4A5568] dark:text-slate-400">{{ $period['label'] }}</dt>
                        <dd class="text-end font-mono text-[#0B0E14] dark:text-slate-200">{{ $period['clock'] }} ({{ $period['decimal'] }})</dd>
                    @endforeach
                </dl>
            @endif
        </article>

        <article class="flex flex-col gap-2 rounded-xl border border-[#1B365D]/15 bg-white p-4 text-sm dark:border-slate-700 dark:bg-slate-900" data-pay-audit-periods>
            <h2 class="text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400">Official payroll months</h2>
            @forelse ($report->officialPeriods as $period)
                <p class="text-[#0B0E14] dark:text-slate-200">
                    <span class="font-mono font-semibold">{{ $period['label'] }}</span>
                    · {{ $period['starts_on'] }} to {{ $period['ends_on'] }} ({{ $period['date_basis'] }}) · revision {{ $period['revision'] }}
                    @if ($period['coverage'] === 'partial')
                        <span class="text-amber-900 dark:text-amber-200">· partly selected</span>
                    @endif
                </p>
            @empty
                <p class="text-amber-900 dark:text-amber-200">No published payroll month covers these dates.</p>
            @endforelse
            @foreach ($report->documents as $document)
                <a href="{{ $document['href'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 self-start rounded font-semibold text-[#1B365D] underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200" data-pay-audit-calendar>
                    <x-heroicon-o-document-text class="h-4 w-4" aria-hidden="true" />{{ $document['label'] }}
                </a>
            @endforeach
        </article>
    </section>

    <section aria-labelledby="pay-audit-coverage-heading" class="rounded-xl border border-amber-600/25 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-500/30 dark:bg-amber-950/40 dark:text-amber-100" data-pay-audit-coverage>
        <h2 id="pay-audit-coverage-heading" class="font-semibold">Incomplete audit</h2>
        <p class="mt-1">This version totals completed flight block only. Compare the rest with Rainmaker yourself.</p>
        <details class="mt-2">
            <summary class="cursor-pointer rounded font-semibold focus-visible:ring-2 focus-visible:ring-[#C5A059]">What is not calculated ({{ count($report->coverage) }})</summary>
            <ul class="mt-2 flex flex-col gap-1">
                @foreach ($report->coverage as $item)
                    <li data-pay-audit-missing="{{ $item['key'] }}"><span class="font-semibold">{{ $item['label'] }}:</span> {{ $item['note'] }}</li>
                @endforeach
            </ul>
        </details>
    </section>

    <p class="text-sm text-[#4A5568] dark:text-slate-300" data-pay-audit-counts>
        {{ $report->counts['included'] }} included · {{ $report->counts['needs_review'] }} need review · {{ $report->counts['needs_block'] }} missing block times · {{ $report->counts['excluded'] + $report->counts['separate_rule'] }} excluded or under another rule · {{ $report->counts['prospective'] }} after the cutoff
    </p>

    @foreach ($report->groups as $group => $rows)
        @continue($rows === [])
        <section aria-labelledby="pay-audit-group-{{ $group }}" class="flex flex-col gap-2" data-pay-audit-group="{{ $group }}">
            <div>
                <h2 id="pay-audit-group-{{ $group }}" class="text-sm font-semibold text-[#1B365D] dark:text-slate-100">{{ $groupTitles[$group][0] }} · {{ count($rows) }}</h2>
                <p class="text-xs text-[#4A5568] dark:text-slate-400">{{ $groupTitles[$group][1] }}</p>
            </div>
            <ul class="flex flex-col gap-2">
                @foreach ($rows as $row)
                    <li wire:key="pay-audit-row-{{ $row['key'] }}" data-pay-audit-entry="{{ $row['entryPublicId'] }}" class="flex flex-col gap-2 rounded-xl border border-[#1B365D]/15 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                        <div class="grid gap-1 sm:grid-cols-[7rem_minmax(0,1fr)_auto] sm:items-start">
                            <span class="font-mono text-sm text-[#0B0E14] dark:text-slate-200">{{ $row['date'] }}</span>
                            <span class="min-w-0">
                                <a href="{{ $row['entryHref'] }}" wire:navigate class="block truncate rounded font-mono font-semibold text-[#1B365D] underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">{{ $row['title'] }}</a>
                                <span class="block text-xs text-[#4A5568] dark:text-slate-400">
                                    {{ $row['detail'] }}@if ($row['detail'] !== '') · @endif Revision {{ $row['revision'] }}
                                    @if ($row['attributedPeriod']) · {{ $row['attributedPeriod'] }} @endif
                                </span>
                            </span>
                            <span class="font-mono text-sm text-[#0B0E14] sm:text-end dark:text-slate-200" data-pay-audit-block>
                                @if ($row['block'] !== null)
                                    {{ $row['block'] }} <span class="text-xs text-[#4A5568] dark:text-slate-400">({{ $row['blockDecimal'] }})</span>
                                @else
                                    <span class="text-xs text-amber-900 dark:text-amber-200">Block unknown</span>
                                @endif
                            </span>
                        </div>
                        <p class="text-xs text-[#4A5568] dark:text-slate-300">
                            <span @class(['mr-1 inline-flex items-center rounded-full px-2 py-0.5 font-semibold ring-1 ring-inset', $badge[$row['inclusion']]])>{{ $row['inclusionLabel'] }}</span>
                            {{ $row['inclusionReason'] }}
                        </p>
                        @foreach (array_filter([$row['blockNote'], $row['totalNote'], $row['attributionNote'], $row['amending'] ? 'Amendment in progress. The audit uses confirmed revision '.$row['revision'].'.' : null, $row['completed'] ? null : 'After the actuals cutoff, so not in the subtotal.']) as $note)
                            <p class="text-xs text-amber-900 dark:text-amber-200">{{ $note }}</p>
                        @endforeach

                        @if ($live && $group !== 'context')
                            @if ($reviewEntry === $row['entryPublicId'])
                                <form wire:submit="submitReview" class="flex flex-col gap-2 rounded-lg border border-[#1B365D]/15 bg-[#F8F9FA] p-3 dark:border-slate-700 dark:bg-slate-800" aria-label="Confirm {{ $row['title'] }} for the audit" data-pay-audit-review>
                                    @if ($reviewType === 'inclusion')
                                        <fieldset class="flex flex-wrap gap-4 text-sm">
                                            <legend class="sr-only">Does this flight count?</legend>
                                            <label class="inline-flex items-center gap-2"><input type="radio" wire:model="reviewValue" value="include" class="text-[#1B365D] focus:ring-[#C5A059]">Count as Kalitta flying</label>
                                            <label class="inline-flex items-center gap-2"><input type="radio" wire:model="reviewValue" value="exclude" class="text-[#1B365D] focus:ring-[#C5A059]">Exclude</label>
                                        </fieldset>
                                    @else
                                        <p class="text-sm text-[#0B0E14] dark:text-slate-200">Confirm that this entry's reported total is its actual OUT–IN block.</p>
                                    @endif
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <div>
                                            <x-input-label for="review-source-{{ $row['key'] }}" value="Source" />
                                            <x-text-input id="review-source-{{ $row['key'] }}" wire:model="reviewSource" maxlength="200" placeholder="Roster, ACARS, company schedule" class="mt-1 block w-full" />
                                            <x-input-error :messages="$errors->get('reviewSource')" class="mt-1" />
                                        </div>
                                        <div>
                                            <x-input-label for="review-reason-{{ $row['key'] }}" value="Reason" />
                                            <x-text-input id="review-reason-{{ $row['key'] }}" wire:model="reviewReason" maxlength="500" class="mt-1 block w-full" />
                                            <x-input-error :messages="$errors->get('reviewReason')" class="mt-1" />
                                        </div>
                                    </div>
                                    <x-input-error :messages="$errors->get('review')" />
                                    <x-input-error :messages="$errors->get('reviewValue')" />
                                    <div class="flex flex-wrap gap-2">
                                        <x-primary-button class="min-h-10">Save confirmation</x-primary-button>
                                        <x-secondary-button type="button" wire:click="cancelReview" class="min-h-10">Cancel</x-secondary-button>
                                    </div>
                                </form>
                            @else
                                <div class="flex flex-wrap gap-2">
                                    @if ($row['canReviewInclusion'] && ($row['inclusion'] !== 'included' || $row['hasInclusionInput']))
                                        <button type="button" wire:click="startReview('{{ $row['entryPublicId'] }}', 'inclusion')" class="inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 px-3 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-100">
                                            {{ $row['inclusion'] === 'needs_review' ? 'Confirm for this audit' : 'Change confirmation' }}
                                        </button>
                                    @endif
                                    @if ($row['canConfirmBlock'])
                                        <button type="button" wire:click="startReview('{{ $row['entryPublicId'] }}', 'block_basis')" class="inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 px-3 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-100">
                                            Reported total is actual block
                                        </button>
                                    @endif
                                </div>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    @if (collect($report->groups)->flatten(1)->isEmpty())
        <p class="rounded-xl bg-white p-5 text-sm text-[#4A5568] dark:bg-slate-900 dark:text-slate-300" data-pay-audit-empty>
            No confirmed logbook entries depart in these dates. <a href="{{ route('logbook.index') }}" wire:navigate class="font-semibold text-[#1B365D] underline underline-offset-2 dark:text-slate-200">Open your Logbook</a> to confirm drafts or add flights.
        </p>
    @endif
</div>
