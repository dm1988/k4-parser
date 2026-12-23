@props(['field', 'label', 'defaultDate'])

<div class="flex min-w-0 flex-col gap-1" wire:key="delay-field-{{ $field }}" x-data="delayTimestamp(@js($field), @js($defaultDate))">
    <label for="delay-{{ $field }}" class="text-sm font-semibold text-[#1B365D] dark:text-slate-200">{{ $label }} (UTC)</label>
    <div class="flex items-center gap-2">
        <input id="delay-{{ $field }}-date" type="date" x-model="date" x-on:change="push()" aria-label="{{ $label }} date (UTC)" class="h-11 w-40 min-w-0 shrink rounded-lg border-slate-300 bg-white font-mono text-sm text-[#0B0E14] focus:border-[#C5A059] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:[color-scheme:dark]" />
        <input id="delay-{{ $field }}" type="text" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="HHMM" x-model="time" x-on:input.debounce.500ms="push()" :aria-invalid="(error() !== '').toString()" aria-describedby="delay-{{ $field }}-error" class="h-11 w-24 min-w-0 rounded-lg border-slate-300 bg-white font-mono text-sm text-[#0B0E14] focus:border-[#C5A059] focus:ring-[#C5A059] aria-invalid:border-red-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:aria-invalid:border-red-400" />
        <button type="button" wire:click="setNow('{{ $field }}')" wire:loading.attr="disabled" aria-label="Set {{ strtolower($label) }} to now in UTC" class="h-11 rounded-lg border border-[#1B365D]/20 px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-50 dark:border-slate-500 dark:text-slate-100">Now</button>
    </div>
    <input type="hidden" data-delay-input="{{ $field }}" :value="value() ?? ''" :data-incomplete="(value() === null).toString()" />
    <p id="delay-{{ $field }}-error" class="text-sm text-red-700 dark:text-red-300" role="status"><span x-text="error()"></span>@error('inputs.'.$field) <span x-show="error() === ''">{{ $message }}</span> @enderror</p>
</div>
