<?php

namespace App\Services\CrewBids;

use App\DTOs\BidWindow;
use App\Enums\BidWindowState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class BidWindowStatus
{
    private const int FRESH_MINUTES = 15;

    private const int RETAIN_DAYS = 60;

    /**
     * Keep the status from an authenticated Bid Sheet. A storage failure must not interrupt a portal operation.
     *
     * @param  array{account_matches_input: bool, period: string, fleet: string, window_status: string, ...}  $context
     */
    public function record(array $context): void
    {
        $state = match ($context['window_status']) {
            'Open' => BidWindowState::Open,
            'Closed' => BidWindowState::Closed,
            default => null,
        };
        if (! $context['account_matches_input'] || $state === null) {
            return;
        }

        rescue(fn (): bool => Cache::put(
            $this->key($context['period'], $context['fleet']),
            ['state' => $state->value, 'checked_at' => now()->utc()->toIso8601String()],
            now()->addDays(self::RETAIN_DAYS),
        ));
    }

    public function for(string $period, string $fleet): BidWindow
    {
        $closesAt = $this->closesAt($period);
        $check = Cache::get($this->key($period, $fleet));
        $portalState = is_array($check) ? BidWindowState::tryFrom($check['state'] ?? '') : null;
        $checkedAt = $portalState === null ? null : CarbonImmutable::parse($check['checked_at'])->utc();

        return new BidWindow($this->state($portalState, $checkedAt, $closesAt), $closesAt, $portalState, $checkedAt);
    }

    /** An old check cannot rule out that Kalitta has since opened, closed or extended the window. */
    private function state(?BidWindowState $portalState, ?CarbonImmutable $checkedAt, CarbonImmutable $closesAt): BidWindowState
    {
        $deadlinePassed = $closesAt->isPast();
        if ($portalState !== null && $checkedAt !== null) {
            $checkedAfterDeadline = $checkedAt->gte($closesAt);
            $fresh = $checkedAt->gte(now()->subMinutes(self::FRESH_MINUTES));
            $current = $portalState === BidWindowState::Open
                ? ! $deadlinePassed || ($checkedAfterDeadline && $fresh)
                : $checkedAfterDeadline || $fresh;
            if ($current) {
                return $portalState;
            }
            if ($checkedAfterDeadline && $closesAt->addMonthNoOverflow()->startOfMonth()->isFuture()) {
                return BidWindowState::Unconfirmed;
            }
        }

        return $deadlinePassed ? BidWindowState::Closed : BidWindowState::Unconfirmed;
    }

    /** CBA Section 17.I: bids close no later than 2100Z on the 16th of the month before the bid period. */
    private function closesAt(string $period): CarbonImmutable
    {
        return CarbonImmutable::parse($period.'-01', 'UTC')->subMonthNoOverflow()->setDay(16)->setTime(21, 0);
    }

    private function key(string $period, string $fleet): string
    {
        return 'crew-bids:window:'.$period.':'.$fleet;
    }
}
