@props(['field', 'label', 'hint' => null, 'rows' => 3, 'singleLine' => false])

<div {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-1']) }} wire:key="delay-field-{{ $field }}">
    <label for="delay-{{ $field }}" class="text-sm font-semibold text-[#1B365D] dark:text-slate-200">{{ $label }}</label>
    @if ($hint)
        <p id="delay-{{ $field }}-hint" class="text-xs text-[#4A5568] dark:text-slate-400">{{ $hint }}</p>
    @endif
    @if ($singleLine)
        <input id="delay-{{ $field }}" type="text" data-delay-input="{{ $field }}" wire:model.live.debounce.500ms="inputs.{{ $field }}" maxlength="160" autocomplete="off" aria-describedby="{{ $hint ? 'delay-'.$field.'-hint ' : '' }}delay-{{ $field }}-error" class="h-11 w-full rounded-lg border-slate-300 bg-white text-sm text-[#0B0E14] focus:border-[#C5A059] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100" />
    @else
        <textarea id="delay-{{ $field }}" data-delay-input="{{ $field }}" wire:model.live.debounce.500ms="inputs.{{ $field }}" rows="{{ $rows }}" maxlength="10000" aria-describedby="{{ $hint ? 'delay-'.$field.'-hint ' : '' }}delay-{{ $field }}-error" class="w-full rounded-lg border-slate-300 bg-white text-sm text-[#0B0E14] focus:border-[#C5A059] focus:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100"></textarea>
    @endif
    <p id="delay-{{ $field }}-error" class="text-sm text-red-700 dark:text-red-300" role="status">@error('inputs.'.$field) {{ $message }} @enderror</p>
</div>
