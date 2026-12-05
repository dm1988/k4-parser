@props(['row', 'reviewEntry' => null, 'reviewType' => null])

@php
    $badge = [
        'included' => 'bg-emerald-50 text-emerald-900 ring-emerald-600/20 dark:bg-emerald-950 dark:text-emerald-200',
        'needs_review' => 'bg-amber-50 text-amber-900 ring-amber-600/20 dark:bg-amber-950 dark:text-amber-200',
        'excluded' => 'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300',
        'separate_rule' => 'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300',
    ];
@endphp

<li wire:key="pay-audit-review-{{ $row['key'] }}" data-pay-audit-entry="{{ $row['entryPublicId'] }}" class="flex flex-col gap-2 rounded-xl border border-[#1B365D]/15 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
    <div class="grid gap-1 sm:grid-cols-[7rem_minmax(0,1fr)_auto] sm:items-start">
        <span class="font-mono text-sm">{{ $row['date'] }}</span>
        <span class="min-w-0">
            <a href="{{ $row['entryHref'] }}" wire:navigate class="block truncate rounded font-mono font-semibold text-[#1B365D] underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">{{ $row['title'] }}</a>
            <span class="block text-xs text-[#4A5568] dark:text-slate-400">{{ $row['detail'] }}@if ($row['detail'] !== '') · @endif Revision {{ $row['revision'] }}</span>
        </span>
        <span class="font-mono text-sm sm:text-end" data-pay-audit-block>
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
    @foreach (array_filter([$row['blockNote'], $row['totalNote']]) as $note)
        <p class="text-xs text-amber-900 dark:text-amber-200">{{ $note }}</p>
    @endforeach

    @if ($reviewEntry === $row['entryPublicId'])
        <form wire:submit="submitReview" class="flex flex-col gap-2 rounded-lg border border-[#1B365D]/15 bg-[#F8F9FA] p-3 dark:border-slate-700 dark:bg-slate-800" aria-label="Confirm {{ $row['title'] }} for the audit" data-pay-audit-review>
            @if ($reviewType === 'inclusion')
                <fieldset class="flex flex-wrap gap-4 text-sm">
                    <legend class="sr-only">Does this flight count?</legend>
                    <label class="inline-flex items-center gap-2"><input type="radio" wire:model="reviewValue" value="include" class="text-[#1B365D] focus:ring-[#C5A059]">Count as Kalitta flying</label>
                    <label class="inline-flex items-center gap-2"><input type="radio" wire:model="reviewValue" value="exclude" class="text-[#1B365D] focus:ring-[#C5A059]">Exclude</label>
                </fieldset>
            @else
                <p class="text-sm">Confirm that this entry's reported total is its actual OUT–IN block.</p>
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
            @if ($row['canReviewInclusion'])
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
</li>
