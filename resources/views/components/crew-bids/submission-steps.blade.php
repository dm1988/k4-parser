@props(['current', 'title'])
<div class="space-y-3">
    <ol class="grid grid-cols-2 gap-2" aria-label="Submission progress">
        @foreach (['Preview', 'Confirm & submit'] as $index => $step)
            <li @if ($index + 1 === $current) aria-current="step" @endif class="space-y-1.5">
                <span @class(['block h-1.5 rounded-full', 'bg-[#C5A059]' => $index + 1 <= $current, 'bg-slate-200 dark:bg-slate-700' => $index + 1 > $current])></span>
                <span @class(['block text-xs font-semibold', 'text-slate-900 dark:text-slate-100' => $index + 1 === $current, 'text-slate-500 dark:text-slate-400' => $index + 1 !== $current])>{{ $index + 1 }}. {{ $step }}</span>
            </li>
        @endforeach
    </ol>
    <h2 class="text-lg font-semibold">Step {{ $current }} of 2 · {{ $title }}</h2>
</div>
