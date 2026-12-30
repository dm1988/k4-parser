<div class="mx-auto flex max-w-4xl flex-col gap-5 px-4 py-6 sm:px-6" data-schedule-import-review>
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Review schedule changes</h1>
            @if ($source)
                <p class="mt-1 font-mono text-sm text-[#4A5568] dark:text-slate-300">{{ $source->label }} · {{ $source->kind->label() }} · {{ $source->completeness->label() }}</p>
            @endif
        </div>
        <a href="{{ route('schedule.index') }}" class="rounded text-sm font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Schedule</a>
    </header>

    @if ($parseKey)
        <livewire:roster-import-queue-panel :current="$parseKey" />
    @endif

    @foreach ($source?->warnings ?? [] as $warning)
        <p role="status" class="wrap-anywhere rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/30 dark:text-amber-200">{{ $warning }}</p>
    @endforeach

    @if ($error)
        <section role="alert" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/30 dark:text-amber-200">
            <p>{{ $error }}</p>
            @if ($lineFallback)
                <a href="{{ $lineFallback['href'] }}" class="mt-2 inline-flex min-h-10 items-center font-semibold underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059]">{{ $lineFallback['label'] }}</a>
            @endif
        </section>
    @elseif ($expired)
        <section role="alert" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/30 dark:text-amber-200">
            <p>This extraction has expired or belongs to another session. <a href="{{ route('schedule.imports.create') }}" class="font-semibold underline underline-offset-4">Import the schedule again</a> to save it.</p>
        </section>
    @elseif ($existing)
        <section role="status" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 text-sm text-[#0B0E14] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
            <p>This source was already saved on {{ $existing->created_at?->utc()->format('M j, Y H:i') }}Z. Saving it again would not change your schedule.</p>
            <a href="{{ route('schedule.index', array_filter(['month' => $existing->coverage_starts_on?->format('Y-m')])) }}" class="mt-2 inline-flex min-h-10 items-center font-semibold text-[#1B365D] underline underline-offset-4 dark:text-slate-100">Open schedule</a>
            <a href="{{ route('schedule.imports.receipt', ['import' => $existing->public_id]) }}" class="mt-2 ml-4 inline-flex min-h-10 items-center font-semibold text-[#1B365D] underline underline-offset-4 dark:text-slate-100">View its receipt</a>
            @if ($parseKey)
                <a href="{{ route('schedule.imports.create') }}" class="mt-2 ml-4 inline-flex min-h-10 items-center font-semibold text-[#1B365D] underline underline-offset-4 dark:text-slate-100">Import another roster</a>
            @endif
        </section>
    @else
        <dl class="grid grid-cols-2 gap-2 sm:grid-cols-5" aria-label="Summary">
            @foreach ([['New', $counts['create']], ['Changed', $counts['update']], ['No change', $counts['unchanged']], ['Needs review', $counts['review']], ['Removals offered', $counts['removals']]] as [$label, $count])
                <div class="rounded-lg bg-white p-3 dark:bg-slate-900">
                    <dt class="text-xs text-[#4A5568] dark:text-slate-400">{{ $label }}</dt>
                    <dd class="font-mono text-xl font-semibold text-[#1B365D] dark:text-slate-100">{{ $count }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($source->rosterPeriod)
            <section aria-labelledby="coverage-heading" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 text-sm dark:border-slate-700 dark:bg-slate-900">
                <h2 id="coverage-heading" class="font-semibold text-[#0B0E14] dark:text-slate-100">Coverage</h2>
                <dl class="mt-2 grid gap-x-6 gap-y-3 sm:grid-cols-2">
                    <div data-roster-period="{{ $source->rosterPeriod->status->value }}">
                        <dt class="text-xs text-[#4A5568] dark:text-slate-400">Roster period printed in the file</dt>
                        <dd @class(['text-[#0B0E14] dark:text-slate-200' => $source->rosterPeriod->isStated(), 'text-amber-800 dark:text-amber-300' => ! $source->rosterPeriod->isStated()])>{{ $source->rosterPeriod->label }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-[#4A5568] dark:text-slate-400">Assignments found</dt>
                        <dd class="text-[#0B0E14] dark:text-slate-200">{{ $date($source->assignmentsStartOn) }} – {{ $date($source->assignmentsEndOn) }}</dd>
                    </div>
                    @if ($source->documentCreatedAt)
                        <div>
                            <dt class="text-xs text-[#4A5568] dark:text-slate-400">Roster created</dt>
                            <dd class="text-[#0B0E14] dark:text-slate-200">{{ $source->documentCreatedAt->format('M j, Y H:i') }} UTC</dd>
                        </div>
                    @endif
                </dl>
                @if ($canDeclareComplete)
                    <label class="mt-4 flex items-start gap-3 border-t border-[#1B365D]/10 pt-4 dark:border-slate-700">
                        <input type="checkbox" wire:model.live="complete" class="mt-0.5 h-5 w-5 rounded border-slate-400 text-[#1B365D] focus:ring-[#C5A059]">
                        <span>
                            <span class="font-semibold text-[#0B0E14] dark:text-slate-100">This upload is my complete schedule{{ $source->rosterPeriod->isStated() ? ' for '.$source->rosterPeriod->label : '' }}</span>
                            <span class="block text-xs text-[#4A5568] dark:text-slate-400">Saved as partial unless you select this. A partial import never removes assignments. A complete one lists assignments it no longer shows, and you choose which to cancel.</span>
                        </span>
                    </label>
                    @if ($complete && ! $source->rosterPeriod->isStated())
                        <fieldset class="mt-3 pl-8">
                            <legend class="text-xs text-[#4A5568] dark:text-slate-300">The file does not state its period clearly. Enter the dates it fully covers to see possible cancellations.</legend>
                            <div class="mt-2 flex flex-wrap gap-3">
                                <label class="flex flex-col gap-1 text-xs font-semibold text-[#4A5568] dark:text-slate-300">Covers from
                                    <input type="date" wire:model.live="coverageFrom" class="min-h-10 rounded-lg border-slate-300 text-sm focus:border-[#C5A059] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100"></label>
                                <label class="flex flex-col gap-1 text-xs font-semibold text-[#4A5568] dark:text-slate-300">Covers through
                                    <input type="date" wire:model.live="coverageUntil" class="min-h-10 rounded-lg border-slate-300 text-sm focus:border-[#C5A059] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100"></label>
                            </div>
                        </fieldset>
                    @endif
                @else
                    <p class="mt-4 border-t border-[#1B365D]/10 pt-4 text-xs text-[#4A5568] dark:border-slate-700 dark:text-slate-400">This will be saved as a partial import, because part of the schedule could not be read or its sources disagree. No assignment will be removed.</p>
                @endif
            </section>
        @endif

        @if ($preview->reportChanges !== [])
            <section aria-labelledby="report-heading" class="rounded-xl border border-[#C5A059]/60 bg-amber-50/60 p-4 dark:border-amber-700/60 dark:bg-amber-950/20">
                <h2 id="report-heading" class="font-semibold text-[#1B365D] dark:text-amber-200">Report time changes · {{ count($preview->reportChanges) }}</h2>
                <ul class="mt-3 flex flex-col gap-2">
                    @foreach ($preview->reportChanges as $row)
                        <x-schedule.import-change :row="$row" wire:key="report-{{ $row['key'] }}" />
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($preview->cancellations !== [])
            <section aria-labelledby="removals-heading" class="rounded-xl border border-red-200 bg-white p-4 dark:border-red-900 dark:bg-slate-900">
                <h2 id="removals-heading" class="font-semibold text-[#0B0E14] dark:text-slate-100">Not in this source · {{ count($preview->cancellations) }}</h2>
                <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">Select the assignments to mark as cancelled. Anything you leave unselected stays on your schedule.</p>
                <ul class="mt-2 flex flex-col gap-1 text-sm">
                    @foreach ($preview->cancellations as $option)
                        <li wire:key="cancel-{{ $option['decision'] }}"><label class="flex min-h-11 items-start gap-3 py-1"><input type="checkbox" wire:model="removals" value="{{ $option['decision'] }}" class="mt-0.5 rounded border-slate-400 text-[#1B365D] focus:ring-[#C5A059]"> <x-schedule.import-record :record="$option['record']" :status="$option['status']" /></label></li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($preview->undecided !== [])
            <section aria-labelledby="review-heading" class="rounded-xl border border-[#C5A059]/60 bg-amber-50/60 p-4 dark:border-amber-700/60 dark:bg-amber-950/20">
                <h2 id="review-heading" class="font-semibold text-[#1B365D] dark:text-amber-200">Needs review · {{ count($preview->undecided) }}</h2>
                <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-300">These could match more than one assignment, changed more than a confident match allows, or differ from a correction or removal you made. Items you leave for review stay listed on your schedule.</p>
                <ul class="mt-3 flex flex-col gap-3">
                    @foreach ($preview->undecided as $item)
                        <li wire:key="review-{{ $item['key'] }}" class="rounded-lg bg-white p-3 dark:bg-slate-900">
                            <fieldset>
                                <legend class="font-mono text-sm font-semibold text-[#0B0E14] dark:text-slate-100">{{ $item['label'] }}</legend>
                                <p class="text-xs text-[#4A5568] dark:text-slate-400">{{ $item['reason'] }}</p>
                                <div class="mt-2 rounded-md bg-[#F8F9FA] px-3 py-2 dark:bg-slate-800">
                                    <p class="text-xs font-semibold text-[#4A5568] dark:text-slate-300">In this file</p>
                                    <x-schedule.import-record :record="$item['observed']" />
                                </div>
                                <div class="mt-2 flex flex-col gap-1 text-sm">
                                    @foreach ($item['options'] as $option)
                                        <label class="flex min-h-9 items-start gap-2 py-1"><input type="radio" wire:model="decisions.{{ $item['key'] }}" value="{{ $option['decision'] }}" class="mt-0.5 text-[#1B365D] focus:ring-[#C5A059]"> <span><span class="font-semibold">Apply to</span> <x-schedule.import-record :record="$option['record']" :status="$option['status']" /></span></label>
                                    @endforeach
                                    <label class="flex min-h-9 items-center gap-2"><input type="radio" wire:model="decisions.{{ $item['key'] }}" value="new" class="text-[#1B365D] focus:ring-[#C5A059]"> Add as a new assignment</label>
                                    <label class="flex min-h-9 items-center gap-2"><input type="radio" wire:model="decisions.{{ $item['key'] }}" value="skip" class="text-[#1B365D] focus:ring-[#C5A059]" @checked(! isset($decisions[$item['key']]) || $decisions[$item['key']] === 'skip')> Leave for review</label>
                                </div>
                            </fieldset>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($preview->otherChanges !== [])
            <section aria-labelledby="changed-heading">
                <h2 id="changed-heading" class="mb-2 font-semibold text-[#0B0E14] dark:text-slate-100">Other changes · {{ count($preview->otherChanges) }}</h2>
                <ul class="flex flex-col gap-2">
                    @foreach ($preview->otherChanges as $row)
                        <x-schedule.import-change :row="$row" wire:key="change-{{ $row['key'] }}" />
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($preview->additions !== [])
            <section aria-labelledby="new-heading">
                <h2 id="new-heading" class="mb-2 font-semibold text-[#0B0E14] dark:text-slate-100">New assignments · {{ count($preview->additions) }}</h2>
                <ul class="grid gap-1 sm:grid-cols-2">
                    @foreach ($preview->additions as $record)
                        <li class="rounded-md bg-white px-3 py-2 dark:bg-slate-900"><x-schedule.import-record :record="$record" /></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <x-input-error :messages="$errors->get('preview')" />
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" wire:click="apply" wire:loading.attr="disabled" wire:target="apply,complete,coverageFrom,coverageUntil" data-apply-schedule-import
                class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60">
                <span wire:loading.remove wire:target="apply">Save to schedule</span>
                <span wire:loading wire:target="apply" role="status">Saving…</span>
            </button>
            <a href="{{ route('schedule.index') }}" class="text-sm text-[#4A5568] underline underline-offset-4 dark:text-slate-300">Cancel</a>
        </div>
    @endif
</div>
