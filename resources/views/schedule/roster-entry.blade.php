<li x-show="roster === 'all' || roster === '{{ $entry['filter'] }}'" id="{{ $entry['anchor'] }}" wire:key="{{ $entry['anchor'] }}" data-schedule-entry="{{ $entry['id'] }}"
    @class(['grid scroll-mt-24 gap-1 p-4 target:ring-2 target:ring-[#C5A059] sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center',
        'border-[#1B365D]/15 dark:border-slate-700' => ! $entry['cancelled'],
        'border-dashed border-slate-300 opacity-70 dark:border-slate-600' => $entry['cancelled']])>
    <span class="font-mono text-sm text-[#0B0E14] dark:text-slate-200">{{ $entry['time'] }}</span>
    <span class="min-w-0 sm:col-start-1">
        <span @class(['block truncate font-mono font-semibold', 'text-[#1B365D] dark:text-slate-100' => $entry['kind'] === 'flight', 'text-[#0B0E14] dark:text-slate-200' => $entry['kind'] !== 'flight', 'line-through' => $entry['cancelled']])>{{ $entry['title'] }}</span>
        <span class="block text-sm text-[#4A5568] dark:text-slate-400">
            {{ implode(' · ', array_filter([$entry['subtitle'], ...$entry['badges'], $entry['source']])) }}
        </span>
        <button type="button" x-on:click="toggleDetails('{{ $entry['reference'] }}')"
            aria-expanded="false" x-bind:aria-expanded="(details.open === '{{ $entry['reference'] }}').toString()" aria-controls="details-{{ $entry['id'] }}"
            class="cc-schedule-toggle">
            {{ $icons['details'] }}
            <span x-text="details.open === '{{ $entry['reference'] }}' ? 'Hide details' : 'View details'">View details</span>
            <span class="sr-only">{{ $entry['title'] }}</span>
        </button>
        @if ($entry['baseline'])<span class="block text-sm text-[#4A5568] dark:text-slate-400">{{ $entry['baseline'] }}</span>@endif
        @if ($entry['corrected'] !== [])
            <span class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-[#4A5568] dark:text-slate-400" data-corrected-fields>
                @foreach ($entry['corrected'] as $note)
                    <span class="inline-flex items-center gap-1">{{ $icons['corrected'] }}{{ $note }}</span>
                @endforeach
            </span>
        @endif
        @if ($entry['links'] !== [])
            <span class="mt-1 flex flex-wrap gap-3 text-xs">
                @foreach ($entry['links'] as $link)
                    <a href="{{ $link['href'] }}" wire:navigate class="font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">{{ $link['label'] }}</a>
                @endforeach
            </span>
        @endif
        @if ($entry['history'] !== [])
            <details class="mt-1 text-xs text-[#4A5568] dark:text-slate-400" data-correction-history>
                <summary class="w-fit cursor-pointer rounded focus-visible:ring-2 focus-visible:ring-[#C5A059]">History · {{ count($entry['history']) }}</summary>
                <ol class="mt-1 flex flex-col gap-1 border-l border-[#1B365D]/15 pl-3 dark:border-slate-700">
                    @foreach ($entry['history'] as $item)
                        <li><span class="font-mono">{{ $item['when'] }}</span> · {{ $item['summary'] }}@if ($item['reason']) · “{{ $item['reason'] }}”@endif</li>
                    @endforeach
                </ol>
            </details>
        @endif
    </span>
    <span class="flex items-center gap-2 sm:col-start-2 sm:row-start-1 sm:row-span-2 sm:justify-end">
        <span class="rounded-full px-2 py-0.5 text-xs {{ $entry['statusClasses'] }}">{{ $entry['status'] }}</span>
        @if ($entry['removed'])
            <button type="button" wire:click="restore(@js($entry['reference']), {{ $entry['revision'] }})" wire:loading.attr="disabled" wire:target="restore" aria-label="Restore {{ $entry['title'] }} to your schedule" title="Restore"
                class="cc-schedule-action">
                {{ $icons['restore'] }}
            </button>
        @elseif (! $entry['cancelled'])
            <button type="button" wire:click="edit(@js($entry['reference']))" aria-label="Correct {{ $entry['title'] }}" title="Correct" aria-expanded="{{ $editing === $entry['reference'] ? 'true' : 'false' }}"
                class="cc-schedule-action">
                {{ $icons['edit'] }}
            </button>
            <button type="button" wire:click="remove(@js($entry['reference']), {{ $entry['revision'] }})" wire:confirm="Remove {{ $entry['title'] }} from your schedule? Its imported details and history are kept, and you can restore it." wire:loading.attr="disabled" wire:target="remove" aria-label="Remove {{ $entry['title'] }} from your schedule" title="Remove from schedule"
                class="cc-schedule-action cc-schedule-action-remove">
                {{ $icons['remove'] }}
            </button>
        @endif
        <a href="{{ $entry['downloadHref'] }}" aria-label="Download {{ $entry['title'] }} (.ics)" title="Download .ics" class="cc-schedule-action">
            {{ $icons['download'] }}
        </a>
    </span>
    <div id="details-{{ $entry['id'] }}" wire:ignore x-cloak x-show="details.open === '{{ $entry['reference'] }}'" class="min-w-0 sm:col-span-2">
        <p role="status" x-text="detailsStatus('{{ $entry['reference'] }}')" class="text-xs text-[#4A5568] dark:text-slate-300"></p>
        <div x-html="details.cards['{{ $entry['reference'] }}'] ?? ''"></div>
    </div>
    @if ($entry['filter'] === 'scheduled')
        <div class="sm:col-span-2">
            <button type="button" aria-expanded="{{ $checking === $entry['reference'] ? 'true' : 'false' }}"
                wire:click="{{ $checking === $entry['reference'] ? 'closeCheck' : "checkSchedule('".$entry['reference']."')" }}"
                wire:loading.attr="disabled" wire:target="checkSchedule('{{ $entry['reference'] }}')"
                class="cc-schedule-check">
                {{ $checking === $entry['reference'] ? 'Close duty and rest checks' : 'Check duty and rest' }}
                <span class="sr-only">{{ $entry['title'] }}</span>
            </button>
            <span wire:loading wire:target="checkSchedule('{{ $entry['reference'] }}')" role="status" class="ml-2 text-xs text-[#4A5568] dark:text-slate-300">Checking duty and rest…</span>
            @if ($checking === $entry['reference'])
                @include('schedule.compliance')
            @endif
        </div>
    @endif
    @if ($editing === $entry['reference'])
        <form wire:submit="saveCorrection" class="mt-2 flex flex-col gap-3 border-t border-[#1B365D]/10 pt-3 sm:col-span-2 dark:border-slate-700" aria-label="Correct {{ $entry['title'] }}" data-correction-form>
            <p class="text-xs text-[#4A5568] dark:text-slate-400">Your correction is kept separately from the imported values. A later import that disagrees with it waits for your review.</p>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($correctionFields as $field => $input)
                    <div>
                        <x-input-label for="correction-{{ $field }}" :value="$input['label']" />
                        @if ($input['type'] === 'participation')
                            <select id="correction-{{ $field }}" wire:model="correction.{{ $field }}" class="mt-1 block min-h-10 w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-[#1B365D] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                                @foreach ($participations as $participation)
                                    <option value="{{ $participation->value }}">{{ $participation->label() }}</option>
                                @endforeach
                            </select>
                        @else
                            <x-text-input id="correction-{{ $field }}" :type="$input['type']" wire:model="correction.{{ $field }}" class="mt-1 block min-h-10 w-full font-mono text-sm" />
                        @endif
                        <x-input-error :messages="$errors->get('correction.'.$field)" class="mt-1" />
                    </div>
                @endforeach
            </div>
            <div>
                <x-input-label for="correction-reason" value="Reason (optional)" />
                <x-text-input id="correction-reason" wire:model="correctionReason" maxlength="500" class="mt-1 block min-h-10 w-full text-sm" placeholder="e.g. Crew scheduling moved the departure" />
                <x-input-error :messages="$errors->get('correctionReason')" class="mt-1" />
            </div>
            <x-input-error :messages="$errors->get('correction')" />
            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" wire:loading.attr="disabled" wire:target="saveCorrection" class="inline-flex min-h-10 items-center rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60">Save correction</button>
                <button type="button" wire:click="cancelEdit" class="inline-flex min-h-10 items-center rounded-lg px-3 text-sm text-[#4A5568] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">Cancel</button>
            </div>
        </form>
    @endif
</li>
