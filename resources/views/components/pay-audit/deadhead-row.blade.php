@props(['row', 'reviewLeg' => null])

<li wire:key="pay-audit-deadhead-{{ $row['key'] }}" data-pay-audit-deadhead="{{ $row['legPublicId'] }}" class="flex flex-col gap-2 rounded-xl border border-[#1B365D]/15 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
    <div class="grid gap-1 sm:grid-cols-[7rem_minmax(0,1fr)_auto] sm:items-start">
        <span class="font-mono text-sm">{{ $row['date'] }}</span>
        <span class="min-w-0">
            <span class="block truncate font-mono font-semibold text-[#1B365D] dark:text-slate-100">DH {{ $row['label'] }}</span>
            <span class="block text-xs text-[#4A5568] dark:text-slate-400">{{ $row['carrier'] ?? 'Carrier category not confirmed' }}</span>
        </span>
        <span class="font-mono text-sm sm:text-end">
            @if ($row['credit'] !== null)
                DHD {{ $row['credit'] }} <span class="text-xs text-[#4A5568] dark:text-slate-400">({{ $row['creditDecimal'] }})</span>
            @else
                <span class="text-xs text-amber-900 dark:text-amber-200">No credit yet</span>
            @endif
        </span>
    </div>
    <p @class(['text-xs', 'text-amber-900 dark:text-amber-200' => $row['needsAction'], 'text-[#4A5568] dark:text-slate-300' => ! $row['needsAction']])>{{ $row['explanation'] }}</p>

    @if ($reviewLeg === $row['legPublicId'])
        <form wire:submit="submitReview" class="flex flex-col gap-2 rounded-lg border border-[#1B365D]/15 bg-[#F8F9FA] p-3 dark:border-slate-700 dark:bg-slate-800" aria-label="Confirm the carrier for deadhead {{ $row['label'] }}" data-pay-audit-review>
            <fieldset class="flex flex-col gap-1 text-sm">
                <legend class="mb-1 font-semibold">Which kind of carrier was this deadhead on?</legend>
                <label class="inline-flex items-center gap-2"><input type="radio" wire:model="reviewValue" value="passenger" class="text-[#1B365D] focus:ring-[#C5A059]">Passenger carrier · 50% of scheduled block</label>
                <label class="inline-flex items-center gap-2"><input type="radio" wire:model="reviewValue" value="non_passenger" class="text-[#1B365D] focus:ring-[#C5A059]">Non-passenger carrier · 50% of actual block</label>
            </fieldset>
            <div class="grid gap-2 sm:grid-cols-2">
                <div>
                    <x-input-label for="deadhead-source-{{ $row['legPublicId'] }}" value="Source" />
                    <x-text-input id="deadhead-source-{{ $row['legPublicId'] }}" wire:model="reviewSource" maxlength="200" placeholder="Ticket, travel itinerary" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('reviewSource')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="deadhead-reason-{{ $row['legPublicId'] }}" value="Reason" />
                    <x-text-input id="deadhead-reason-{{ $row['legPublicId'] }}" wire:model="reviewReason" maxlength="500" class="mt-1 block w-full" />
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
        <div>
            <button type="button" wire:click="startDeadheadReview('{{ $row['legPublicId'] }}')" class="inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 px-3 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-100">
                {{ $row['carrier'] === null ? 'Confirm carrier' : 'Change carrier' }}
            </button>
        </div>
    @endif
</li>
