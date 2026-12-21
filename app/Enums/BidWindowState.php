<?php

namespace App\Enums;

enum BidWindowState: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Unconfirmed = 'unconfirmed';
}
