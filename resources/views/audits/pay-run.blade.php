<x-app-layout>
    <div class="mx-auto flex max-w-7xl flex-col gap-5 px-4 py-6 sm:px-6" data-pay-audit-run="{{ $run->public_id }}">
        <x-reports.tabs current="pay-audit" />

        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400">Saved pay audit</p>
                <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">{{ $report->title }}</h1>
                <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">
                    <span class="font-mono">{{ $report->periodLabel }}</span>
                    · Saved {{ $run->generated_at->toDateTimeString('minute') }} UTC
                </p>
            </div>
            <a href="{{ route('audits.pay') }}" wire:navigate class="print:hidden inline-flex min-h-10 items-center gap-2 rounded-lg border border-[#1B365D]/25 bg-white px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                <x-heroicon-o-arrow-left class="h-4 w-4" aria-hidden="true" />Pay audit
            </a>
        </header>

        @if ($changes !== [])
            <section role="status" aria-labelledby="pay-audit-stale-heading" class="flex flex-col gap-2 rounded-xl border border-[#C5A059]/50 bg-[#C5A059]/10 p-4 text-sm text-[#0B0E14] dark:text-slate-100" data-pay-audit-stale>
                <h2 id="pay-audit-stale-heading" class="font-semibold">Newer data since this audit was saved</h2>
                <ul class="list-disc ps-5">
                    @foreach ($changes as $change)
                        <li>{{ $change }}</li>
                    @endforeach
                </ul>
                <p>This saved audit does not change. Generate a new one to use the newer data.</p>
                <a href="{{ $refreshHref }}" wire:navigate class="self-start rounded font-semibold text-[#1B365D] underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100" data-pay-audit-refresh>Generate with current data</a>
            </section>
        @endif

        <x-pay-audit.report :report="$report" :pilot-name="$pilotName" :generated-label="'Saved '.$run->generated_at->toDateTimeString('minute').' UTC · run '.$run->public_id" />
    </div>
</x-app-layout>
