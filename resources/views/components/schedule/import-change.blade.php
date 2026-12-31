@props(['row'])

<li {{ $attributes->class('rounded-lg border border-[#1B365D]/15 bg-white p-3 dark:border-slate-700 dark:bg-slate-900') }}>
    <p class="font-mono text-sm font-semibold text-[#1B365D] dark:text-slate-100">{{ $row['label'] }}</p>
    @if ($row['files'] !== [])
        <p class="wrap-anywhere text-xs text-[#4A5568] dark:text-slate-400">{{ implode(', ', $row['files']) }}</p>
    @endif
    @if ($row['times'] !== [])
        <dl class="mt-2 flex flex-col gap-2 text-xs">
            @foreach ($row['times'] as $time)
                <div class="grid gap-x-3 sm:grid-cols-[5rem_1fr]">
                    <dt class="font-semibold text-[#4A5568] dark:text-slate-300">{{ $time['label'] }}</dt>
                    <dd class="flex flex-wrap items-baseline gap-x-2 font-mono text-[#0B0E14] dark:text-slate-100">
                        <span class="text-[#4A5568] dark:text-slate-400"><span class="sr-only">Before: </span>{{ $time['before'] }}</span>
                        <span aria-hidden="true">→</span>
                        <span class="font-semibold"><span class="sr-only">After: </span>{{ $time['after'] }}</span>
                        @if ($time['shift'])
                            <span class="rounded bg-amber-100 px-1.5 py-0.5 font-sans font-semibold text-amber-900 dark:bg-amber-900/50 dark:text-amber-200">{{ $time['shift'] }}</span>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    @endif
    @if ($row['changes'] !== [])
        <ul class="mt-2 list-inside list-disc font-mono text-xs text-[#4A5568] dark:text-slate-300">
            @foreach ($row['changes'] as $change)<li>{{ $change }}</li>@endforeach
        </ul>
    @endif
</li>
