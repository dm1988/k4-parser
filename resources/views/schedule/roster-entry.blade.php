<li x-show="roster === 'all' || roster === '{{ $entry['filter'] }}'" id="{{ $entry['anchor'] }}" wire:key="{{ $entry['anchor'] }}" data-schedule-entry="{{ $entry['id'] }}"
    class="scroll-mt-24 px-3 target:ring-2 target:ring-[#C5A059] sm:px-4">
    <div class="cc-schedule-row">
        <div class="cc-schedule-when">
            <span @class(['font-mono text-[13px] whitespace-nowrap text-[#0B0E14] sm:text-sm dark:text-slate-200', 'opacity-70' => $entry['cancelled']])>{{ $entry['time'] }}</span>
            <span class="cc-schedule-status {{ $entry['statusClasses'] }}">{{ $entry['status'] }}</span>
        </div>
        <div @class(['cc-schedule-title', 'opacity-70' => $entry['cancelled']])>
            <span @class(['font-mono font-semibold wrap-anywhere', 'text-[#1B365D] dark:text-slate-100' => $entry['kind'] === 'flight', 'text-[#0B0E14] dark:text-slate-200' => $entry['kind'] !== 'flight', 'line-through' => $entry['cancelled']])>{{ $entry['title'] }}</span>
            @foreach ($entry['markers'] as $marker)
                <span class="text-xs text-[#4A5568] dark:text-slate-300">{{ $marker }}</span>
            @endforeach
        </div>
        <div class="cc-schedule-actions" x-on:keydown.escape="closeMenu($el)" x-on:click.outside="if (menu === '{{ $entry['id'] }}') menu = null">
            <button type="button" x-on:click="menu = menu === '{{ $entry['id'] }}' ? null : '{{ $entry['id'] }}'" data-schedule-menu
                aria-expanded="false" x-bind:aria-expanded="(menu === '{{ $entry['id'] }}').toString()" aria-controls="actions-{{ $entry['id'] }}" aria-label="Actions for {{ $entry['title'] }}"
                class="cc-schedule-action sm:hidden">
                {{ $icons['menu'] }}
            </button>
            <div id="actions-{{ $entry['id'] }}" role="group" aria-label="Actions for {{ $entry['title'] }}" class="cc-schedule-menu max-sm:hidden"
                x-bind:class="{ 'max-sm:hidden': menu !== '{{ $entry['id'] }}' }" x-on:click="closeMenu($el.parentElement)">
                @if ($entry['removed'])
                    <button type="button" wire:click="restore(@js($entry['reference']), {{ $entry['revision'] }})" wire:loading.attr="disabled" wire:target="restore" aria-label="Restore {{ $entry['title'] }} to your schedule" title="Restore"
                        class="cc-schedule-action">
                        {{ $icons['restore'] }}<span class="sm:hidden">Restore</span>
                    </button>
                @elseif (! $entry['cancelled'])
                    <button type="button" wire:click="edit(@js($entry['reference']))" aria-label="Correct {{ $entry['title'] }}" title="Correct" aria-expanded="{{ $editing === $entry['reference'] ? 'true' : 'false' }}"
                        class="cc-schedule-action">
                        {{ $icons['edit'] }}<span class="sm:hidden">Correct</span>
                    </button>
                    <button type="button" wire:click="remove(@js($entry['reference']), {{ $entry['revision'] }})" wire:confirm="Remove {{ $entry['title'] }} from your schedule? Its imported details and history are kept, and you can restore it." wire:loading.attr="disabled" wire:target="remove" aria-label="Remove {{ $entry['title'] }} from your schedule" title="Remove from schedule"
                        class="cc-schedule-action cc-schedule-action-remove">
                        {{ $icons['remove'] }}<span class="sm:hidden">Remove</span>
                    </button>
                @endif
                <a href="{{ $entry['downloadHref'] }}" aria-label="Download {{ $entry['title'] }} (.ics)" title="Download .ics" class="cc-schedule-action">
                    {{ $icons['download'] }}<span class="sm:hidden">Download</span>
                </a>
            </div>
            <button type="button" x-on:click="toggleDetails('{{ $entry['reference'] }}')" data-schedule-toggle
                aria-expanded="false" x-bind:aria-expanded="(details.open === '{{ $entry['reference'] }}').toString()" aria-controls="details-{{ $entry['id'] }}" aria-label="Details for {{ $entry['title'] }}" title="Details"
                class="cc-schedule-action aria-expanded:[&>svg]:rotate-180">
                {{ $icons['details'] }}
            </button>
        </div>
    </div>
    <div id="details-{{ $entry['id'] }}" x-cloak x-show="details.open === '{{ $entry['reference'] }}'" class="flex min-w-0 flex-col gap-1 pb-3 text-xs text-[#4A5568] dark:text-slate-400">
        <p class="text-sm">{{ implode(' · ', $entry['facts']) }}</p>
        @if ($entry['baseline'])<p class="text-sm">{{ $entry['baseline'] }}</p>@endif
        @if ($entry['corrected'] !== [])
            <p class="flex flex-wrap gap-x-3" data-corrected-fields>
                @foreach ($entry['corrected'] as $note)
                    <span class="inline-flex items-center gap-1">{{ $icons['corrected'] }}{{ $note }}</span>
                @endforeach
            </p>
        @endif
        @if ($entry['links'] !== [])
            <p class="flex flex-wrap gap-3">
                @foreach ($entry['links'] as $link)
                    <a href="{{ $link['href'] }}" wire:navigate class="font-semibold text-[#1B365D] underline decoration-[#C5A059] underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">{{ $link['label'] }}</a>
                @endforeach
            </p>
        @endif
        @if ($entry['history'] !== [])
            <details data-correction-history>
                <summary class="w-fit cursor-pointer rounded focus-visible:ring-2 focus-visible:ring-[#C5A059]">History · {{ count($entry['history']) }}</summary>
                <ol class="mt-1 flex flex-col gap-1 border-l border-[#1B365D]/15 pl-3 dark:border-slate-700">
                    @foreach ($entry['history'] as $item)
                        <li><span class="font-mono">{{ $item['when'] }}</span> · {{ $item['summary'] }}@if ($item['reason']) · “{{ $item['reason'] }}”@endif</li>
                    @endforeach
                </ol>
            </details>
        @endif
        <div wire:ignore>
            <p role="status" x-text="detailsStatus('{{ $entry['reference'] }}')" class="dark:text-slate-300"></p>
            <div x-html="details.cards['{{ $entry['reference'] }}'] ?? ''"></div>
        </div>
        @if ($entry['filter'] === 'scheduled')
            <div>
                <button type="button" aria-expanded="{{ $checking === $entry['reference'] ? 'true' : 'false' }}"
                    wire:click="{{ $checking === $entry['reference'] ? 'closeCheck' : "checkSchedule('".$entry['reference']."')" }}"
                    wire:loading.attr="disabled" wire:target="checkSchedule('{{ $entry['reference'] }}')"
                    class="cc-schedule-check">
                    {{ $checking === $entry['reference'] ? 'Close duty and rest checks' : 'Check duty and rest' }}
                    <span class="sr-only">{{ $entry['title'] }}</span>
                </button>
                <span wire:loading wire:target="checkSchedule('{{ $entry['reference'] }}')" role="status" class="ml-2 dark:text-slate-300">Checking duty and rest…</span>
                @if ($checking === $entry['reference'])
                    @include('schedule.compliance')
                @endif
            </div>
        @endif
    </div>
    @if ($editing === $entry['reference'])
        <form wire:submit="saveCorrection" class="mb-3 mt-1 flex flex-col gap-3 border-t border-[#1B365D]/10 pt-3 dark:border-slate-700" aria-label="Correct {{ $entry['title'] }}" data-correction-form>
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
