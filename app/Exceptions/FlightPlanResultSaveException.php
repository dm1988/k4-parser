<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class FlightPlanResultSaveException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('We could not save that flight plan brief. Please try again.', previous: $previous);
    }
}
