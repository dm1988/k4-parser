@props(['report'])

@if ($report->rules !== [])
    <details class="rounded-xl border border-[#1B365D]/15 bg-white p-3 text-xs dark:border-slate-700 dark:bg-slate-900 print:hidden" data-pay-audit-rules>
        <summary class="cursor-pointer rounded font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">Pay rules, formulas and contract references · {{ count($report->rules) }}</summary>
        @if ($report->ruleSource)
            <p class="mt-2 text-[#4A5568] dark:text-slate-300">{{ $report->ruleSource['agreement'] }} ({{ $report->ruleSource['file'] }}, SHA-256 <span class="font-mono">{{ substr($report->ruleSource['sha256'], 0, 12) }}</span>). {{ $report->ruleSource['effective'] }}</p>
        @endif
        <ul class="mt-2 flex flex-col divide-y divide-[#1B365D]/10 dark:divide-slate-800">
            @foreach ($report->rules as $rule)
                <li class="py-2" data-pay-audit-rule="{{ $rule['id'] }}">
                    <p>
                        <span class="font-semibold text-[#0B0E14] dark:text-slate-100">{{ $rule['title'] }}</span>
                        <span @class([
                            'ms-1 inline-flex rounded-full px-2 py-0.5 font-semibold ring-1 ring-inset',
                            'bg-emerald-50 text-emerald-900 ring-emerald-600/20 dark:bg-emerald-950 dark:text-emerald-200' => $rule['enabled'],
                            'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300' => ! $rule['enabled'],
                        ])>{{ $rule['status'] }}</span>
                        <span class="ms-1 text-[#4A5568] dark:text-slate-400">{{ $rule['citation'] }}</span>
                    </p>
                    <p class="mt-0.5 text-[#4A5568] dark:text-slate-300">{{ $rule['formula'] }} Credited to: {{ $rule['attribution'] }}</p>
                    <p class="mt-0.5 text-[#4A5568] dark:text-slate-400">Needs: {{ $rule['evidence'] }} {{ $rule['note'] }}</p>
                </li>
            @endforeach
        </ul>
    </details>
@endif
