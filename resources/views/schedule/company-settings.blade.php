<details class="px-2">
    <summary class="flex min-h-11 cursor-pointer items-center gap-2 hover:underline">
        <x-heroicon-o-cog-6-tooth class="size-4" /> Company settings · {{ $airline }}
        <x-heroicon-o-chevron-down class="ml-auto size-3" />
    </summary>
    @php
        $elections = ['inherit' => 'Use deployment setting', 'unknown' => 'Unknown', 'yes' => 'Elected', 'no' => 'Not elected'];
        $fields = [
            'authority' => ['Operating authority and §121.513', ['' => 'Confirm per assignment', 'standard' => 'Supplemental · §121.513 excluded', 'domestic' => 'Domestic', 'flag' => 'Flag · two pilots', 'other' => '§121.513 elected or other rules']],
            'cargo' => ['Default cargo category', ['' => 'Confirm per assignment', 'government_contract_cargo' => 'US government contract', 'other_cargo' => 'Other cargo']],
            'government_contract_cargo' => ['Part 117 · government contract', $elections],
            'other_cargo' => ['Part 117 · other cargo', $elections],
            'agreement' => ['Applicable agreement', ['' => 'Confirm per assignment', 'kalitta2021' => 'Kalitta 2021 Part I, amendments checked']],
        ];
    @endphp
    @forelse ($policies as $index => $policy)
        <details class="mb-2 rounded-lg bg-slate-100 p-2 dark:bg-slate-800">
            <summary class="cursor-pointer">{{ $policy['from'] }} – {{ $policy['until'] ?? 'until superseded' }}</summary>
            @foreach ($fields as $key => [$label, $options])
                <p class="mt-2 text-xs">{{ $label }} · {{ $options[$policy[$key] ?? array_key_first($options)] }}</p>
            @endforeach
            <p class="mt-2 text-xs">UTC days · {{ !empty($policy['utc']) ? 'Confirmed' : 'Unconfirmed' }}</p>
            @if ($admin)
                <button type="button" class="mt-2 underline" wire:click="editPolicy({{ $index }})">Edit settings</button>
            @endif
        </details>
    @empty
        <p class="mb-3 text-slate-500 dark:text-slate-400">No dated company settings. Checks use event evidence and configured elections.</p>
    @endforelse
    @if ($admin)
        <form wire:submit="savePolicy" class="grid gap-3 py-2">
            <p class="text-xs">Applies to all {{ $airline }} pilots. A new start date supersedes earlier settings. Reusing a start date replaces that version. Verify elections, amendments and letters first.</p>
            @foreach (['from' => 'Effective from', 'until' => 'Through (optional)'] as $key => $label)
                <label>{{ $label }}<input type="date" wire:model="company.{{ $key }}" class="block w-full rounded-md text-sm dark:bg-slate-950"></label>
            @endforeach
            @foreach ($fields as $key => [$label, $options])
                <label>{{ $label }}
                    <select wire:model="company.{{ $key }}" class="block w-full rounded-md text-sm dark:bg-slate-950">
                        @foreach ($options as $value => $option)
                            <option value="{{ $value }}">{{ $option }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <label><input type="checkbox" wire:model="company.utc"> Confirmed UTC calendar days for FAR windows</label>
            <x-input-error :messages="$errors->get('company.*') ? collect($errors->get('company.*'))->flatten()->all() : []" />
            <button class="rounded-lg bg-[#1B365D] p-3 font-semibold text-white">Save company settings</button>
        </form>
    @endif
</details>
