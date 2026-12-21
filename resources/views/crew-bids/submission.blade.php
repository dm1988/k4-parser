<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold">Submit to Kalitta</h1></x-slot>
    <div class="mx-auto max-w-2xl space-y-4 px-4 py-6 sm:px-0">
        <a href="{{ route('crew-bids.index') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-amber-500"><x-heroicon-o-arrow-left class="h-4 w-4" aria-hidden="true" />Back to K4 Bids</a>
        <section class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
            <p class="flex flex-wrap gap-2 font-mono text-xs">
                @foreach ([$package->period, 'B'.$package->fleet, $workspace->seat, 'Package '.$package->source_revision] as $context)
                    <span class="rounded-full border border-slate-300 px-2.5 py-1 dark:border-slate-700">{{ $context }}</span>
                @endforeach
            </p>
            <x-crew-bids.submission-steps :current="1" title="Preview your bid" />
            <p class="text-sm text-slate-600 dark:text-slate-300">Compare your saved choices with Kalitta’s current report. You’ll confirm and send your bid on the next screen.</p>
            @if ($bidWindow->state !== 'open')<p role="status" class="flex gap-3 rounded-lg border border-slate-300 p-3 text-sm dark:border-slate-700"><x-heroicon-o-clock class="h-5 w-5 shrink-0" aria-hidden="true" /><span><strong class="font-semibold">{{ $bidWindow->title }}.</strong> {{ $bidWindow->description }} Previewing checks the live status before anything is sent.</span></p>@endif
            @if (session('bid_submission_error'))<p role="alert" class="flex gap-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-200"><x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" aria-hidden="true" /><span>{{ session('bid_submission_error') }}</span></p>@endif

            @if ($workspace->selections !== [])
                <div class="space-y-2">
                    <h3 class="text-sm font-semibold">Your saved order <span class="font-normal text-slate-500 dark:text-slate-400">· {{ count($workspace->selections) }} {{ Str::plural('choice', count($workspace->selections)) }}</span></h3>
                    <ol class="grid grid-cols-[repeat(auto-fill,minmax(6.5rem,1fr))] gap-2 font-mono text-sm">
                        @foreach ($workspace->selections as $line)
                            <li class="flex items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-1.5 dark:border-slate-700"><span class="text-xs text-slate-500 dark:text-slate-400">{{ $loop->iteration }}</span><span class="font-semibold">{{ $line }}</span></li>
                        @endforeach
                    </ol>
                </div>
            @endif

            @if ($pending)
                <div role="status" class="space-y-3 rounded-lg bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-200">
                    <p class="flex gap-3"><x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" aria-hidden="true" />A submission for this bid month is in progress or has an unknown outcome. Check its status before another update.</p>
                    <a href="{{ route('crew-bids.submissions.show', $pending) }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#1B365D] px-4 font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500">Check previous submission</a>
                </div>
            @elseif ($workspace->selections === [])
                <div role="status" class="flex flex-col items-start gap-3 rounded-lg border border-dashed border-slate-300 p-5 text-sm dark:border-slate-700">
                    <p>Add and save your bid choices before submitting.</p>
                    <a href="{{ route('crew-bids.index') }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#1B365D] px-4 font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500">Go to my bid list</a>
                </div>
            @else
                <form method="POST" action="{{ route('crew-bids.submissions.review', ['package' => $package, 'seat' => $workspace->seat]) }}" autocomplete="off" x-data="{ busy: false }" @submit="busy = true" class="space-y-4 border-t border-slate-200 pt-5 dark:border-slate-700">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $workspace->revision }}">
                    <x-crew-bids.portal-credentials />
                    <button type="submit" :disabled="busy" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg bg-[#1B365D] px-4 font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 sm:w-auto"><span x-show="!busy" class="inline-flex items-center gap-2">Preview bid changes<x-heroicon-o-arrow-right class="h-4 w-4" aria-hidden="true" /></span><span x-show="busy" x-cloak role="status">Reading portal report…</span></button>
                </form>
            @endif
        </section>
    </div>
</x-app-layout>
