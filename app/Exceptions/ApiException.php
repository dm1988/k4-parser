<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** A request error with a code from the published API contract. */
class ApiException extends HttpException
{
    /** @param array<string, string> $headers */
    public function __construct(int $statusCode, public readonly string $errorCode, string $message, array $headers = [])
    {
        parent::__construct($statusCode, $message, headers: $headers);
    }
}
