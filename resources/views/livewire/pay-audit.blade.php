<div class="mx-auto flex max-w-5xl flex-col gap-5 px-4 py-6 sm:px-6" data-pay-audit>
    <x-reports.tabs current="pay-audit" />

    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Pay audit</h1>
            <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">
                @if ($report)
                    <span class="font-semibold text-[#0B0E14] dark:text-slate-100" data-pay-audit-title>{{ $report->title }}</span>
                    · <span class="font-mono" data-pay-audit-period>{{ $report->periodLabel }}</span>
                @else
                    Choose dates and an actuals cutoff, then work through preparation before reading the results.
                @endif
            </p>
        </div>
        @if ($report)
            <button type="button" wire:click="saveRun" wire:loading.attr="disabled" data-pay-audit-save class="print:hidden inline-flex min-h-10 items-center gap-2 rounded-lg border border-[#1B365D]/25 bg-white px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                <x-heroicon-o-bookmark class="h-4 w-4" aria-hidden="true" />Save this audit
            </button>
        @endif
    </header>

    <form wire:submit="generate" aria-label="Audit dates" class="print:hidden flex flex-col gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <fieldset class="flex flex-wrap gap-4 text-sm">
            <legend class="sr-only">Select by</legend>
            @foreach ($modes as $option)
                <label class="inline-flex min-h-9 items-center gap-2 font-semibold text-[#0B0E14] dark:text-slate-200">
                    <input type="radio" wire:model.live="mode" value="{{ $option->value }}" class="text-[#1B365D] focus:ring-[#C5A059]" @disabled($option === \App\Enums\PayAuditSelectionMode::PayrollMonth && $months->isEmpty())>
                    {{ $option->label() }}
                </label>
            @endforeach
        </fieldset>

        <div class="grid gap-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
            @if ($mode === \App\Enums\PayAuditSelectionMode::PayrollMonth->value)
                <div class="sm:col-span-2">
                    <x-input-label for="pay-audit-month" value="Payroll month" />
                    <select id="pay-audit-month" wire:model="month" class="mt-1 block w-full rounded-md border-gray-300 font-mono shadow-sm focus:border-[#1B365D] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                        @foreach ($months as $option)
                            <option value="{{ $option->label }}">{{ $option->label }} · {{ $option->starts_on->toDateString() }} to {{ $option->ends_on->toDateString() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('month')" class="mt-1" />
                </div>
            @else
                <div>
                    <x-input-label for="pay-audit-from" value="From (UTC)" />
                    <x-text-input id="pay-audit-from" type="date" wire:model="from" class="mt-1 block w-full font-mono" />
                    <x-input-error :messages="$errors->get('from')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="pay-audit-to" value="Through (UTC)" />
                    <x-text-input id="pay-audit-to" type="date" wire:model="to" class="mt-1 block w-full font-mono" />
                    <x-input-error :messages="$errors->get('to')" class="mt-1" />
                </div>
            @endif
            <div>
                <x-input-label for="pay-audit-cutoff" value="Actuals through (UTC)" />
                <x-text-input id="pay-audit-cutoff" type="date" wire:model="cutoff" class="mt-1 block w-full font-mono" />
                <x-input-error :messages="$errors->get('cutoff')" class="mt-1" />
            </div>
            <x-primary-button class="min-h-11 justify-center">Generate</x-primary-button>
        </div>
        @if ($months->isEmpty())
            <p class="text-xs text-[#4A5568] dark:text-slate-400" data-pay-audit-no-months>No payroll months are published yet, so exact dates are used.</p>
        @endif
        <x-input-error :messages="$errors->get('mode')" />
    </form>

    @if ($report && $preparation)
        <x-pay-audit.preparation :preparation="$preparation" :report="$report" :show-details="$showDetails" :review-entry="$reviewEntry" :review-leg="$reviewLeg" :review-date="$reviewDate" :review-type="$reviewType"
            :bulk="['type' => $bulkType, 'options' => $bulkOptions, 'preview' => $bulkPreview, 'value' => $bulkValue, 'source' => $bulkSource, 'reason' => $bulkReason, 'status' => $bulkStatus]" />

        @if ($showDetails)
            <div id="pay-audit-details" data-pay-audit-details>
                <x-pay-audit.report :report="$report" :pilot-name="$pilotName" :live="true" :reviews="false" :review-entry="$reviewEntry" :review-leg="$reviewLeg" :review-date="$reviewDate" :review-type="$reviewType" />
            </div>
        @endif
    @endif

    @if ($runs->isNotEmpty())
        <section aria-labelledby="pay-audit-runs-heading" class="flex flex-col gap-2" data-pay-audit-runs>
            <h2 id="pay-audit-runs-heading" class="text-sm font-semibold text-[#1B365D] dark:text-slate-100">Saved audits</h2>
            <ul class="flex flex-col divide-y divide-[#1B365D]/10 rounded-xl border border-[#1B365D]/15 bg-white dark:divide-slate-800 dark:border-slate-700 dark:bg-slate-900">
                @foreach ($runs as $run)
                    <li wire:key="pay-audit-run-{{ $run->public_id }}">
                        <a href="{{ route('audits.pay.runs.show', $run) }}" wire:navigate class="flex min-h-11 flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-[#C5A059]">
                            <span class="font-mono font-semibold text-[#1B365D] dark:text-slate-100">{{ $run->period_label ?? $run->starts_on->toDateString().' to '.$run->ends_on->toDateString() }}</span>
                            <span class="text-xs text-[#4A5568] dark:text-slate-400">Actuals through {{ $run->actuals_cutoff->toDateString() }} · saved {{ $run->generated_at->toDateTimeString('minute') }} UTC</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
