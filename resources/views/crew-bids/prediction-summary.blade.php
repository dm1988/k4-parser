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
