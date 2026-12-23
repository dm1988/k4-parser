@props(['message'])

<p {{ $attributes->merge(['class' => 'flex items-start gap-2 text-xs leading-5 text-[#4A5568] dark:text-slate-400']) }}>
    <x-heroicon-o-information-circle class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
    <span>{{ $message }}</span>
</p>
