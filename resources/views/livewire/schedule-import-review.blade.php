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
            <p>This extraction has expired or belongs to another session. <a href="{{ route('schedule.index') }}#schedule-import-form" class="font-semibold underline underline-offset-4">Import the schedule again</a> to save it.</p>
        </section>
    @elseif ($existing)
        <section role="status" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 text-sm text-[#0B0E14] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
            <p>This source was already saved on {{ $existing->created_at?->utc()->format('M j, Y H:i') }}Z. Saving it again would not change your schedule.</p>
            <a href="{{ route('schedule.index', array_filter(['month' => $existing->coverage_starts_on?->format('Y-m')])) }}" class="mt-2 inline-flex min-h-10 items-center font-semibold text-[#1B365D] underline underline-offset-4 dark:text-slate-100">Open schedule</a>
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

        @if ($canDeclareComplete)
            <label class="flex items-start gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 text-sm dark:border-slate-700 dark:bg-slate-900">
                <input type="checkbox" wire:model.live="complete" class="mt-0.5 h-5 w-5 rounded border-slate-400 text-[#1B365D] focus:ring-[#C5A059]">
                <span>
                    <span class="font-semibold text-[#0B0E14] dark:text-slate-100">This upload is my complete schedule for {{ $source->coverageStartsOn }} – {{ $source->coverageEndsOn }}</span>
                    <span class="block text-xs text-[#4A5568] dark:text-slate-400">Only a complete upload can remove assignments it no longer shows. Screenshots and partial pages leave everything else as it is.</span>
                </span>
            </label>
        @endif

        @if ($reviewItems !== [])
            <section aria-labelledby="review-heading" class="rounded-xl border border-[#C5A059]/60 bg-amber-50/60 p-4 dark:border-amber-700/60 dark:bg-amber-950/20">
                <h2 id="review-heading" class="font-semibold text-[#1B365D] dark:text-amber-200">Needs review</h2>
                <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-300">These could match more than one assignment, changed more than a confident match allows, or differ from a correction or removal you made. Items you leave for review stay listed on your schedule.</p>
                <ul class="mt-3 flex flex-col gap-3">
                    @foreach ($reviewItems as $item)
                        @php($key = $item->observation->occurrenceKey)
                        <li wire:key="review-{{ $key }}" class="rounded-lg bg-white p-3 dark:bg-slate-900">
                            <fieldset>
                                <legend class="font-mono text-sm font-semibold text-[#0B0E14] dark:text-slate-100">{{ $item->observation->label() }} · {{ $item->observation->startsAt?->utc()->format('M j H:i') ?? $item->observation->serviceDate }}{{ $item->observation->startsAt ? 'Z' : '' }}</legend>
                                <p class="text-xs text-[#4A5568] dark:text-slate-400">{{ $item->reason }}</p>
                                <div class="mt-2 flex flex-col gap-1 text-sm">
                                    @foreach ($item->candidates as $candidate)
                                        <label class="flex min-h-9 items-center gap-2"><input type="radio" wire:model="decisions.{{ $key }}" value="{{ $reference($candidate) }}" class="text-[#1B365D] focus:ring-[#C5A059]"> Apply to {{ $describe($candidate) }}</label>
                                    @endforeach
                                    <label class="flex min-h-9 items-center gap-2"><input type="radio" wire:model="decisions.{{ $key }}" value="new" class="text-[#1B365D] focus:ring-[#C5A059]"> Add as a new assignment</label>
                                    <label class="flex min-h-9 items-center gap-2"><input type="radio" wire:model="decisions.{{ $key }}" value="skip" class="text-[#1B365D] focus:ring-[#C5A059]" @checked(! isset($decisions[$key]) || $decisions[$key] === 'skip')> Leave for review</label>
                                </div>
                            </fieldset>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($changedItems !== [])
            <section aria-labelledby="changed-heading">
                <h2 id="changed-heading" class="mb-2 font-semibold text-[#0B0E14] dark:text-slate-100">Changes</h2>
                <ul class="flex flex-col gap-2">
                    @foreach ($changedItems as $item)
                        <li class="rounded-lg border border-[#1B365D]/15 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                            <p class="font-mono text-sm font-semibold text-[#1B365D] dark:text-slate-100">{{ $item->observation->label() }}</p>
                            <ul class="mt-1 list-inside list-disc font-mono text-xs text-[#4A5568] dark:text-slate-300">
                                @foreach ($item->changes as $change)<li>{{ $change }}</li>@endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($newItems !== [])
            <section aria-labelledby="new-heading">
                <h2 id="new-heading" class="mb-2 font-semibold text-[#0B0E14] dark:text-slate-100">New assignments · {{ count($newItems) }}</h2>
                <ul class="grid gap-1 font-mono text-xs text-[#0B0E14] sm:grid-cols-2 dark:text-slate-200">
                    @foreach ($newItems as $item)
                        <li class="rounded-md bg-white px-3 py-2 dark:bg-slate-900">{{ $item->observation->label() }} · {{ $item->observation->startsAt?->utc()->format('M j H:i') ?? $item->observation->serviceDate.' all day' }}{{ $item->observation->startsAt ? 'Z' : '' }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($plan->removals !== [])
            <section aria-labelledby="removals-heading" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <h2 id="removals-heading" class="font-semibold text-[#0B0E14] dark:text-slate-100">Not in this source</h2>
                <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">Select the assignments to mark as cancelled. They keep their history and calendar identity.</p>
                <ul class="mt-2 flex flex-col gap-1 text-sm">
                    @foreach ($plan->removals as $record)
                        <li><label class="flex min-h-9 items-center gap-2"><input type="checkbox" wire:model="removals" value="{{ $reference($record) }}" class="rounded border-slate-400 text-[#1B365D] focus:ring-[#C5A059]"> <span class="font-mono">{{ $describe($record) }}</span></label></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <x-input-error :messages="$errors->get('preview')" />
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" wire:click="apply" wire:loading.attr="disabled" wire:target="apply,complete" data-apply-schedule-import
                class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60">
                <span wire:loading.remove wire:target="apply">Save to schedule</span>
                <span wire:loading wire:target="apply" role="status">Saving…</span>
            </button>
            <a href="{{ route('schedule.index') }}" class="text-sm text-[#4A5568] underline underline-offset-4 dark:text-slate-300">Cancel</a>
        </div>
    @endif
</div>
