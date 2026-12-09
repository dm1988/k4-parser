@props(['loadingLabel'])
<div wire:ignore>
    <p x-show="html === null && !failed" role="status" class="mt-2 text-xs text-slate-500 dark:text-slate-400">{{ $loadingLabel }}</p>
    <button type="button" x-cloak x-show="failed" @click="load()" class="mt-2 min-h-8 rounded text-xs underline focus-visible:ring-2 focus-visible:ring-amber-500">Could not load details. Retry</button>
    <div x-html="html ?? ''"></div>
</div>
