@props(['count'])
{{-- Shown wherever logbook totals are used while likely duplicates are unresolved. --}}
@if ($count > 0)
    <p role="status" data-duplicates-notice="{{ $count }}" {{ $attributes->class('flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#C5A059]/60 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-100') }}>
        <span>{{ $count }} possible duplicate {{ \Illuminate\Support\Str::plural('pair', $count) }} in these dates. Until you review {{ $count === 1 ? 'it' : 'them' }}, one flight may be counted twice.</span>
        <a href="{{ route('logbook.index') }}#possible-duplicates" wire:navigate class="rounded font-semibold underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059]">Review duplicates</a>
    </p>
@endif
