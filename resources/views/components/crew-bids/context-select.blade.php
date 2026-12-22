@props(['id', 'fleet', 'groups'])

<a href="{{ route('profile.edit') }}#k4-bids-preferences" aria-label="B{{ $fleet }} fleet. Change in bid preferences" title="Change fleet in bid preferences" class="inline-flex min-h-11 shrink-0 items-center rounded-s-full border-e border-slate-200 ps-4 pe-3 font-mono text-xs font-semibold text-[#1B365D] hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800 sm:text-sm">B{{ $fleet }}</a>
<label class="sr-only" for="{{ $id }}">Bid package or awards</label>
<select id="{{ $id }}" wire:model="contextPackage" wire:change="changeContext" wire:loading.attr="disabled" wire:target="changeContext" {{ $attributes->class('min-h-11 min-w-0 max-w-full flex-1 rounded-e-full border-0 bg-transparent font-mono text-xs text-slate-900 focus-visible:ring-2 focus-visible:ring-amber-500 dark:bg-slate-900 dark:text-slate-100 sm:text-sm') }}>
    @foreach ($groups as $label => $options)
        <optgroup label="{{ $label }}">
            @foreach ($options as $value => $option)<option value="{{ $value }}">{{ $option }}</option>@endforeach
        </optgroup>
    @endforeach
</select>
