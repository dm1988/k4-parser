@if ($prediction['available'])
    <div class="space-y-2 rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800">
        <p class="font-semibold">{{ $prediction['basis'] === 'Your submitted order' ? 'Submitted order' : 'Workspace draft' }}
            @if ($prediction['likely'])
                · Choice {{ array_search($prediction['likely'], $prediction['order'], true) + 1 }} of {{ count($prediction['order']) }}
                · {{ $prediction['lines'][$prediction['likely']]['remaining'] }} / {{ $prediction['lines'][$prediction['likely']]['capacity'] }} positions open
            @endif
        </p>
        @if ($coverage = $prediction['coverage'])
            <p>Monthly rank {{ $coverage['rank'] }} of {{ $coverage['total'] }} · Senior bids
                <strong>{{ $coverage['submitted'] }} submitted · {{ $coverage['outstanding'] }} outstanding · {{ $coverage['unresolved'] }} unresolved</strong>
            </p>
            @if ($coverage['unresolved'] || $coverage['special'])
                <p class="text-xs">Unresolved ranks include unmatched names, conflicting seniority and special assignments. {{ $coverage['conflicts'] }} rank conflicts. {{ $coverage['special'] }} special assignment names on the worksheet require eligibility review.</p>
            @endif
        @else
            <p>Senior bid coverage unavailable. Check the monthly list and pilot match.</p>
        @endif
        @foreach ($prediction['warnings'] as $warning)
            <p class="font-semibold text-amber-800 dark:text-amber-200">{{ $warning }}</p>
        @endforeach
        @if ($forecast = $prediction['forecast'] ?? null)
            <div class="space-y-1 border-t border-slate-200 pt-2 dark:border-slate-700">
                <p class="font-semibold">Closing forecast <span class="text-xs font-normal text-slate-600 dark:text-slate-300">· Uncalibrated scenarios, not probabilities</span></p>
                @if ($forecast['state'] === 'ready')
                    <ul class="space-y-1" aria-label="Closing forecast outcomes">
                        @foreach ($forecast['outcomes'] as $outcome)
                            <li class="flex flex-wrap gap-x-2 {{ $outcome['kind'] === 'none' ? 'font-semibold text-amber-800 dark:text-amber-200' : '' }}">
                                <span class="w-24 shrink-0 font-semibold">{{ $outcome['band'] }}</span>
                                <span>
                                    @if ($outcome['line'] !== null)
                                        <span class="font-mono">{{ $outcome['line'] }}</span> · choice {{ $outcome['choice'] }}{{ $outcome['kind'] === 'reserve' ? ' · reserve' : '' }}
                                    @elseif ($outcome['kind'] === 'none')
                                        No selected line available
                                    @else
                                        Unknown · a choice outside this package decides it
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <p class="text-xs" @if ($forecast['state'] === 'pending') role="status" @endif>{{ $forecast['reason'] }}</p>
                @foreach ($forecast['notes'] as $note)
                    <p class="text-xs">{{ $note }}</p>
                @endforeach
            </div>
        @endif
        @if ($prediction['changes'])
            <div class="border-t border-slate-200 pt-2 dark:border-slate-700">
                <p class="font-semibold">Last projection change</p>
                @foreach ($prediction['changes'] as $change)
                    <p>{{ $change }}</p>
                @endforeach
            </div>
        @endif
    </div>
@endif
