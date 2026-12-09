@props(['status'])

<span {{ $attributes->class([
    'inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset',
    'bg-amber-50 text-amber-900 ring-amber-600/30 dark:bg-amber-950 dark:text-amber-200 dark:ring-amber-500/40' => $status === \App\Enums\PayAuditTaskStatus::NeedsInput,
    'bg-[#C5A059]/10 text-[#0B0E14] ring-[#C5A059]/60 dark:bg-amber-900/30 dark:text-amber-100 dark:ring-amber-700/60' => $status === \App\Enums\PayAuditTaskStatus::NeedsReview,
    'bg-emerald-50 text-emerald-900 ring-emerald-600/20 dark:bg-emerald-950 dark:text-emerald-200 dark:ring-emerald-500/30' => $status === \App\Enums\PayAuditTaskStatus::Complete,
    'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600' => in_array($status, [\App\Enums\PayAuditTaskStatus::Unsupported, \App\Enums\PayAuditTaskStatus::NotApplicable], true),
    'bg-white text-[#1B365D] ring-[#1B365D]/25 dark:bg-slate-900 dark:text-slate-200 dark:ring-slate-600' => $status === \App\Enums\PayAuditTaskStatus::IfApplicable,
]) }} data-task-status="{{ $status->value }}">{{ $status->label() }}</span>
