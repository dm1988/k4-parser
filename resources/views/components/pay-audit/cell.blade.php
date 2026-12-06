@props(['cell', 'stacked' => false, 'inline' => false])

@if ($cell['clock'] !== null)
    @if ($stacked)
        <span class="block text-[0.7rem] font-semibold text-[#4A5568] dark:text-slate-400">{{ $cell['decimal'] }}</span>
        <span class="block">{{ $cell['clock'] }}</span>
    @elseif ($inline)
        {{ $cell['clock'] }} <span class="text-[0.7rem] font-normal text-[#4A5568] dark:text-slate-400">({{ $cell['decimal'] }} h)</span>
    @else
        <span x-show="unit === 'hhmm'">{{ $cell['clock'] }}</span><span x-show="unit === 'decimal'" x-cloak>{{ $cell['decimal'] }}</span>
    @endif
@elseif ($cell['text'] !== null)
    {{ $cell['text'] }}
@endif
@if ($cell['state'] === 'needs_evidence' || $cell['partial'])
    <span class="font-bold text-amber-700 dark:text-amber-300" aria-hidden="true">?</span>
@endif
@if ($cell['state'] === 'known' && ($cell['condition'] ?? null))
    <span class="text-[#4A5568] dark:text-slate-400" title="{{ $cell['condition'] }}" aria-hidden="true">†</span><span class="sr-only">Conditional: {{ $cell['condition'] }}</span>
@endif
@if ($cell['state'] !== 'known')
    <span class="sr-only">{{ $cell['label'] }}{{ $cell['reason'] ? ': '.$cell['reason'] : '' }}</span>
@endif
