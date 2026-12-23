<div @class(['py-6 sm:py-8', 'max-sm:py-3' => $isResultsView])>
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="overflow-clip rounded-lg bg-white shadow-sm dark:bg-slate-900 dark:shadow-black/20">
            <header
                @if ($isResultsView) x-data="{ actionsOpen: false }" @endif
                @class([
                    'flex flex-col items-start justify-between gap-5 border-b border-[#1B365D]/10 bg-[#1B365D] px-4 py-5 text-[#F8F9FA] dark:border-slate-600 dark:bg-[#1B365D] sm:flex-row sm:px-6',
                    'max-sm:flex-row max-sm:flex-wrap max-sm:items-center max-sm:gap-2 max-sm:py-2' => $isResultsView,
                ])
            >
                <div @class(['min-w-0', 'max-sm:flex-1' => $isResultsView])>
                    <p @class(['text-sm font-semibold uppercase tracking-[0.16em] text-[#C5A059]', 'max-sm:hidden' => $isResultsView])>Flight deck</p>
                    <h1 @class(['mt-2 text-3xl font-bold', 'max-sm:mt-0 max-sm:text-lg' => $isResultsView])>Flight Plan Brief</h1>
                    <p @class(['mt-3 max-w-2xl text-sm leading-6 text-[#F8F9FA]/80', 'max-sm:hidden' => $isResultsView])>
                        Your flight release, distilled into the details that matter.
                    </p>
                </div>

                @if ($isResultsView)
                    <button
                        type="button"
                        x-on:click="actionsOpen = ! actionsOpen"
                        x-bind:aria-expanded="actionsOpen.toString()"
                        aria-expanded="false"
                        aria-controls="flight-plan-actions"
                        aria-label="Flight plan actions"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md border border-[#F8F9FA]/20 text-[#F8F9FA] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#C5A059] sm:hidden"
                    >
                        <x-heroicon-o-ellipsis-horizontal class="h-6 w-6" aria-hidden="true" />
                    </button>
                @endif

                @if ($hasDelayHistory)
                    <a
                        href="{{ route('flight-delays.index') }}"
                        wire:navigate
                        @if ($isResultsView) x-bind:class="{ 'max-sm:hidden': ! actionsOpen }" @endif
                        @class(['rounded-md px-3 py-2 text-sm font-semibold text-[#F8F9FA] underline decoration-[#C5A059] underline-offset-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#C5A059]', 'max-sm:hidden max-sm:w-full' => $isResultsView])
                    >Delay history</a>
                @endif

                @if ($isResultsView)
                    <div id="flight-plan-actions" x-bind:class="{ 'max-sm:hidden': ! actionsOpen }" class="flex w-full flex-col gap-2 max-sm:hidden max-sm:pb-2 sm:w-auto sm:shrink-0" role="group" aria-label="Flight plan actions">
                        <button
                            type="button"
                            wire:click="extractAnotherFlightPlan"
                            wire:loading.attr="disabled"
                            class="inline-flex min-h-11 items-center justify-center gap-2 rounded-md border border-[#F8F9FA]/20 bg-transparent px-3 py-2 text-sm font-semibold text-[#F8F9FA] transition hover:border-[#C5A059] hover:bg-[#C5A059] hover:text-[#0B0E14] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059] disabled:cursor-wait disabled:opacity-60"
                        >
                            <x-heroicon-o-arrow-up-tray class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span wire:loading.remove wire:target="extractAnotherFlightPlan">Extract another flight plan</span>
                            <span wire:loading wire:target="extractAnotherFlightPlan" role="status">Opening upload…</span>
                        </button>
                        <button
                            type="button"
                            wire:click="clearResults"
                            wire:confirm="Clear these results? The extracted flight plan will be deleted, and you will need to upload the release again."
                            wire:loading.attr="disabled"
                            class="inline-flex min-h-11 items-center justify-center gap-2 rounded-md border border-[#F8F9FA]/20 bg-transparent px-3 py-2 text-sm font-semibold text-[#F8F9FA] transition hover:border-red-300/50 hover:bg-red-500/10 hover:text-red-200 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059] disabled:cursor-wait disabled:opacity-60"
                        >
                            <x-heroicon-o-x-mark class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span wire:loading.remove wire:target="clearResults">Clear results</span>
                            <span wire:loading wire:target="clearResults" role="status">Clearing results…</span>
                        </button>
                    </div>
                @endif
            </header>

            <div @class(['p-4 sm:p-6', 'max-sm:p-3' => $isResultsView])>
    @if (! $isResultsView)
        <div
            wire:key="flight-plan-brief-upload"
            x-data="{ uploadProgress: 0 }"
            x-on:livewire-upload-start="uploadProgress = 0; $refs.uploadStatus.textContent = 'Confirming upload…'; $refs.processingStatus.textContent = 'Upload sent. Waiting for confirmation…'"
            x-on:livewire-upload-progress="uploadProgress = $event.detail.progress"
            x-on:livewire-upload-error="uploadProgress = 0"
            x-on:livewire-upload-cancel="uploadProgress = 0"
            class="mx-auto flex max-w-2xl flex-col gap-4"
        >
            <div>
                <label
                    for="flight-release"
                    wire:loading.class="cursor-wait border-[#C5A059]/70"
                    wire:target="flightRelease"
                    class="group relative flex min-h-48 cursor-pointer flex-col items-center justify-center overflow-hidden rounded-3xl border-2 border-dashed border-[#1B365D]/20 bg-white px-6 py-6 text-center transition duration-300 hover:border-[#C5A059]/70 hover:bg-white hover:shadow-lg focus-within:border-[#C5A059] focus-within:ring-4 focus-within:ring-[#C5A059]/20 dark:border-slate-600 dark:bg-slate-800/80 dark:shadow-lg dark:shadow-black/20 dark:hover:border-[#C5A059]/70 dark:hover:bg-slate-800"
                >
                    <input
                        id="flight-release"
                        type="file"
                        wire:model="flightRelease"
                        wire:loading.attr="disabled"
                        wire:target="flightRelease"
                        accept="application/pdf,.pdf"
                        class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                    >

                    <div wire:loading.remove.flex wire:target="flightRelease" class="flex flex-col items-center gap-2">
                        <span class="mb-3 inline-flex rounded-2xl bg-[#1B365D] p-4 text-[#F8F9FA] shadow-md transition duration-300 group-hover:bg-[#C5A059] group-hover:text-[#0B0E14]" aria-hidden="true">
                            <svg class="h-9 w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 0 1-.88-7.903A5 5 0 1 1 15.9 6H16a5 5 0 0 1 1 9.9M15 13l-3-3m0 0-3 3m3-3v12" />
                            </svg>
                        </span>

                        <span class="block max-w-full text-xl font-bold text-[#1B365D] dark:text-slate-100">
                            Drop your flight plan here
                        </span>

                        <span class="block max-w-md text-sm leading-6 text-[#4A5568] dark:text-slate-400">
                            Upload one PDF flight plan. Click to browse your files. Maximum size: 25 MB.
                        </span>
                    </div>

                    <span wire:loading.flex wire:target="flightRelease" class="hidden w-full max-w-md flex-col items-center gap-4" role="status" aria-live="polite" aria-atomic="true">
                        <svg class="h-10 w-10 animate-spin text-[#C5A059]" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="4" />
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4Zm2 5.291A7.962 7.962 0 0 1 4 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647Z" />
                        </svg>
                        <span x-show="uploadProgress < 100" class="flex w-full flex-col items-center gap-3">
                            <span class="text-xl font-bold text-[#1B365D] dark:text-slate-100" x-text="`Uploading flight plan… ${uploadProgress}%`">Uploading flight plan…</span>
                            <progress class="h-2 w-full accent-[#C5A059]" max="100" x-bind:value="uploadProgress" aria-label="Flight plan upload progress"></progress>
                        </span>
                        <span x-show="uploadProgress >= 100" x-cloak class="flex flex-col items-center gap-2">
                            <span x-ref="uploadStatus" wire:stream.replace="flight-plan-upload-status" class="text-sm font-semibold text-[#1B365D] dark:text-slate-100">Confirming upload…</span>
                            <span x-ref="processingStatus" wire:stream.replace="flight-plan-progress" class="text-sm text-[#4A5568] dark:text-slate-400">Upload sent. Waiting for confirmation…</span>
                            <span class="text-xs text-[#4A5568] dark:text-slate-400">Large documents and scanned pages may take longer. Keep this page open.</span>
                        </span>
                    </span>
                </label>

                <div class="mt-2 min-h-5 text-center" aria-live="polite">
                    @error('flightRelease')
                        <p class="text-sm font-medium text-red-700 dark:text-red-400">{{ $message }}</p>
                        <x-upload-bug-report :address="$bugReportAddress" class="mt-1" />
                    @enderror

                </div>
            </div>
            @if ($showReplacementUpload)
                <div class="text-center">
                    <x-secondary-button wire:click="extractAnotherFlightPlan" wire:loading.attr="disabled">
                        Back to saved brief
                    </x-secondary-button>
                </div>
            @endif
        </div>
    @else
        <section wire:key="flight-plan-brief-results" class="flex flex-col gap-6">
            @error('flightRelease')
                <div role="alert">
                    <p class="text-sm font-medium text-red-700 dark:text-red-400">{{ $message }}</p>
                    <x-upload-bug-report :address="$bugReportAddress" class="mt-1" />
                </div>
            @enderror
            <x-flight-release.workspace
                :tasks="$tasks"
                :active-task="$activeTaskCase"
                :model="$model"
                :fuel-calculator-url="$fuelCalculatorUrl"
                :flight-plan-key="$flightPlanKey"
            />
        </section>
            @endif
            </div>
        </div>
    </div>
</div>
