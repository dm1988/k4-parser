@props(['type', 'options', 'preview', 'value' => '', 'source' => '', 'reason' => ''])

@php
    $inputType = \App\Enums\PayAuditInputType::from($type);
    $isDeadhead = $inputType === \App\Enums\PayAuditInputType::DeadheadCarrier;
    $noun = $isDeadhead ? 'deadhead' : 'Day';
    $answerLabel = fn (?string $value): string => match (true) {
        $value === null => 'No answer yet',
        $isDeadhead => ['passenger' => 'Passenger carrier', 'non_passenger' => 'Non-passenger carrier'][$value] ?? $value,
        default => \App\View\Models\PayAuditReportViewModel::DAY_LABELS[$type.':'.$value] ?? $value,
    };
    $sources = $isDeadhead ? ['Airline ticket', 'Travel itinerary'] : ['Scheduling Portal', 'Awarded line', 'Crew scheduling message'];
    $options = collect($options)->keyBy('subject');
    $chip = 'min-h-8 rounded-full border border-[#1B365D]/25 px-2.5 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] aria-pressed:border-[#C5A059] aria-pressed:bg-[#C5A059]/15 dark:border-slate-600 dark:text-slate-100';
    $small = 'inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 px-3 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-100';
@endphp

<div class="flex flex-col gap-3 rounded-lg border border-[#1B365D]/15 bg-[#F8F9FA] p-3 text-sm dark:border-slate-700 dark:bg-slate-800" data-pay-audit-bulk="{{ $type }}">
    @if ($preview === [])
        <form wire:submit="previewBulk" class="flex flex-col gap-3" aria-label="Record one answer for several {{ \Illuminate\Support\Str::plural($noun) }}">
            <fieldset x-data>
                <legend class="font-semibold">Select the {{ \Illuminate\Support\Str::plural($noun) }} this answer is true for</legend>
                <div class="mt-1 flex flex-wrap gap-2">
                    <button type="button" x-on:click="$wire.bulkSelected = @js($options->keys()->values()->all())" class="{{ $small }}">Select all {{ $options->count() }}</button>
                    <button type="button" x-on:click="$wire.bulkSelected = []" class="{{ $small }}">Clear</button>
                </div>
                <ul class="mt-2 flex max-h-72 flex-col gap-1 overflow-y-auto rounded-lg border border-[#1B365D]/10 bg-white p-2 dark:border-slate-700 dark:bg-slate-900">
                    @foreach ($options as $option)
                        <li wire:key="bulk-option-{{ $option['subject'] }}">
                            <label class="flex min-h-9 flex-wrap items-center gap-x-2 gap-y-0.5">
                                <input type="checkbox" wire:model="bulkSelected" value="{{ $option['subject'] }}" class="rounded border-slate-300 text-[#1B365D] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-800">
                                <span class="font-mono">{{ $option['label'] }}</span>
                                @if ($option['detail'])<span class="text-xs text-[#4A5568] dark:text-slate-400">{{ $option['detail'] }}</span>@endif
                                @if ($option['current'] !== null)<span class="text-xs font-semibold text-[#1B365D] dark:text-slate-200">· Now: {{ $answerLabel($option['current']) }}</span>@endif
                            </label>
                        </li>
                    @endforeach
                </ul>
                <x-input-error :messages="$errors->get('bulkSelected')" class="mt-1" />
            </fieldset>

            <fieldset class="flex flex-col gap-1">
                <legend class="mb-1 font-semibold">Answer for every selected {{ $noun }}</legend>
                @foreach ($inputType->values() as $choice)
                    <label class="inline-flex items-center gap-2"><input type="radio" wire:model="bulkValue" value="{{ $choice }}" class="text-[#1B365D] focus:ring-[#C5A059]">{{ $answerLabel($choice) }}</label>
                @endforeach
                <x-input-error :messages="$errors->get('bulkValue')" />
            </fieldset>

            <div x-data>
                <x-input-label for="bulk-source-{{ $type }}" value="Source covering every selected {{ $noun }}" />
                <x-text-input id="bulk-source-{{ $type }}" wire:model="bulkSource" maxlength="200" class="mt-1 block w-full" />
                <div role="group" aria-label="Common sources" class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($sources as $common)
                        <button type="button" x-on:click="$wire.bulkSource = @js($common)" x-bind:aria-pressed="($wire.bulkSource === @js($common)).toString()" class="{{ $chip }}">{{ $common }}</button>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('bulkSource')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="bulk-reason-{{ $type }}" value="Note (optional)" />
                <x-text-input id="bulk-reason-{{ $type }}" wire:model="bulkReason" maxlength="500" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('bulkReason')" class="mt-1" />
            </div>

            <x-input-error :messages="$errors->get('bulk')" />
            <div class="flex flex-wrap gap-2">
                <x-primary-button class="min-h-10" wire:loading.attr="disabled" wire:target="previewBulk">Review changes</x-primary-button>
                <x-secondary-button type="button" wire:click="cancelBulk" class="min-h-10">Cancel</x-secondary-button>
            </div>
        </form>
    @else
        @php
            $saving = array_values(array_filter($preview, fn (array $change): bool => $change['change'] !== 'unchanged'));
            $kept = count($preview) - count($saving);
        @endphp
        <section aria-labelledby="bulk-preview-{{ $type }}" class="flex flex-col gap-2" data-pay-audit-bulk-preview>
            <h4 id="bulk-preview-{{ $type }}" class="font-semibold">Review before saving</h4>
            <p>
                <span class="font-semibold">{{ $answerLabel($value) }}</span>
                · Source: {{ $source }}@if ($reason !== '') · Note: {{ $reason }}@endif
            </p>
            <ul class="flex flex-col divide-y divide-[#1B365D]/10 rounded-lg border border-[#1B365D]/10 bg-white px-2 dark:divide-slate-800 dark:border-slate-700 dark:bg-slate-900">
                @foreach ($preview as $change)
                    @php($option = $options->get($change['subject']))
                    <li wire:key="bulk-change-{{ $change['subject'] }}" class="flex flex-wrap items-center gap-x-2 gap-y-0.5 py-1.5" data-pay-audit-bulk-change="{{ $change['change'] }}">
                        <span class="font-mono">{{ $option['label'] ?? $change['subject'] }}</span>
                        @if ($option['detail'] ?? null)<span class="text-xs text-[#4A5568] dark:text-slate-400">{{ $option['detail'] }}</span>@endif
                        <span class="text-xs">
                            @if ($change['change'] === 'unchanged')
                                <span class="text-[#4A5568] dark:text-slate-400">Already {{ $answerLabel($change['current']) }} · skipped</span>
                            @else
                                {{ $answerLabel($change['current']) }} <span aria-hidden="true">→</span><span class="sr-only">changes to</span> <span class="font-semibold">{{ $answerLabel($value) }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
            <p class="text-xs text-[#4A5568] dark:text-slate-400">
                {{ count($saving) }} {{ \Illuminate\Support\Str::plural('answer', count($saving)) }} will be saved, each with this source.@if ($kept > 0) {{ $kept }} already {{ $kept === 1 ? 'has' : 'have' }} this answer and {{ $kept === 1 ? 'is' : 'are' }} left as {{ $kept === 1 ? 'it is' : 'they are' }}.@endif
                Earlier answers stay in their history.
            </p>
            <x-input-error :messages="$errors->get('bulk')" />
            <div class="flex flex-wrap gap-2">
                @if ($saving !== [])
                    <x-primary-button type="button" wire:click="saveBulk" wire:loading.attr="disabled" wire:target="saveBulk" class="min-h-10" data-pay-audit-bulk-save>Save {{ count($saving) }} {{ \Illuminate\Support\Str::plural('answer', count($saving)) }}</x-primary-button>
                @endif
                <x-secondary-button type="button" wire:click="editBulk" class="min-h-10">Back to edit</x-secondary-button>
                <x-secondary-button type="button" wire:click="cancelBulk" class="min-h-10">Cancel</x-secondary-button>
            </div>
        </section>
    @endif
</div>
