@props(['segments', 'earlier' => false])

@php
    $emphasisClasses = [
        \App\Services\FlightPlan\TafTimeMatcher::PRIMARY => 'rounded-sm border-l-4 border-[#C5A059] bg-[#C5A059]/25 px-1 box-decoration-clone dark:bg-[#C5A059]/35 dark:text-white',
        \App\Services\FlightPlan\TafTimeMatcher::ALSO_APPLIES => 'rounded-sm border-l-4 border-dashed border-[#C5A059] bg-[#C5A059]/15 px-1 box-decoration-clone',
        \App\Services\FlightPlan\TafTimeMatcher::SUPERSEDED_OPENING => 'rounded-sm border-l-2 border-[#1B365D]/40 bg-[#1B365D]/[0.06] px-1 box-decoration-clone dark:border-slate-500 dark:bg-slate-700/40',
    ];
@endphp

<pre @class([
    'min-w-0 whitespace-pre-wrap break-words rounded-lg p-3 font-mono text-xs leading-6',
    'bg-[#F8F9FA] text-[#0B0E14] dark:bg-slate-800 dark:text-slate-100' => ! $earlier,
    'border border-dashed border-[#1B365D]/15 text-[#4A5568] dark:border-slate-700 dark:text-slate-300' => $earlier,
])>@foreach ($segments as $segment)@if ($segment['emphasis'] !== null)<span class="{{ $emphasisClasses[$segment['emphasis']] }}" data-taf-emphasis="{{ $segment['emphasis'] }}"><span class="sr-only">{{ $segment['label'] }}</span>{{ $segment['text'] }}</span>@else{{ $segment['text'] }}@endif{{-- --}}@endforeach</pre>
