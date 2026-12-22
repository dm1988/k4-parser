@php
    $context = $review['context'];
    $replacement = array_map('intval', $review['numbers'] ?? []);
    $current = array_map('intval', $review['before'] ?? []);
@endphp
<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold">Kalitta bid submission</h1></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-0">
        <a href="{{ route('crew-bids.index') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-amber-500"><x-heroicon-o-arrow-left class="h-4 w-4" aria-hidden="true" />Back to K4 Bids</a>
        <section class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
            <div class="space-y-2">
                <p class="flex flex-wrap gap-2 font-mono text-xs">
                    @foreach ([$context['period'], 'B'.$context['fleet'], $context['seat']] as $chip)
                        <span class="rounded-full border border-slate-300 px-2.5 py-1 dark:border-slate-700">{{ $chip }}</span>
                    @endforeach
                </p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Local release: {{ $review['local_revision'] }} · Portal revision: {{ $context['package_revision'] }}. Portal account matched the employee number entered.</p>
            </div>
            @if (session('bid_submission_error'))<p role="alert" class="flex gap-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-200"><x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" aria-hidden="true" /><span>{{ session('bid_submission_error') }}</span></p>@endif

            @if ($submission->status === 'matched')
                <div role="status" class="flex gap-4 rounded-lg border border-emerald-600/30 bg-emerald-50 p-5 text-emerald-900 dark:bg-emerald-400/10 dark:text-emerald-200">
                    <x-heroicon-o-check-circle class="h-7 w-7 shrink-0" aria-hidden="true" />
                    <div class="space-y-1">
                        <p class="text-lg font-semibold">Bid confirmed in Kalitta’s report</p>
                        <p>The fresh Kalitta report matches every choice in your reviewed order.</p>
                        <p class="text-sm opacity-80">This verifies the order in Kalitta's submitted report. Awarded lines are checked separately in the portal.</p>
                    </div>
                </div>
                <a href="{{ route('crew-bids.index') }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#1B365D] px-4 font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500">Back to my bid list</a>
            @elseif ($submission->status === 'not_matched')
                <div role="status" class="flex gap-4 rounded-lg bg-amber-50 p-5 text-amber-900 dark:bg-amber-400/10 dark:text-amber-200">
                    <x-heroicon-o-exclamation-triangle class="h-7 w-7 shrink-0" aria-hidden="true" />
                    <div class="space-y-1"><p class="text-lg font-semibold">Order differs from your review</p><p>The fresh report contains a different order. Review it in Kalitta, then start a new comparison before another update.</p></div>
                </div>
            @elseif ($submission->status === 'context_changed')
                <div role="status" class="space-y-1 rounded-lg bg-amber-50 p-5 text-amber-900 dark:bg-amber-400/10 dark:text-amber-200">
                    <p class="text-lg font-semibold">Kalitta has a newer bid package</p>
                    <p>The previous submission outcome remains unknown. Check your current choices in Kalitta, then start a fresh comparison using the current package.</p>
                </div>
            @elseif ($sending)
                <div role="status" class="space-y-1 rounded-lg bg-amber-50 p-5 text-amber-900 dark:bg-amber-400/10 dark:text-amber-200">
                    <p class="text-lg font-semibold">Submission in progress</p>
                    <p>Reload this page to check the result. If the request was interrupted, the report check will be available five minutes after the attempt began.</p>
                </div>
                <a href="{{ route('crew-bids.submissions.show', $submission) }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#1B365D] px-4 font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500">Reload status</a>
            @elseif (in_array($submission->status, ['sending', 'unknown'], true))
                <div role="alert" class="flex gap-4 rounded-lg bg-amber-50 p-5 text-amber-900 dark:bg-amber-400/10 dark:text-amber-200">
                    <x-heroicon-o-question-mark-circle class="h-7 w-7 shrink-0" aria-hidden="true" />
                    <div class="space-y-1"><p class="text-lg font-semibold">Submission status unknown</p><p>The update may have reached Kalitta. Check the fresh report before trying another submission.</p></div>
                </div>
                <form method="POST" action="{{ route('crew-bids.submissions.reconcile', $submission) }}" autocomplete="off" x-data="{ busy: false }" @submit="busy = true" class="space-y-4">
                    @csrf
                    <x-crew-bids.portal-credentials />
                    <button type="submit" :disabled="busy" class="min-h-11 rounded-lg bg-[#1B365D] px-4 font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50"><span x-show="!busy">Check portal report only</span><span x-show="busy" x-cloak role="status">Checking report…</span></button>
                </form>
            @elseif ($submission->status !== 'reviewed' || $submission->expires_at->isPast())
                <div role="status" class="flex flex-col items-start gap-3 rounded-lg border border-dashed border-slate-300 p-5 text-sm dark:border-slate-700">
                    <p class="flex gap-3"><x-heroicon-o-clock class="h-5 w-5 shrink-0 text-slate-500" aria-hidden="true" />This comparison expired. Return to your bid list and compare again.</p>
                    <a href="{{ route('crew-bids.index') }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#1B365D] px-4 font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500">Back to my bid list</a>
                </div>
            @else
                <x-crew-bids.submission-steps :current="2" title="Confirm and submit" />
                <ul class="flex flex-wrap gap-2 text-xs font-semibold" aria-label="Change summary">
                    <li class="rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300">{{ count($review['added']) }} added</li>
                    <li class="rounded-full bg-rose-50 px-2.5 py-1 text-rose-700 dark:bg-rose-400/10 dark:text-rose-300">{{ count($review['removed']) }} removed</li>
                    <li class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $review['reordered'] ? 'Retained choices reordered' : 'Retained order unchanged' }}</li>
                </ul>
                <p class="text-xs text-slate-500 dark:text-slate-400">The portal reports an open bid window; it does not provide a verified closing time here.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                        <h3 class="font-semibold">Current portal report</h3>
                        @if ($current === [])
                            <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">No bid submitted yet for this month.</p>
                        @else
                            <ol class="mt-3 space-y-1 font-mono text-sm">
                                @foreach ($current as $number)
                                    @php $removed = ! in_array($number, $replacement, true); @endphp
                                    <li @class(['flex items-center gap-3 rounded px-2 py-1', 'bg-rose-50 text-rose-700 dark:bg-rose-400/10 dark:text-rose-300' => $removed])><span class="w-6 text-right text-xs text-slate-500 dark:text-slate-400">{{ $loop->iteration }}</span><span @class(['line-through' => $removed])>{{ $number }}</span>@if ($removed)<span class="ml-auto font-sans text-xs font-semibold">Removed</span>@endif</li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                    <div class="rounded-lg border-2 border-[#1B365D] p-4 dark:border-[#C5A059]">
                        <h3 class="font-semibold">Replace with this exact order</h3>
                        <ol class="mt-3 space-y-1 font-mono text-sm">
                            @foreach ($review['selections'] as $index => $line)
                                @php $added = ! in_array((int) $review['numbers'][$index], $current, true); @endphp
                                <li @class(['flex items-center gap-3 rounded px-2 py-1', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300' => $added])><span class="w-6 text-right text-xs text-slate-500 dark:text-slate-400">{{ $loop->iteration }}</span><span class="font-semibold">{{ $line }}</span><span class="text-xs text-slate-500 dark:text-slate-400">→ {{ $review['numbers'][$index] }}</span>@if ($added)<span class="ml-auto font-sans text-xs font-semibold">New</span>@endif</li>
                            @endforeach
                        </ol>
                    </div>
                </div>
                <p class="text-sm text-slate-600 dark:text-slate-300">Old trailing choices will be cleared. Other portal settings will be preserved. A changed saved list or portal context requires another review.</p>
                <form method="POST" action="{{ route('crew-bids.submissions.submit', $submission) }}" autocomplete="off" x-data="{ busy: false }" @submit="busy = true" class="space-y-4 border-t border-slate-200 pt-5 dark:border-slate-700">
                    @csrf
                    <x-crew-bids.portal-credentials />
                    <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-4 text-sm dark:border-slate-700"><input name="confirmed" type="checkbox" value="1" required class="mt-0.5 h-5 w-5 rounded border-slate-300 text-[#1B365D] focus:ring-[#C5A059]"><span>I confirm this account, bid month, fleet, seat and package release match my intended bid; I am eligible for these choices and want to replace my Kalitta bid with the complete order shown.</span></label>
                    <button type="submit" :disabled="busy" class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-[#C5A059] px-5 font-semibold text-[#0B0E14] focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 sm:w-auto"><span x-show="!busy" class="inline-flex items-center gap-2"><x-heroicon-o-paper-airplane class="h-4 w-4" aria-hidden="true" />Submit this bid to Kalitta</span><span x-show="busy" x-cloak role="status">Submitting and checking report…</span></button>
                </form>
            @endif
        </section>
    </div>
</x-app-layout>
