@props(['current'])

@php($tabs = array_filter([
    'flight-time' => auth()->user()?->canUsePilotLogbook() ? ['label' => 'Flight time', 'href' => route('reports.flight-time')] : null,
    'delays' => auth()->user()?->canUseFlightRelease() ? ['label' => 'Delay history', 'href' => route('flight-delays.index')] : null,
    'pay-audit' => auth()->user()?->canUsePayAudit() ? ['label' => 'Pay audit', 'href' => route('audits.pay')] : null,
]))

@if (count($tabs) > 1)
    <nav aria-label="Reports" data-report-tabs {{ $attributes->merge(['class' => 'flex gap-1 print:hidden border-b border-[#1B365D]/15 dark:border-slate-700']) }}>
        @foreach ($tabs as $key => $tab)
            <a href="{{ $tab['href'] }}" wire:navigate data-report-tab="{{ $key }}" aria-current="{{ $key === $current ? 'page' : 'false' }}"
                @class([
                    '-mb-px flex min-h-11 items-center border-b-2 px-3 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059]',
                    'border-[#C5A059] text-[#1B365D] dark:text-slate-100' => $key === $current,
                    'border-transparent text-[#4A5568] hover:text-[#1B365D] dark:text-slate-400 dark:hover:text-slate-100' => $key !== $current,
                ])>{{ $tab['label'] }}</a>
        @endforeach
    </nav>
@endif
