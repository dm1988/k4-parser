<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Renders every API failure in the contract's error envelope, without internal details. */
class ApiExceptionRenderer
{
    public function render(Throwable $throwable): ?JsonResponse
    {
        if ($throwable instanceof HttpResponseException) {
            return null;
        }

        $status = match (true) {
            $throwable instanceof ValidationException => 422,
            $throwable instanceof AuthenticationException => 401,
            $throwable instanceof HttpExceptionInterface => $throwable->getStatusCode(),
            default => 500,
        };
        [$code, $message] = $throwable instanceof ApiException
            ? [$throwable->errorCode, $throwable->getMessage()]
            : $this->describe($status);

        if ($throwable instanceof ValidationException) {
            // The app shows only this message, so it names the first problem rather than a generic failure.
            $message = $throwable->validator->errors()->first() ?: $message;
        }

        return response()->json(
            ['error' => [
                'code' => $code,
                'message' => $message,
                'details' => $throwable instanceof ValidationException ? $throwable->errors() : null,
            ]],
            $status,
            [
                ...($throwable instanceof HttpExceptionInterface ? $throwable->getHeaders() : []),
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    /** @return array{string, string} */
    private function describe(int $status): array
    {
        return match ($status) {
            401 => ['unauthenticated', 'Sign in to continue.'],
            403 => ['access_denied', 'This account cannot use schedule extraction.'],
            404 => ['not_found', 'The requested resource was not found.'],
            405 => ['method_not_allowed', 'This method is not supported here.'],
            413 => ['payload_too_large', 'The upload is too large.'],
            422 => ['validation_failed', 'The submitted data is invalid.'],
            429 => ['rate_limited', 'Too many requests. Try again shortly.'],
            503 => ['service_unavailable', 'The service is temporarily unavailable. Try again later.'],
            default => $status < 500
                ? ['request_failed', 'The request could not be completed.']
                : ['server_error', 'Something went wrong. Try again later.'],
        };
    }
}
