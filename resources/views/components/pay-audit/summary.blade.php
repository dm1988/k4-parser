@props(['table'])

<section aria-labelledby="pay-audit-summary-heading" class="flex flex-col gap-2" data-pay-audit-summary>
    <h2 id="pay-audit-summary-heading" class="text-sm font-semibold text-[#1B365D] dark:text-slate-100">Period summary</h2>
    <div class="grid gap-3 md:grid-cols-2 print:grid-cols-2">
        @foreach ($table->summaryGroups as $group)
            @if ($group['deferred'])
                <details class="rounded-xl border border-[#1B365D]/15 bg-white p-3 text-xs dark:border-slate-700 dark:bg-slate-900" data-pay-audit-summary-group="{{ $group['key'] }}">
                    <summary class="cursor-pointer rounded font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">{{ $group['label'] }} · reference only</summary>
                    <p class="mt-2 text-[#4A5568] dark:text-slate-300">{{ $group['note'] }}</p>
                    <ul class="mt-1 font-mono">
                        @foreach ($group['items'] as $item)
                            <li><abbr title="{{ $item['description'] }}" class="no-underline">{{ $item['code'] }}</abbr> <span class="font-sans text-[#4A5568] dark:text-slate-400">{{ $item['label'] }}</span></li>
                        @endforeach
                    </ul>
                </details>
            @else
                <article class="rounded-xl border border-[#1B365D]/15 bg-white p-3 text-xs dark:border-slate-700 dark:bg-slate-900" data-pay-audit-summary-group="{{ $group['key'] }}">
                    <h3 class="font-semibold text-[#1B365D] dark:text-slate-100">{{ $group['label'] }}</h3>
                    @if ($group['perMonth'] && $group['key'] === 'bid')
                        <ul class="mt-1 flex flex-col gap-0.5 text-[#4A5568] dark:text-slate-300">
                            @foreach ($table->months as $month)
                                <li data-pay-audit-month="{{ $month['label'] }}"><span class="font-semibold text-[#0B0E14] dark:text-slate-100">{{ $month['label'] }}</span> ({{ $month['range'] }}): {{ $month['line'] !== null ? 'line '.$month['line'] : $month['awardReason'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <table class="mt-1 w-full">
                        @if ($group['perMonth'] && count($table->months) > 1)
                            <thead class="text-[#4A5568] dark:text-slate-400">
                                <tr>
                                    <td colspan="2"></td>
                                    @foreach ($table->months as $month)
                                        <th scope="col" class="py-1 ps-2 text-end font-semibold">{{ $month['label'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                        @endif
                        <tbody>
                            @foreach ($group['items'] as $item)
                                <tr class="border-b border-[#1B365D]/10 last:border-0 dark:border-slate-800" data-pay-audit-summary-item="{{ $item['code'] }}">
                                    <th scope="row" class="py-1 pe-2 text-start font-mono font-semibold"><abbr title="{{ $item['description'] }}" class="no-underline">{{ $item['code'] }}</abbr></th>
                                    <td class="py-1 pe-2 text-[#4A5568] dark:text-slate-400">{{ $item['label'] }}</td>
                                    @foreach ($item['cells'] as $key => $cell)
                                        <td class="py-1 ps-2 text-end font-mono tabular-nums" title="{{ $cell['condition'] ?? $cell['reason'] }}" data-pay-audit-summary-cell="{{ $key }}">
                                            @if ($cell['state'] === 'unsupported')
                                                <span class="text-slate-400 dark:text-slate-500" aria-hidden="true">n/c</span><span class="sr-only">Not calculated{{ $cell['reason'] ? ': '.$cell['reason'] : '' }}</span>
                                            @elseif ($cell['state'] === 'not_applicable')
                                                <span class="text-slate-400 dark:text-slate-500" aria-hidden="true">n/a</span><span class="sr-only">Not applicable{{ $cell['reason'] ? ': '.$cell['reason'] : '' }}</span>
                                            @else
                                                <x-pay-audit.cell :cell="$cell" inline />
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="mt-1 text-[#4A5568] dark:text-slate-400">{{ $group['note'] }}</p>
                </article>
            @endif
        @endforeach
    </div>
</section>

<details id="pay-audit-legend" class="rounded-xl border border-[#1B365D]/15 bg-white p-3 text-xs dark:border-slate-700 dark:bg-slate-900 print:hidden" data-pay-audit-legend>
    <summary class="cursor-pointer rounded font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">Legend: columns, sources and blank cells</summary>
    <div class="mt-2 flex flex-col gap-3">
        <dl class="grid gap-x-3 gap-y-1 sm:grid-cols-[auto_minmax(0,1fr)]">
            <dt class="font-semibold">Blank</dt><dd class="text-[#4A5568] dark:text-slate-300">Unknown or not calculated. Never a zero. Screen readers and the day details give the reason.</dd>
            <dt class="font-semibold text-amber-700 dark:text-amber-300">?</dt><dd class="text-[#4A5568] dark:text-slate-300">Incomplete: inputs are missing or part is not calculated. A number beside it is only the known part.</dd>
            <dt class="font-semibold">†</dt><dd class="text-[#4A5568] dark:text-slate-300">Known, but depends on a fact not recorded yet, such as the day not being a day off. Hover or focus the day for the condition.</dd>
            <dt class="font-semibold">n/c</dt><dd class="text-[#4A5568] dark:text-slate-300">Not calculated in this version.</dd>
            <dt class="font-semibold">n/a</dt><dd class="text-[#4A5568] dark:text-slate-300">Does not apply, such as a Bid Line value on a Reserve Line.</dd>
            <dt class="font-semibold">Src</dt><dd class="text-[#4A5568] dark:text-slate-300">Logbook (confirmed entry), Schedule (saved schedule only) or Mixed. These are this app's sources, not Rainmaker's S/M/A codes.</dd>
            <dt class="font-semibold">Live / Guide / App</dt><dd class="text-[#4A5568] dark:text-slate-300">Live: seen in the inspected Rainmaker report. Guide: from the supplied guide only. App: this audit's own evidence column.</dd>
        </dl>
        <table class="w-full">
            <thead class="text-[#4A5568] dark:text-slate-400">
                <tr><th scope="col" class="py-1 pe-2 text-start">Code</th><th scope="col" class="py-1 pe-2 text-start">Meaning</th><th scope="col" class="py-1 pe-2 text-start">Unit</th><th scope="col" class="py-1 text-start">Status</th></tr>
            </thead>
            <tbody>
                @foreach ($table->columns as $column)
                    <tr class="border-t border-[#1B365D]/10 align-top dark:border-slate-800">
                        <th scope="row" class="py-1 pe-2 text-start font-mono">{{ $column['label'] }}<span class="block font-sans font-normal text-[#4A5568] dark:text-slate-400">{{ $column['evidence'] }}</span></th>
                        <td class="py-1 pe-2">{{ $column['description'] }}</td>
                        <td class="py-1 pe-2">{{ $column['unit'] }}</td>
                        <td class="py-1">{{ $column['supported'] ? 'Calculated. '.$column['note'] : $column['note'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div>
            <p class="font-semibold">Documented codes not shown</p>
            <ul class="mt-1 flex flex-col gap-0.5">
                @foreach ($table->unsupportedMappings as $mapping)
                    <li><span class="font-mono font-semibold">{{ $mapping['code'] }}</span> · {{ $mapping['label'] }} ({{ $mapping['evidence'] }}). {{ $mapping['note'] }}</li>
                @endforeach
            </ul>
        </div>
    </div>
</details>
