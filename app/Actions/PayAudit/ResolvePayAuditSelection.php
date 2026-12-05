<?php

namespace App\Actions\PayAudit;

use App\Enums\CompensationContext;
use App\Enums\PayAuditSelectionMode;
use App\Services\PayAudit\PayAuditSelection;
use App\Services\PayAudit\PayPeriodCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates the pilot's date choice. A payroll month resolves the admin's published bounds; exact
 * dates are a personal inclusive UTC range. The actuals cutoff defaults to the last selected day
 * or today, whichever is earlier.
 */
class ResolvePayAuditSelection
{
    /** The longest exact-date range a single audit covers. */
    public const MAX_DAYS = 366;

    public function __construct(private PayPeriodCatalog $catalog) {}

    /**
     * @param  array<string, mixed>  $input  `mode`, `month`, `from`, `to`, and `cutoff`.
     *
     * @throws ValidationException
     */
    public function handle(array $input, CompensationContext $context = CompensationContext::Kalitta): PayAuditSelection
    {
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $input = array_map(static fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value), $input);
        $validated = Validator::make($input, [
            'mode' => ['required', Rule::enum(PayAuditSelectionMode::class)],
            'month' => ['nullable', 'required_if:mode,payroll_month', 'regex:/\A\d{4}-(0[1-9]|1[0-2])\z/'],
            'from' => ['nullable', 'required_if:mode,exact_dates', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_if:mode,exact_dates', 'date_format:Y-m-d', 'after_or_equal:from'],
            'cutoff' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()],
        ], [
            'month.required_if' => 'Choose a payroll month.',
            'month.regex' => 'Choose a payroll month from the list.',
            'from.required_if' => 'Enter the first day.',
            'to.required_if' => 'Enter the last day.',
            'to.after_or_equal' => 'The last day must be on or after the first day.',
            'cutoff.before_or_equal' => 'The actuals cutoff cannot be in the future.',
        ])->validate();

        $mode = PayAuditSelectionMode::from($validated['mode']);
        $month = null;

        if ($mode === PayAuditSelectionMode::PayrollMonth) {
            $month = $this->catalog->month($context, (string) $validated['month']);

            if ($month === null) {
                throw ValidationException::withMessages(['month' => 'That payroll month is not published. Choose another month, or use exact dates.']);
            }

            [$from, $to] = [$month->starts_on, $month->ends_on];
        } else {
            $from = CarbonImmutable::parse((string) $validated['from'], 'UTC')->startOfDay();
            $to = CarbonImmutable::parse((string) $validated['to'], 'UTC')->startOfDay();

            if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
                throw ValidationException::withMessages(['to' => 'Choose a range of '.self::MAX_DAYS.' days or fewer.']);
            }
        }

        $cutoff = isset($validated['cutoff']) ? CarbonImmutable::parse((string) $validated['cutoff'], 'UTC')->startOfDay() : $to->min($today);

        return new PayAuditSelection($context, $mode, $from, $to, $cutoff, $month);
    }
}
