@props(['record', 'status' => null])

<span class="block font-mono text-xs text-[#0B0E14] dark:text-slate-200">
    <span class="font-semibold">{{ $record['title'] }}</span>
    @if ($record['code'])<span class="ml-1 rounded bg-[#1B365D]/10 px-1.5 py-0.5 dark:bg-slate-700">Code {{ $record['code'] }}</span>@endif
    <span class="block">{{ $record['times'] }}@if ($record['overnight']) <span class="font-sans font-semibold text-amber-800 dark:text-amber-300">{{ $record['overnight'] }}</span>@endif</span>
    <span class="block wrap-anywhere font-sans text-[#4A5568] dark:text-slate-400">{{ $record['source'] }}@if ($status) · {{ $status }}@endif</span>
</span>
