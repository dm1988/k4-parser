@props([
    'availability',
    'label' => null,
    'compact' => false,
    'dot' => false,
    'showAvailable' => false,
    'tone' => null,
    'wrap' => false,
])

@if ($availability !== \App\Enums\FlightPlanTaskAvailability::Available || $showAvailable || $tone !== null)
    <span
        @if ($dot)
            role="img"
            aria-label="{{ $label ?? $availability->label() }}"
        @endif
        {{ $attributes->class([
            'inline-flex items-center',
            'shrink-0 rounded-full' => ! $wrap,
            'min-w-0 rounded-xl text-right leading-4 text-balance' => $wrap,
            'h-2.5 w-2.5 ring-1 ring-inset ring-black/10 dark:ring-white/10' => $dot,
            'font-bold uppercase tracking-[0.12em]' => ! $dot,
            'px-2 py-1 text-xs' => ! $dot && $compact,
            'px-2.5 py-1 text-xs' => ! $dot && ! $compact,
            ($tone ?? $availability->tone())->dotColor() => $dot,
            ($tone ?? $availability->tone())->badgeColor() => ! $dot,
        ]) }}
    >
        @unless ($dot)
            {{ $label ?? $availability->label() }}
        @endunless
    </span>
@endif
