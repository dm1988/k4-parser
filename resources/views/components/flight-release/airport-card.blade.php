@props([
    'label',
    'code',
    'copyTarget',
    'copyLabel',
    'copyStatus',
    'copyable' => true,
    'muted' => false,
])

<div @class([
    'flex h-full flex-col px-3 py-3',
    'bg-amber-50/40 dark:bg-amber-400/5' => $muted,
])>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0 flex-1">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#4A5568] dark:text-slate-400">{{ $label }}</p>
            <p id="{{ $copyTarget }}" class="mt-1 font-mono text-base font-semibold text-[#0B0E14] dark:text-slate-100 sm:text-lg">{{ $code }}</p>
        </div>

        @if ($copyable)
            <x-flight-release.copy-button
                :target="$copyTarget"
                :label="$copyLabel"
                :status="$copyStatus"
                compact
            />
        @endif
    </div>

    <p
        id="{{ $copyStatus }}"
        role="status"
        aria-live="polite"
        class="mt-2 min-h-4 text-xs text-[#4A5568] opacity-0 transition-opacity duration-300 dark:text-slate-400"
    ></p>
</div>
