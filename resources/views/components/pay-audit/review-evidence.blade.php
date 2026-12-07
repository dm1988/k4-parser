@props(['id', 'sources', 'canExclude' => false])

@php($choiceClass = 'min-h-8 rounded-full border border-[#1B365D]/25 px-2.5 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] aria-pressed:border-[#C5A059] aria-pressed:bg-[#C5A059]/15 dark:border-slate-600 dark:text-slate-100')

<div x-data class="flex flex-col gap-2">
    <div>
        <x-input-label :for="$id.'-source'" value="Source" />
        <x-text-input :id="$id.'-source'" wire:model="reviewSource" maxlength="200" class="mt-1 block w-full" />
        <div role="group" aria-label="Common sources" class="mt-2 flex flex-wrap gap-1.5">
            @foreach ($sources as $source)
                <button type="button" x-on:click="$wire.reviewSource = @js($source)"
                    x-bind:aria-pressed="($wire.reviewSource === @js($source)).toString()" class="{{ $choiceClass }}">{{ $source }}</button>
            @endforeach
        </div>
        <x-input-error :messages="$errors->get('reviewSource')" class="mt-1" />
    </div>

    @if ($canExclude)
        <div x-show="$wire.reviewValue === 'exclude'" x-cloak>
            <p class="text-sm font-medium">Exclusion reason (optional)</p>
            <div role="group" aria-label="Common exclusion reasons" class="mt-1 flex flex-wrap gap-1.5">
                @foreach (['Other employer', 'Personal flight', 'Duplicate entry'] as $reason)
                    <button type="button" x-on:click="$wire.reviewReason = @js($reason)"
                        x-bind:aria-pressed="($wire.reviewReason === @js($reason)).toString()" class="{{ $choiceClass }}">{{ $reason }}</button>
                @endforeach
            </div>
        </div>
    @endif

    <details wire:ignore.self>
        <summary class="w-fit cursor-pointer rounded text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">
            <span x-text="$wire.reviewReason ? 'Edit note (optional)' : 'Add a note (optional)'">Add a note (optional)</span>
        </summary>
        <x-input-label :for="$id.'-reason'" value="Note" class="mt-2" />
        <x-text-input :id="$id.'-reason'" wire:model="reviewReason" maxlength="500" class="mt-1 block w-full" />
        <x-input-error :messages="$errors->get('reviewReason')" class="mt-1" />
    </details>
</div>
