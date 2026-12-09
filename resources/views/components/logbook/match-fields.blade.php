@props(['fields', 'firstLabel', 'secondLabel'])
{{-- Field-by-field comparison of two flight records; differences are marked, not hidden. --}}
<div class="overflow-x-auto">
    <table class="min-w-full text-left text-xs">
        <caption class="sr-only">Comparison of {{ $firstLabel }} and {{ $secondLabel }}</caption>
        <thead class="text-[#4A5568] dark:text-slate-400">
            <tr>
                <th scope="col" class="py-1 pe-3 font-medium">Field</th>
                <th scope="col" class="py-1 pe-3 font-medium">{{ $firstLabel }}</th>
                <th scope="col" class="py-1 pe-3 font-medium">{{ $secondLabel }}</th>
                <th scope="col" class="py-1 font-medium"><span class="sr-only">Result</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($fields as $field)
                <tr data-match-field="{{ $field['key'] }}" data-match-state="{{ $field['state'] }}" @class(['bg-amber-50/70 dark:bg-amber-950/30' => in_array($field['state'], ['differs', 'unverified'], true)])>
                    <th scope="row" class="py-1 pe-3 font-medium text-[#4A5568] dark:text-slate-400">{{ $field['label'] }}</th>
                    <td class="py-1 pe-3 font-mono text-[#0B0E14] dark:text-slate-200">{{ $field['first'] }}</td>
                    <td class="py-1 pe-3 font-mono text-[#0B0E14] dark:text-slate-200">{{ $field['second'] }}</td>
                    <td class="py-1 text-[#4A5568] dark:text-slate-400">{{ match ($field['state']) {
                        'same' => 'Same',
                        'equivalent' => $field['key'] === 'times' ? 'Close' : 'Same, other code',
                        'unverified' => 'Not verified',
                        'differs' => 'Differs',
                        default => 'Not on both',
                    } }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
