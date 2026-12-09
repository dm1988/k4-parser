@props(['report', 'live' => false, 'categories' => true])

@php
    $status = $report->resultStatus;
    $muted = 'text-[#4A5568] dark:text-slate-400';
    $groups = [
        'missing' => ['title' => 'Missing information you can supply', 'empty' => 'Nothing is waiting on an input.', 'hint' => $live ? 'Supply it in Audit preparation; each task links to where.' : 'Generate a new audit to use information added since.'],
        'conditional' => ['title' => 'Conditional results', 'empty' => 'No result rests on an assumption.', 'hint' => 'Known values that change if the stated assumption is not true.'],
        'calculated' => ['title' => 'Calculated results', 'empty' => 'No value is calculated yet.', 'hint' => 'Credit and block values, not gross pay.'],
        'notCalculated' => ['title' => 'Not calculated by this version', 'empty' => null, 'hint' => 'Compare these with Rainmaker yourself.'],
    ];
@endphp

@if ($status)
    <div class="flex flex-col gap-3" data-pay-audit-results>
        <div class="grid gap-3 text-sm md:grid-cols-2">
            @foreach ($groups as $key => $group)
                <section aria-labelledby="pay-audit-results-{{ $key }}" class="rounded-lg border border-[#1B365D]/10 bg-white p-3 dark:border-slate-700 dark:bg-slate-900" data-pay-audit-results-group="{{ $key }}">
                    <h3 id="pay-audit-results-{{ $key }}" class="font-semibold text-[#1B365D] dark:text-slate-100">{{ $group['title'] }} <span class="font-normal {{ $muted }}">· {{ count($status[$key]) }}</span></h3>
                    <p class="text-xs {{ $muted }}">{{ $group['hint'] }}</p>
                    <ul class="mt-2 flex flex-col gap-1.5">
                        @forelse ($status[$key] as $line)
                            <li wire:key="pay-audit-result-{{ $key }}-{{ $line['key'] }}" data-pay-audit-result="{{ $line['key'] }}">
                                <span class="font-semibold text-[#0B0E14] dark:text-slate-100">{{ $line['label'] }}</span>
                                @if ($line['cell'] && $line['cell']['state'] === 'known')
                                    <span class="font-mono"><x-pay-audit.cell :cell="$line['cell']" inline /></span>
                                @elseif ($line['cell'] && $line['cell']['partial'])
                                    <span class="text-xs text-amber-900 dark:text-amber-200">Known part only:</span> <span class="font-mono"><x-pay-audit.cell :cell="$line['cell']" inline /></span>
                                @elseif ($key === 'missing')
                                    <span class="text-xs text-amber-900 dark:text-amber-200">No known part</span>
                                @endif
                                @if ($line['note'])
                                    <span class="block text-xs {{ $muted }}">{{ $line['note'] }}</span>
                                @endif
                            </li>
                        @empty
                            @if ($group['empty'])
                                <li class="{{ $muted }}">{{ $group['empty'] }}</li>
                            @endif
                        @endforelse
                    </ul>
                    @if ($key === 'calculated')
                        <dl class="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-2 gap-y-0.5 text-xs {{ $muted }}">
                            @if ($status['zero'] !== [])
                                <dt class="font-semibold">Known zero</dt><dd data-pay-audit-results-zero>{{ implode(', ', $status['zero']) }}</dd>
                            @endif
                            @if ($status['unknown'] !== [])
                                <dt class="font-semibold">Unknown</dt><dd data-pay-audit-results-unknown>{{ implode(', ', $status['unknown']) }}</dd>
                            @endif
                            @if ($status['notApplicable'] !== [])
                                <dt class="font-semibold">Not applicable</dt><dd data-pay-audit-results-not-applicable>{{ implode(', ', $status['notApplicable']) }}</dd>
                            @endif
                        </dl>
                    @endif
                </section>
            @endforeach
        </div>

        @if ($categories && $report->categories !== [])
            <details class="rounded-lg border border-[#1B365D]/10 bg-white p-3 text-xs dark:border-slate-700 dark:bg-slate-900" data-pay-audit-categories>
                <summary class="cursor-pointer rounded font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">How each pay category is handled · {{ count($report->categories) }}</summary>
                <ul class="mt-2 flex flex-col gap-2">
                    @foreach ($report->categories as $category)
                        <li data-pay-audit-category="{{ $category['key'] }}">
                            <span class="font-semibold text-[#0B0E14] dark:text-slate-100">{{ $category['label'] }}</span>
                            <span class="ms-1 inline-flex rounded-full bg-[#1B365D]/5 px-2 py-0.5 font-semibold text-[#1B365D] dark:bg-slate-800 dark:text-slate-200" data-pay-audit-category-status>{{ $category['status'] }}</span>
                            <span class="block {{ $muted }}">{{ $category['note'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
@endif
