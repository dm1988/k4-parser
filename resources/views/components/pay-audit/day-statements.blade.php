@props(['report', 'reviewDate' => null, 'reviewType' => null])

@php
    $choices = [
        'day_status' => ['legend' => 'Was this Day a Scheduled Duty Free Day Off?', 'values' => ['day_off' => 'Yes · flying is paid × 1.5 above Monthly Pay (§5.L.1)', 'work_day' => 'No · it was not a day off']],
        'one_in_seven' => ['legend' => 'Did the company assign this Day as an unpaid one-in-seven?', 'values' => ['assigned' => 'Yes · the fourth and each later one in a contract Month earns 4 PCH (§5.D.6)', 'not_assigned' => 'No']],
        'vacation_status' => ['legend' => 'Was this Day vacation or a Personal Day?', 'values' => ['vacation' => 'Vacation · 4 PCH (§5.I, §8.B)', 'personal_day' => 'Personal Day · 4 PCH (§8.L.3)', 'none' => 'Neither']],
        'training_status' => ['legend' => 'Were you in Training on this Day?', 'values' => ['training' => 'Yes · 4 PCH when fewer than 16 Days of Training are scheduled in the Month (§5.N.2)', 'none' => 'No']],
        'cbt_status' => ['legend' => 'Did you complete Computer Based Training on this Day?', 'values' => ['cq_complete' => 'Completed all CQ CBT examinations · 4 PCH above MBPG (§5.N.4.a)', 'special_test' => 'Completed a special or FAA-required course with a test · 1 PCH (§5.N.4.b)', 'none' => 'No']],
        'sick_status' => ['legend' => 'Were you on sick leave on this Day?', 'values' => ['sick' => 'Yes · no daily credit; sick leave keeps Monthly Pay at MBPG (§7.C.3)', 'none' => 'No']],
        'day_off_duty' => ['legend' => 'Did you report for non-flight Duty on this day off?', 'values' => ['reported' => 'Yes · the greatest of 4 PCH or your hours of Duty, above Monthly Guarantee (§5.L.2)', 'not_reported' => 'No · reserve with no call-out earns 4 PCH']],
        'reserve_status' => ['legend' => 'Did you perform reserve on this Day, and which?', 'values' => ['r1' => 'R-1 (Standby) · at least 4 PCH for the Day (§5.G)', 'r2' => 'R-2 (Short Call Reserve) · at least 4 PCH for the Day (§5.G)', 'r3' => 'R-3 (Long Call Reserve) · at least 4 PCH for the Day (§5.G)', 'r4' => 'R-4 (Residence) · no reserve credit (§25.D.6)', 'none' => 'No reserve performed']],
    ];
    $questions = ['day_status' => 'Day off', 'reserve_status' => 'Reserve', 'training_status' => 'Training', 'cbt_status' => 'Computer Based Training', 'vacation_status' => 'Vacation or Personal Day', 'sick_status' => 'Sick leave', 'one_in_seven' => 'One-in-seven', 'day_off_duty' => 'Duty on a day off'];
@endphp

<section aria-labelledby="pay-audit-days-heading" class="flex flex-col gap-2 print:hidden" data-pay-audit-group="days">
    <div>
        <h2 id="pay-audit-days-heading" class="text-sm font-semibold text-[#1B365D] dark:text-slate-100">Day statements</h2>
        <p class="text-xs text-[#4A5568] dark:text-slate-400">Day-off premiums, reserve, training, CBT and vacation credit, sick leave and one-in-sevens need your statement for each UTC Day. For Duty on a day off, record when you reported and were released, in UTC. A blank day or planned reserve on a roster or bid line is not enough: trades, line changes and reassignments move them.</p>
    </div>

    <div class="flex flex-wrap items-end gap-2" x-data="{ question: 'day_status' }">
        <div>
            <x-input-label for="pay-audit-day-date" value="Day (UTC)" />
            <x-text-input id="pay-audit-day-date" type="date" wire:model="dayDate" min="{{ $report->selection['starts_on'] }}" max="{{ min($report->selection['ends_on'], $report->selection['cutoff']) }}" class="mt-1 block" />
        </div>
        <div>
            <x-input-label for="pay-audit-day-question" value="Statement" />
            <select id="pay-audit-day-question" x-model="question" class="mt-1 block rounded-md border-gray-300 bg-white text-gray-900 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                @foreach ($questions as $type => $label)
                    <option value="{{ $type }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="button" x-on:click="$wire.startDayReview(question)" class="inline-flex min-h-10 items-center rounded-lg border border-[#1B365D]/25 px-3 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-100">Record</button>
    </div>
    <x-input-error :messages="$errors->get('dayDate')" />

    @if ($reviewDate !== null && isset($choices[$reviewType]))
        <form wire:submit="submitReview" class="flex flex-col gap-2 rounded-lg border border-[#1B365D]/15 bg-[#F8F9FA] p-3 dark:border-slate-700 dark:bg-slate-800" aria-label="Statement for {{ $reviewDate }}" data-pay-audit-review="{{ $reviewType }}">
            <fieldset class="flex flex-col gap-1 text-sm">
                <legend class="mb-1 font-semibold"><span class="font-mono">{{ $reviewDate }}</span> · {{ $choices[$reviewType]['legend'] }}</legend>
                @foreach ($choices[$reviewType]['values'] as $value => $label)
                    <label class="inline-flex items-center gap-2"><input type="radio" wire:model="reviewValue" value="{{ $value }}" class="text-[#1B365D] focus:ring-[#C5A059]">{{ $label }}</label>
                @endforeach
            </fieldset>
            @if ($reviewType === 'day_off_duty')
                <div class="grid gap-2 sm:grid-cols-2" x-data x-show="$wire.reviewValue === 'reported'" x-cloak>
                    <div>
                        <x-input-label for="day-duty-start" value="Reported (UTC)" />
                        <x-text-input id="day-duty-start" type="datetime-local" wire:model="reviewStartsAt" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('reviewStartsAt')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="day-duty-end" value="Released (UTC)" />
                        <x-text-input id="day-duty-end" type="datetime-local" wire:model="reviewEndsAt" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('reviewEndsAt')" class="mt-1" />
                    </div>
                </div>
            @endif
            <div class="grid gap-2 sm:grid-cols-2">
                <div>
                    <x-input-label for="day-source" value="Source" />
                    <x-text-input id="day-source" wire:model="reviewSource" maxlength="200" placeholder="Scheduling Portal, crew scheduling message" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('reviewSource')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="day-reason" value="Reason" />
                    <x-text-input id="day-reason" wire:model="reviewReason" maxlength="500" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('reviewReason')" class="mt-1" />
                </div>
            </div>
            <x-input-error :messages="$errors->get('review')" />
            <x-input-error :messages="$errors->get('reviewValue')" />
            <x-input-error :messages="$errors->get('date')" />
            <div class="flex flex-wrap gap-2">
                <x-primary-button class="min-h-10">Save statement</x-primary-button>
                <x-secondary-button type="button" wire:click="cancelReview" class="min-h-10">Cancel</x-secondary-button>
            </div>
        </form>
    @endif

    @if ($report->dayRows !== [])
        <ul class="flex flex-col divide-y divide-[#1B365D]/10 rounded-xl border border-[#1B365D]/15 bg-white px-3 text-sm dark:divide-slate-800 dark:border-slate-700 dark:bg-slate-900">
            @foreach ($report->dayRows as $row)
                <li wire:key="pay-audit-day-{{ $row['key'] }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" data-pay-audit-day-statement="{{ $row['key'] }}">
                    <span class="font-mono">{{ $row['date'] }}</span>
                    <span class="font-semibold text-[#1B365D] dark:text-slate-100">{{ $row['label'] }}</span>
                    <span class="min-w-0 flex-1 truncate text-xs text-[#4A5568] dark:text-slate-400">{{ $row['source'] }}</span>
                    <button type="button" wire:click="startDayReview('{{ $row['type'] }}', '{{ $row['date'] }}')" class="inline-flex min-h-9 items-center rounded-lg border border-[#1B365D]/25 px-3 text-xs font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:text-slate-100">Change<span class="sr-only"> {{ $row['date'] }}</span></button>
                </li>
            @endforeach
        </ul>
    @endif
</section>
