@php
    $projectionStyles = [
        'likely' => ['icon' => 'heroicon-o-star', 'class' => 'text-amber-700 dark:text-amber-300'],
        'limited' => ['icon' => 'heroicon-o-exclamation-circle', 'class' => 'text-amber-700 dark:text-amber-300'],
        'available' => ['icon' => 'heroicon-o-check-circle', 'class' => 'text-emerald-700 dark:text-emerald-400'],
        'unavailable' => ['icon' => 'heroicon-o-no-symbol', 'class' => 'text-slate-500 dark:text-slate-400'],
        'ineligible' => ['icon' => 'heroicon-o-no-symbol', 'class' => 'text-slate-500 dark:text-slate-400'],
        'unknown' => ['icon' => 'heroicon-o-question-mark-circle', 'class' => 'text-slate-500 dark:text-slate-400'],
    ];
    $openRefresh = "document.getElementById('refresh-shared-bids').open = true";
@endphp
<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">My bid predictions</h1></x-slot>
    <div class="mx-auto max-w-4xl space-y-6 px-4 py-6 text-slate-900 sm:px-6 dark:text-slate-100">
        <div class="space-y-3">
            <a href="{{ route('crew-bids.index') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-amber-500"><x-heroicon-o-arrow-left class="h-4 w-4" aria-hidden="true" />Back to K4 Bids</a>
            <p class="flex flex-wrap gap-2 font-mono text-xs">
                @foreach ([$package->period, 'B'.$package->fleet, $seat, $package->source_revision] as $context)
                    <span class="rounded-full border border-slate-300 px-2.5 py-1 dark:border-slate-700">{{ $context }}</span>
                @endforeach
            </p>
            <p class="max-w-2xl text-sm text-slate-600 dark:text-slate-400">Kalitta View All Bids is shared across K4 Bids users. Read the latest stored bids without a portal login. Your private list and submission status remain separate.</p>
        </div>

        @if (session('crew_bid_sync_error'))<p role="alert" class="flex gap-3 rounded-lg border border-amber-500 p-4 text-sm"><x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" /><span>{{ session('crew_bid_sync_error') }} The last successful snapshot remains visible below.</span></p>@endif
        @if (session('crew_bid_sync_notice'))<p role="status" class="flex gap-3 rounded-lg border border-[#C5A059] p-4 text-sm"><x-heroicon-o-check-circle class="h-5 w-5 shrink-0 text-[#C5A059]" aria-hidden="true" /><span>{{ session('crew_bid_sync_notice') }}</span></p>@endif

        @if ($refresh)
            <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#C5A059] p-4" aria-label="Shared-bid refresh status"
                x-data="createCrewBidRefresh(@js(['url' => route('crew-bids.employees.refresh.status', ['package' => $package, 'refresh' => $refresh['id']]), 'state' => $refresh['state'], 'message' => $refresh['message']]))">
                <div class="flex min-w-0 items-start gap-3">
                    <x-heroicon-o-arrow-path class="mt-0.5 h-5 w-5 shrink-0 text-[#C5A059]" ::class="['queued', 'running'].includes(state) && 'motion-safe:animate-spin'" aria-hidden="true" />
                    <div class="space-y-1 text-sm">
                        <p role="status" aria-live="polite" x-text="message">{{ $refresh['message'] }}</p>
                        <p x-show="connectionError" x-cloak>Unable to check progress. Retrying automatically; your refresh may still be running.</p>
                        <p x-show="state === 'failed'" @if ($refresh['state'] !== 'failed') x-cloak @endif>The last successful snapshot remains available. <a href="#refresh-shared-bids" @click="{{ $openRefresh }}" class="font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500">Retry the refresh</a>.</p>
                        <noscript><p>Reload this page to check progress. Your refresh continues in the background.</p></noscript>
                    </div>
                </div>
                <div x-show="state === 'completed'" @if ($refresh['state'] !== 'completed') x-cloak @endif class="flex flex-wrap gap-3">
                    <a href="{{ route('crew-bids.employees.index', ['package' => $package, 'seat' => $seat]) }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500">View updated prediction</a>
                    @if ($refresh['format'])<a href="{{ route('crew-bids.employees.refresh.download', ['package' => $package, 'refresh' => $refresh['id']]) }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-4 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-slate-700"><x-heroicon-o-arrow-down-tray class="h-4 w-4" aria-hidden="true" />Download {{ $refresh['format'] }}</a>@endif
                </div>
            </section>
        @endif

        <section class="space-y-6 rounded-xl border border-slate-200 bg-white p-5 sm:p-6 dark:border-slate-700 dark:bg-slate-900" aria-labelledby="shared-bids-title">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="shared-bids-title" class="text-lg font-semibold">Your prediction</h2>
                <nav aria-label="Position" class="inline-flex rounded-lg border border-slate-300 p-1 dark:border-slate-700">
                    @foreach (['CA', 'FO'] as $position)
                        <a href="{{ route('crew-bids.employees.index', ['package' => $package, 'seat' => $position]) }}" @if ($seat === $position) aria-current="page" @endif
                            class="inline-flex min-h-9 min-w-14 items-center justify-center rounded-md px-3 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-amber-500 {{ $seat === $position ? 'bg-[#1B365D] text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' }}">{{ $position }}</a>
                    @endforeach
                </nav>
            </div>

            @if ($snapshot)
                <div class="grid gap-5 sm:grid-cols-[minmax(10rem,auto)_1fr] sm:items-center">
                    <div class="rounded-lg border-l-4 py-2 pl-4 {{ $prediction['likely'] ? 'border-[#C5A059]' : 'border-slate-300 dark:border-slate-600' }}">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Current hold</p>
                        @if ($prediction['likely'])
                            <p class="font-mono text-4xl font-semibold text-[#C5A059]"><span class="sr-only">Current hold: </span>{{ $prediction['likely'] }}</p>
                        @else
                            <p class="text-xl font-semibold text-slate-500 dark:text-slate-400"><span class="sr-only">Current hold: </span>Not established</p>
                        @endif
                    </div>
                    <div class="space-y-2 text-sm">
                        <p>{{ $prediction['reason'] }}@if (! $employeeLinked) <a href="#employee-link-title" class="font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500">Link it below</a>.@endif</p>
                        @if ($prediction['employee_name'])<p class="text-slate-600 dark:text-slate-400">{{ $prediction['employee_name'] }} · seniority <span class="font-mono">{{ $prediction['employee_seniority'] }}</span></p>@endif
                        <p class="text-xs text-slate-500 dark:text-slate-400">Based on {{ lcfirst($prediction['basis']) }}. This is a projection, not an official award. Later bids, eligibility and training rules may change the outcome.</p>
                    </div>
                </div>

                @include('crew-bids.prediction-summary')
                @if ($prediction['stale'])
                    <p role="status" class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-200">
                        <x-heroicon-o-clock class="h-5 w-5 shrink-0" aria-hidden="true" />
                        <span>Stale shared bids. Others may have bid since the last refresh.</span>
                        <a href="#refresh-shared-bids" @click="{{ $openRefresh }}" class="font-semibold underline focus-visible:ring-2 focus-visible:ring-amber-500">Refresh now</a>
                    </p>
                @endif

                @if ($person)
                    <div class="space-y-3">
                        <h3 class="font-semibold">Your submitted choices · {{ $person['name'] }}</h3>
                        @if ($choices === [])
                            <p class="text-sm text-slate-600 dark:text-slate-400">No submitted choices in the shared report for your employee number.</p>
                        @else
                            <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
                                <table class="w-full text-left text-sm">
                                    <caption class="sr-only">Original submitted choice order for {{ $person['name'] }}, with each line's projection</caption>
                                    <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                        <tr><th scope="col" class="px-3 py-2 w-16">Choice</th><th scope="col" class="px-3 py-2">Line</th><th scope="col" class="px-3 py-2">Projection</th><th scope="col" class="hidden px-3 py-2 text-right sm:table-cell">Remaining</th></tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                        @foreach ($choices as $choice)
                                            @php $style = $projectionStyles[$choice['state']] ?? $projectionStyles['unknown']; @endphp
                                            <tr @class(['bg-amber-50 dark:bg-amber-400/10' => $choice['state'] === 'likely', 'text-slate-500 dark:text-slate-400' => in_array($choice['state'], ['unavailable', 'ineligible'], true)])>
                                                <td class="px-3 py-2 font-mono">{{ $choice['rank'] }}</td>
                                                <th scope="row" class="px-3 py-2 font-mono font-semibold">{{ $choice['line'] ?? $choice['number'] }}</th>
                                                <td class="px-3 py-2"><span class="inline-flex items-center gap-1.5"><x-dynamic-component :component="$style['icon']" class="h-4 w-4 shrink-0 {{ $style['class'] }}" aria-hidden="true" />{{ $choice['label'] }}</span></td>
                                                <td class="hidden px-3 py-2 text-right font-mono sm:table-cell">{{ $choice['remaining'] === null ? '—' : $choice['remaining'].' / '.$choice['capacity'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endif

                <dl class="grid gap-3 border-t border-slate-200 pt-4 text-xs sm:grid-cols-3 dark:border-slate-700">
                    <div><dt class="text-slate-500 dark:text-slate-400">Seniority list</dt><dd class="font-mono">{{ $prediction['seniority_date'] ?? 'Not imported' }}</dd></div>
                    <div><dt class="text-slate-500 dark:text-slate-400">Shared bids · Kalitta View All Bids</dt><dd class="font-mono">{{ $prediction['checked_at'] }}@if ($prediction['stale']) <span class="font-sans font-semibold text-amber-700 dark:text-amber-300">· Stale—refresh recommended</span>@endif</dd></div>
                    <div><dt class="text-slate-500 dark:text-slate-400">Portal package</dt><dd class="font-mono">{{ $snapshot->portal_package_id }} · Revision {{ $snapshot->portal_revision }}</dd></div>
                </dl>
            @else
                <div role="status" class="flex flex-col items-start gap-3 rounded-lg border border-dashed border-slate-300 p-5 dark:border-slate-700">
                    <x-heroicon-o-inbox class="h-6 w-6 text-slate-400" aria-hidden="true" />
                    <p class="text-sm">No shared bid snapshot for this month, fleet and position. Refresh from Kalitta below to make the current bids available to everyone.</p>
                    <a href="#refresh-shared-bids" @click="{{ $openRefresh }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500"><x-heroicon-o-arrow-path class="h-4 w-4" aria-hidden="true" />Refresh shared {{ $seat }} bids</a>
                </div>
            @endif
        </section>

        <section @class(['rounded-xl border bg-white p-5 dark:bg-slate-900', 'border-slate-200 dark:border-slate-700' => $employeeLinked, 'border-[#C5A059] space-y-3' => ! $employeeLinked]) aria-labelledby="employee-link-title">
            @if ($employeeLinked)
                <details class="group">
                    <summary class="flex min-h-11 cursor-pointer list-none flex-wrap items-center justify-between gap-3 rounded focus-visible:ring-2 focus-visible:ring-amber-500">
                        <span class="flex items-center gap-3">
                            <x-heroicon-o-check-badge class="h-5 w-5 shrink-0 text-emerald-700 dark:text-emerald-400" aria-hidden="true" />
                            <span><span id="employee-link-title" class="font-semibold">Employee link for predictions</span>
                                <span role="status" class="block text-sm text-slate-600 dark:text-slate-400">{{ $prediction['employee_name'] ? 'Linked to '.$prediction['employee_name'].' · seniority '.$prediction['employee_seniority'] : 'Your employee number is linked.' }}</span></span>
                        </span>
                        <span class="text-sm font-semibold underline-offset-4 group-open:hidden hover:underline">Change employee link</span>
                    </summary>
                    <div class="mt-4 space-y-3 border-t border-slate-200 pt-4 dark:border-slate-700">
            @else
                <h2 id="employee-link-title" class="font-semibold">Employee link for predictions</h2>
            @endif
                    <p class="text-sm">Verify your employee number once so predictions can find you in the seniority list.</p>
                    <form method="POST" action="{{ route('crew-bids.employees.read', $package) }}" autocomplete="off" class="space-y-4" x-data="{ busy: false }" @pageshow.window="busy = false" @submit="if (busy) { $event.preventDefault(); return; } busy = true; setTimeout(() => { $el.elements.employee.value = ''; $el.elements.portal_password.value = ''; }, 0)">
                        @csrf
                        <input type="hidden" name="seat" value="{{ $seat }}">
                        <input type="hidden" name="operation" value="link">
                        <x-crew-bids.portal-credentials :viewing="true" id-prefix="link" />
                        <button type="submit" :disabled="busy" class="min-h-11 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50"><span x-show="!busy">Verify & link my employee number</span><span x-show="busy" x-cloak role="status">Verifying…</span></button>
                    </form>
            @if ($employeeLinked)
                    </div>
                </details>
            @endif
        </section>

        <details id="refresh-shared-bids" x-data x-init="$el.open = window.location.hash === '#refresh-shared-bids'" class="group rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 rounded font-semibold focus-visible:ring-2 focus-visible:ring-amber-500">
                <span class="flex items-center gap-3"><x-heroicon-o-arrow-path class="h-5 w-5 shrink-0 text-[#C5A059]" aria-hidden="true" />Refresh shared bids / portal exports</span>
                <x-heroicon-o-chevron-down class="h-5 w-5 shrink-0 transition-transform group-open:rotate-180" aria-hidden="true" />
            </summary>
            <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">A refresh reads every page of the global {{ $seat }} report in the background and updates it for all users. You can keep using the app while it runs. Failed report validation keeps the previous snapshot. Exports become available here when complete for 15 minutes.</p>
            <form method="POST" action="{{ route('crew-bids.employees.read', $package) }}" autocomplete="off" class="mt-4 space-y-4" x-data="{ busy: false }" @pageshow.window="busy = false" @submit="if (busy) { $event.preventDefault(); return; } busy = true; const form = $el; setTimeout(() => { form.elements.employee.value = ''; form.elements.portal_password.value = ''; }, 0)">
                @csrf
                <input type="hidden" name="seat" value="{{ $seat }}">
                <x-crew-bids.portal-credentials :viewing="true" id-prefix="refresh" />
                <div class="flex flex-wrap gap-3">
                    <button type="submit" :disabled="busy" class="min-h-11 rounded-lg bg-[#1B365D] px-4 py-2 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50">Refresh shared {{ $seat }} bids</button>
                    @foreach (['PDF', 'Excel'] as $format)<button type="submit" :disabled="busy" name="format" value="{{ $format }}" class="min-h-11 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 dark:border-slate-700">Refresh & prepare {{ $format }}</button>@endforeach
                </div>
                <p x-show="busy" x-cloak role="status" class="text-sm">Queueing refresh…</p>
            </form>
        </details>
    </div>
</x-app-layout>
