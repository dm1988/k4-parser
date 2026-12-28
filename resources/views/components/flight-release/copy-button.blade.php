@props([
    'target',
    'label',
    'status',
    'text' => null,
    'compact' => false,
])

<button
    type="button"
    data-copy-target="{{ $target }}"
    data-copy-label="{{ $label }}"
    data-copy-status="{{ $status }}"
    @class([
        'inline-flex touch-manipulation items-center justify-center rounded-md transition pointer-coarse:min-h-11 pointer-coarse:min-w-11',
        'h-8 w-8 shrink-0 border border-[#1B365D]/10 bg-[#F8F9FA] text-[#1B365D] hover:bg-[#eef0f3] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700' => $compact,
        'gap-2 border border-[#1B365D]/10 bg-white px-3 py-1.5 text-xs font-semibold text-[#1B365D] hover:bg-[#eef0f3] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700' => ! $compact,
    ])
>
    <x-heroicon-o-document-duplicate @class([
        'h-4 w-4',
    ]) />

    @if ($text)
        <span>{{ $text }}</span>
    @else
        <span class="sr-only">Copy {{ strtolower($label) }}</span>
    @endif
</button>
