@props(['findings'])

<ul class="mb-2 space-y-1">
    @foreach ($findings as $finding)
        <li class="flex items-start gap-2 text-sm">
            <x-dynamic-component :component="$finding['icon']" aria-hidden="true" @class([
                'mt-0.5 h-4 w-4 shrink-0',
                'text-rose-700 dark:text-rose-400' => $finding['isWarning'],
                'text-amber-700 dark:text-amber-400' => ! $finding['isWarning'],
            ]) />
            <a href="#{{ $finding['id'] }}" x-data
                x-on:click="document.getElementById('{{ $finding['id'] }}').open = true"
                @class([
                    'rounded-sm underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059]',
                    'text-rose-700 dark:text-rose-300' => $finding['isWarning'],
                    'text-amber-800 dark:text-amber-300' => ! $finding['isWarning'],
                ])><span class="font-semibold">{{ $finding['title'] }}:</span> {{ $finding['summary'] }}</a>
        </li>
    @endforeach
</ul>
