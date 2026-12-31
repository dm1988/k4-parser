<div>
    @if ($entries !== [])
        <section aria-labelledby="roster-queue-heading" data-roster-queue class="rounded-xl border border-[#1B365D]/15 bg-white p-4 text-sm dark:border-slate-700 dark:bg-slate-900">
            <h2 id="roster-queue-heading" class="font-semibold text-[#0B0E14] dark:text-slate-100">Your roster files</h2>
            <p class="mt-1 text-xs text-[#4A5568] dark:text-slate-400">Each file has its own review and receipt. Later files are compared with your schedule as it is when you open them.</p>
            <ol class="mt-2 divide-y divide-slate-200 dark:divide-slate-700">
                @foreach ($entries as $entry)
                    @php($isCurrent = in_array($current, [$entry['parse_key'], $entry['receipt']], true))
                    <li wire:key="roster-{{ $entry['parse_key'] ?? $loop->index }}" @if ($isCurrent) aria-current="true" @endif class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                        <span @class(['min-w-0 flex-1 wrap-anywhere text-[#0B0E14] dark:text-slate-200', 'font-semibold' => $isCurrent])>{{ $entry['filename'] }}</span>
                        @if ($entry['error'])
                            <span class="w-full text-xs text-red-700 dark:text-red-400">Not imported. {{ $entry['error'] }}</span>
                        @elseif ($entry['receipt'])
                            <span class="text-xs text-[#4A5568] dark:text-slate-400">Saved</span>
                            <a href="{{ route('schedule.imports.receipt', ['import' => $entry['receipt']]) }}" class="inline-flex min-h-9 items-center font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">Receipt<span class="sr-only"> for {{ $entry['filename'] }}</span></a>
                        @elseif ($isCurrent)
                            <span class="text-xs font-semibold text-[#1B365D] dark:text-slate-200">Reviewing now</span>
                        @else
                            <span class="text-xs text-[#4A5568] dark:text-slate-400">Waiting</span>
                            <a href="{{ route('schedule.imports.roster', ['parseKey' => $entry['parse_key']]) }}" class="inline-flex min-h-9 items-center font-semibold text-[#1B365D] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">Review<span class="sr-only"> {{ $entry['filename'] }}</span></a>
                            <button type="button" wire:click="remove('{{ $entry['parse_key'] }}')" wire:loading.attr="disabled" class="inline-flex min-h-9 items-center text-[#4A5568] underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-300">Remove<span class="sr-only"> {{ $entry['filename'] }} from the queue</span></button>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
