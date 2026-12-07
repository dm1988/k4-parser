@props(['compact' => false])

<span wire:loading.flex wire:target="flightRelease" role="status" aria-live="polite" aria-atomic="true"
    @class([
        'hidden w-full items-center',
        'max-w-md flex-col gap-4' => ! $compact,
        'mb-4 gap-3 rounded-lg border border-[#1B365D]/15 bg-[#F8F9FA] p-3 dark:border-slate-700 dark:bg-slate-800/60' => $compact,
    ])>
    <svg @class(['shrink-0 animate-spin text-[#C5A059]', 'h-10 w-10' => ! $compact, 'h-6 w-6' => $compact]) viewBox="0 0 24 24" aria-hidden="true">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" fill="none" stroke-width="4" />
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4Zm2 5.291A7.962 7.962 0 0 1 4 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647Z" />
    </svg>
    <span x-show="uploadProgress < 100" @class(['flex min-w-0 flex-1 flex-col gap-2', 'w-full items-center' => ! $compact])>
        <span class="font-semibold text-[#1B365D] dark:text-slate-100" x-text="`Uploading flight plan… ${uploadProgress}%`">Uploading flight plan…</span>
        <progress class="h-2 w-full accent-[#C5A059]" max="100" x-bind:value="uploadProgress" aria-label="Flight plan upload progress"></progress>
    </span>
    <span x-show="uploadProgress >= 100" x-cloak @class(['flex min-w-0 flex-col gap-1', 'items-center' => ! $compact])>
        <span x-ref="uploadStatus" wire:stream.replace="flight-plan-upload-status" class="text-sm font-semibold text-[#1B365D] dark:text-slate-100">Confirming upload…</span>
        <span x-ref="processingStatus" wire:stream.replace="flight-plan-progress" class="text-sm text-[#4A5568] dark:text-slate-400">Upload sent. Waiting for confirmation…</span>
        <span class="text-xs text-[#4A5568] dark:text-slate-400">Large documents and scanned pages may take longer. Keep this page open.</span>
    </span>
</span>
