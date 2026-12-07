@props(['table', 'live' => false])

@php
    $parents = collect($table->tableColumns)->where('isParent', true)->pluck('code')->all();
    $colspan = 4 + count($table->tableColumns);
    $th = 'border-b border-[#1B365D]/15 px-2 py-2 text-start align-bottom font-semibold dark:border-slate-700';
    $stickyDay = 'sticky left-0 z-[1] bg-white dark:bg-slate-900';
@endphp

<section aria-labelledby="pay-audit-table-heading" class="flex flex-col gap-2" data-pay-audit-table
    x-data="{
        unit: 'hhmm',
        open: @js(array_fill_keys($parents, false)),
        printDetails: false,
        print(withDetails) { this.printDetails = withDetails; this.$nextTick(() => { window.print(); this.printDetails = false; }); },
    }">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="pay-audit-table-heading" class="text-sm font-semibold text-[#1B365D] dark:text-slate-100">Daily table</h2>
            <p class="text-xs text-[#4A5568] dark:text-slate-400">Every date in the selection, UTC. Grey columns are not calculated yet; <a href="#pay-audit-legend" class="underline underline-offset-2">see the legend</a>.@if ($table->hiddenColumns !== []) <span data-pay-audit-hidden-columns>Hidden because every day is 0 or blank: <span class="font-mono">{{ implode(', ', $table->hiddenColumns) }}</span>.</span>@endif</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 print:hidden">
            <div role="group" aria-label="Duration format" class="inline-flex rounded-lg border border-[#1B365D]/25 p-0.5 text-xs font-semibold dark:border-slate-600">
                <button type="button" x-on:click="unit = 'hhmm'" x-bind:aria-pressed="(unit === 'hhmm').toString()" aria-pressed="true" x-bind:class="unit === 'hhmm' ? 'bg-[#1B365D] text-white' : 'text-[#1B365D] dark:text-slate-200'" class="min-h-8 rounded-md px-2.5 focus-visible:ring-2 focus-visible:ring-[#C5A059]">H:MM</button>
                <button type="button" x-on:click="unit = 'decimal'" x-bind:aria-pressed="(unit === 'decimal').toString()" aria-pressed="false" x-bind:class="unit === 'decimal' ? 'bg-[#1B365D] text-white' : 'text-[#1B365D] dark:text-slate-200'" class="min-h-8 rounded-md px-2.5 focus-visible:ring-2 focus-visible:ring-[#C5A059]">Decimal</button>
            </div>
            <button type="button" x-on:click="print(false)" class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-[#1B365D]/25 px-2.5 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-100" data-pay-audit-print>
                <x-heroicon-o-printer class="h-4 w-4" aria-hidden="true" />Print
            </button>
            <button type="button" x-on:click="print(true)" class="inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 px-2.5 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-100">Print with all details</button>
        </div>
    </div>

    <div class="max-h-[75vh] overflow-auto rounded-xl border border-[#1B365D]/15 bg-white focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-700 dark:bg-slate-900 print:max-h-none print:overflow-visible print:border-0" tabindex="0" role="region" aria-label="Daily table. Scrolls in both directions.">
        <table class="min-w-full border-separate border-spacing-0 font-mono text-xs tabular-nums text-[#0B0E14] dark:text-slate-200">
            <thead class="sticky top-0 z-[2] bg-[#F8F9FA] dark:bg-slate-800 print:static">
                <tr>
                    <th scope="col" class="{{ $th }} {{ $stickyDay }} !bg-[#F8F9FA] dark:!bg-slate-800">Day</th>
                    <th scope="col" class="{{ $th }}">Src</th>
                    <th scope="col" class="{{ $th }} min-w-48">Details</th>
                    <th scope="col" class="{{ $th }}">EQP</th>
                    @foreach ($table->tableColumns as $column)
                        <th scope="col" @if ($column['parent']) x-show="open['{{ $column['parent'] }}']" x-cloak @endif data-pay-audit-column="{{ $column['code'] }}"
                            @class([$th, 'text-end', 'text-slate-400 dark:text-slate-500' => ! $column['supported'], 'border-l border-l-[#1B365D]/10' => $column['parent'] === null])>
                            <span class="inline-flex items-center gap-1">
                                <abbr title="{{ $column['description'] }} {{ $column['note'] }}" class="no-underline">{{ $column['label'] }}</abbr>
                                @if ($column['isParent'])
                                    <button type="button" x-on:click="open['{{ $column['code'] }}'] = ! open['{{ $column['code'] }}']" x-bind:aria-expanded="open['{{ $column['code'] }}'].toString()" aria-expanded="false"
                                        class="rounded px-0.5 text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200 print:hidden" aria-label="Show {{ $column['code'] }} components: {{ implode(', ', $column['children']) }}">
                                        <span x-text="open['{{ $column['code'] }}'] ? '−' : '+'" aria-hidden="true">+</span>
                                    </button>
                                @endif
                            </span>
                        </th>
                    @endforeach
                </tr>
                <tr data-pay-audit-totals="top">
                    <th scope="row" colspan="4" class="{{ $th }} {{ $stickyDay }} !bg-[#F8F9FA] text-[#4A5568] dark:!bg-slate-800 dark:text-slate-400">Totals</th>
                    @foreach ($table->tableColumns as $column)
                        @php($total = $table->totals[$column['code']])
                        <td @if ($column['parent']) x-show="open['{{ $column['parent'] }}']" x-cloak @endif title="{{ $total['reason'] }}" data-pay-audit-total="{{ $column['code'] }}"
                            @class(['border-b border-[#1B365D]/15 px-2 py-1.5 text-end align-top font-semibold dark:border-slate-700', 'border-l border-l-[#1B365D]/10' => $column['parent'] === null])>
                            @if ($total['state'] === 'unsupported')
                                <span class="text-slate-400 dark:text-slate-500" aria-hidden="true">n/c</span><span class="sr-only">Not calculated: {{ $total['reason'] }}</span>
                            @else
                                <x-pay-audit.cell :cell="$total" stacked />
                                @if ($total['partial'])
                                    <span class="block text-[0.65rem] font-normal text-amber-800 dark:text-amber-300" aria-hidden="true">Known subtotal</span>
                                @endif
                            @endif
                        </td>
                    @endforeach
                </tr>
            </thead>

            @foreach ($table->days as $day)
                <tbody x-data="{ expanded: false }" wire:key="pay-audit-day-{{ $day['date'] }}" data-pay-audit-day="{{ $day['date'] }}" @class(['text-slate-400 dark:text-slate-500' => ! $day['completed']])>
                    <tr class="hover:bg-[#F8F9FA] dark:hover:bg-slate-800/60">
                        <th scope="row" class="{{ $stickyDay }} border-b border-[#1B365D]/10 px-2 py-1.5 text-start font-semibold dark:border-slate-800">
                            <button type="button" x-on:click="expanded = ! expanded" x-bind:aria-expanded="expanded.toString()" aria-expanded="false" aria-controls="pay-audit-day-detail-{{ $day['date'] }}"
                                class="inline-flex min-h-7 items-center gap-1 rounded focus-visible:ring-2 focus-visible:ring-[#C5A059] print:pointer-events-none">
                                <span x-text="expanded ? '▾' : '▸'" aria-hidden="true" class="text-[#4A5568] print:hidden">▸</span>
                                <time datetime="{{ $day['date'] }}"><span class="sr-only">{{ $day['fullDate'] }}</span><span aria-hidden="true">{{ $day['weekday'] }} {{ $day['dayNumber'] }}</span></time>
                            </button>
                            @if ($live && $day['completed'])
                                <button type="button" x-on:click="await $wire.startDayReview('day_status', @js($day['date'])); document.getElementById('pay-audit-day-question')?.focus()"
                                    wire:loading.attr="disabled" wire:target="startDayReview" data-day-statement-date="{{ $day['date'] }}"
                                    aria-label="Record day statement for {{ $day['fullDate'] }}" title="Record day statement"
                                    class="inline-flex min-h-8 min-w-8 items-center justify-center rounded text-[#1B365D] hover:bg-[#1B365D]/5 focus-visible:ring-2 focus-visible:ring-[#C5A059] disabled:opacity-60 dark:text-slate-200 dark:hover:bg-slate-800 print:hidden">
                                    <x-heroicon-o-pencil-square class="h-4 w-4" aria-hidden="true" />
                                </button>
                            @endif
                        </th>
                        <td class="border-b border-[#1B365D]/10 px-2 py-1.5 dark:border-slate-800" title="{{ $day['sourceTitle'] }}">
                            @if ($day['source'])
                                <span class="rounded bg-[#1B365D]/5 px-1.5 py-0.5 font-sans text-[0.7rem] font-semibold text-[#1B365D] dark:bg-slate-800 dark:text-slate-200">{{ $day['source'] }}</span>
                            @endif
                        </td>
                        <td class="max-w-72 truncate border-b border-[#1B365D]/10 px-2 py-1.5 dark:border-slate-800" title="{{ $day['details'] }}">
                            {{ $day['details'] ?? '' }}
                            @if ($day['review'] !== [])
                                <span class="ms-1 font-sans font-bold text-amber-700 dark:text-amber-300" aria-hidden="true">!</span><span class="sr-only">{{ count($day['review']) }} to review</span>
                            @endif
                        </td>
                        <td class="border-b border-[#1B365D]/10 px-2 py-1.5 dark:border-slate-800">{{ $day['equipment'] }}</td>
                        @foreach ($table->tableColumns as $column)
                            @php($cell = $day['cells'][$column['code']])
                            <td @if ($column['parent']) x-show="open['{{ $column['parent'] }}']" x-cloak @endif title="{{ $cell['reason'] }}" data-pay-audit-cell="{{ $column['code'] }}" data-state="{{ $cell['state'] }}"
                                @class(['border-b border-[#1B365D]/10 px-2 py-1.5 text-end dark:border-slate-800', 'bg-slate-50 dark:bg-slate-900/60' => ! $column['supported'], 'border-l border-l-[#1B365D]/10' => $column['parent'] === null])>
                                <x-pay-audit.cell :cell="$cell" />
                            </td>
                        @endforeach
                    </tr>
                    <tr id="pay-audit-day-detail-{{ $day['date'] }}" x-show="expanded || printDetails" x-cloak>
                        <td colspan="{{ $colspan }}" class="border-b border-[#1B365D]/15 bg-[#F8F9FA] p-0 dark:border-slate-700 dark:bg-slate-800/50">
                            <div class="sticky left-0 flex max-w-[min(64rem,calc(100vw-3rem))] flex-col gap-2 p-3 font-sans print:max-w-none">
                                <p class="text-xs font-semibold text-[#1B365D] dark:text-slate-100">{{ $day['fullDate'] }} (UTC)</p>
                                @foreach ($day['review'] as $item)
                                    <p class="text-xs text-amber-900 dark:text-amber-200">{{ $item }}</p>
                                @endforeach
                                @foreach ($table->tableColumns as $column)
                                    @php($cell = $day['cells'][$column['code']])
                                    @if ($column['supported'] && ! $column['isParent'] && $cell['state'] !== 'known' && $cell['reason'])
                                        <p class="text-xs text-[#4A5568] dark:text-slate-300"><span class="font-mono font-semibold">{{ $column['label'] }}</span>: {{ $cell['reason'] }}</p>
                                    @endif
                                @endforeach
                                @if ($day['activities'] === [])
                                    <p class="text-xs text-[#4A5568] dark:text-slate-300">No confirmed logbook entry or saved schedule. A blank day stays unknown; it is not counted as a day off.</p>
                                @else
                                    <div class="overflow-x-auto">
                                        <table class="min-w-full text-xs">
                                            <thead class="text-start text-[#4A5568] dark:text-slate-400">
                                                <tr>
                                                    <th scope="col" class="px-2 py-1 text-start font-semibold">Details</th>
                                                    <th scope="col" class="px-2 py-1 text-start font-semibold">Flt / Seq / Eqp</th>
                                                    <th scope="col" class="px-2 py-1 text-start font-semibold">DHD / POS</th>
                                                    <th scope="col" class="px-2 py-1 text-start font-semibold">ORG / DST</th>
                                                    <th scope="col" class="px-2 py-1 text-start font-semibold">STD / STA</th>
                                                    <th scope="col" class="px-2 py-1 text-start font-semibold">ATD / ATA</th>
                                                    <th scope="col" class="px-2 py-1 text-end font-semibold">SkdDur / ActDur</th>
                                                    <th scope="col" class="px-2 py-1 text-end font-semibold">Generated credit</th>
                                                </tr>
                                            </thead>
                                            <tbody class="font-mono tabular-nums">
                                                @foreach ($day['activities'] as $activity)
                                                    <tr class="align-top" data-pay-audit-activity="{{ $activity['key'] }}">
                                                        <td class="px-2 py-1 font-sans">
                                                            <span class="block font-semibold">{{ $activity['classification'] }}</span>
                                                            <span class="block text-[#4A5568] dark:text-slate-400">{{ $activity['source'] }}@if ($activity['revision']) · revision {{ $activity['revision'] }}@endif</span>
                                                            @if ($activity['entryHref'])
                                                                <a href="{{ $activity['entryHref'] }}" wire:navigate class="text-[#1B365D] underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200 print:no-underline">Logbook entry</a>
                                                            @endif
                                                        </td>
                                                        <td class="px-2 py-1">{{ $activity['designator'] }}@if ($activity['sequence']) / {{ $activity['sequence'] }}@endif<span class="block text-[#4A5568] dark:text-slate-400">{{ $activity['equipment'] }}</span></td>
                                                        <td class="px-2 py-1 font-sans">{{ $activity['participation'] ?? '—' }}</td>
                                                        <td class="px-2 py-1">{{ $activity['route'] }}</td>
                                                        <td class="px-2 py-1">
                                                            @foreach (['std', 'sta'] as $field)
                                                                @if ($activity[$field])<time class="block" datetime="{{ $activity[$field]['iso'] }}">{{ $activity[$field]['text'] }}</time>@else<span class="block text-slate-400">—<span class="sr-only">{{ strtoupper($field) }} unknown</span></span>@endif
                                                            @endforeach
                                                        </td>
                                                        <td class="px-2 py-1">
                                                            @foreach (['atd', 'ata'] as $field)
                                                                @if ($activity[$field])<time class="block" datetime="{{ $activity[$field]['iso'] }}">{{ $activity[$field]['text'] }}</time>@else<span class="block text-amber-800 dark:text-amber-300">—<span class="sr-only">{{ strtoupper($field) }} missing</span></span>@endif
                                                            @endforeach
                                                        </td>
                                                        <td class="px-2 py-1 text-end">
                                                            @foreach (['scheduled', 'actual'] as $field)
                                                                @if ($activity[$field])
                                                                    <span class="block"><span x-show="unit === 'hhmm'">{{ $activity[$field]['clock'] }}</span><span x-show="unit === 'decimal'" x-cloak>{{ $activity[$field]['decimal'] }}</span></span>
                                                                @else
                                                                    <span class="block text-slate-400">—<span class="sr-only">{{ $field }} duration unknown</span></span>
                                                                @endif
                                                            @endforeach
                                                        </td>
                                                        <td class="px-2 py-1 text-end" data-pay-audit-credit="{{ $activity['credit']['state'] }}">
                                                            @if ($activity['credit']['clock'] !== null || $activity['credit']['state'] === 'needs_evidence')
                                                                <x-pay-audit.cell :cell="$activity['credit']" />
                                                            @elseif ($activity['credit']['state'] === 'not_applicable')
                                                                <span class="text-slate-400" aria-hidden="true">—</span><span class="sr-only">No credit: {{ $activity['credit']['reason'] }}</span>
                                                            @else
                                                                <span class="text-slate-400" aria-hidden="true">n/c</span><span class="sr-only">{{ $activity['credit']['label'] }}: {{ $activity['credit']['reason'] }}</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                    @php($creditNote = $activity['credit']['reason'])
                                                    @if ($activity['notes'] !== [] || $creditNote)
                                                        <tr>
                                                            <td colspan="8" class="px-2 pb-2 font-sans text-[#4A5568] dark:text-slate-300">{{ implode(' ', $activity['notes']) }}@if ($creditNote) <span class="block">Credit: {{ $creditNote }}</span>@endif</td>
                                                        </tr>
                                                    @endif
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                </tbody>
            @endforeach

            @if ($table->repeatFooter)
                <tfoot class="bg-[#F8F9FA] dark:bg-slate-800" data-pay-audit-totals="bottom">
                    <tr>
                        <th scope="row" colspan="4" class="{{ $th }} {{ $stickyDay }} !bg-[#F8F9FA] text-[#4A5568] dark:!bg-slate-800 dark:text-slate-400">Totals</th>
                        @foreach ($table->tableColumns as $column)
                            @php($total = $table->totals[$column['code']])
                            <td @if ($column['parent']) x-show="open['{{ $column['parent'] }}']" x-cloak @endif title="{{ $total['reason'] }}" @class(['px-2 py-1.5 text-end align-top font-semibold', 'border-l border-l-[#1B365D]/10' => $column['parent'] === null])>
                                @if ($total['state'] === 'unsupported')
                                    <span class="text-slate-400 dark:text-slate-500" aria-hidden="true">n/c</span><span class="sr-only">Not calculated</span>
                                @else
                                    <x-pay-audit.cell :cell="$total" stacked />
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    <tr aria-hidden="true">
                        <td colspan="4" class="{{ $stickyDay }} !bg-[#F8F9FA] px-2 py-1.5 font-semibold dark:!bg-slate-800">Day</td>
                        @foreach ($table->tableColumns as $column)
                            <td @if ($column['parent']) x-show="open['{{ $column['parent'] }}']" x-cloak @endif class="px-2 py-1.5 text-end font-semibold">{{ $column['label'] }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
    @foreach ($table->tableColumns as $column)
        @if ($column['supported'] && $table->totals[$column['code']]['reason'])
            <p class="text-xs text-[#4A5568] dark:text-slate-300" data-pay-audit-total-reason="{{ $column['code'] }}"><span class="font-mono font-semibold">{{ $column['label'] }}</span>: {{ $table->totals[$column['code']]['reason'] }}</p>
        @endif
    @endforeach
</section>
