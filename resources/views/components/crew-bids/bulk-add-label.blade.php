@props(['matches', 'unselected', 'compact' => false])
@php($detailClasses = $compact ? 'sr-only sm:not-sr-only' : '')
<span {{ $attributes }}>
    @if ($matches === 0)
        No matches<span class="{{ $detailClasses }}"> to add</span>
    @elseif ($unselected === 0)
        {{ $matches === 1 ? '1' : 'All '.$matches }} <span class="{{ $detailClasses }}">{{ Str::plural('match', $matches) }} already </span>added
    @else
        Add {{ $unselected }}<span class="{{ $detailClasses }}"> unselected {{ Str::plural('match', $unselected) }}</span>
    @endif
</span>
