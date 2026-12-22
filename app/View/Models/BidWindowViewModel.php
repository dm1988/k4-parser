<?php

namespace App\View\Models;

use App\DTOs\BidWindow;
use App\Enums\BidWindowState;

final readonly class BidWindowViewModel
{
    public function __construct(
        public string $state,
        public string $title,
        public string $description,
        public bool $allowsSandbox,
    ) {}

    public static function fromWindow(BidWindow $window): self
    {
        $closesAt = $window->closesAt->format('Y-m-d H:i').' UTC';
        $checkedAt = $window->checkedAt?->format('Y-m-d H:i').' UTC';
        $lastListed = $window->portalState === null ? '' : ' Kalitta last listed it as '.$window->portalState->value.' at '.$checkedAt.'.';

        return match ($window->state) {
            BidWindowState::Open => new self('open', 'Bid window open',
                'Kalitta listed this window as open at '.$checkedAt.'. The contract deadline is '.$closesAt.'.', false),
            BidWindowState::Closed => new self('closed', 'Bid window closed',
                $window->confirmedByPortal()
                    ? 'Kalitta listed this window as closed at '.$checkedAt.'. You can’t submit this bid to Kalitta now.'
                    : 'The contract deadline was '.$closesAt.'. Refresh from K4 to confirm the window’s current status.'.$lastListed, true),
            BidWindowState::Unconfirmed => new self('unconfirmed', 'Bid window not confirmed',
                'Check K4 for the window’s current status. The contract deadline '.($window->closesAt->isPast() ? 'was ' : 'is ').$closesAt.'.'.$lastListed, true),
        };
    }
}
