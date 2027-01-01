<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows a client whose certificate nginx verified, or one that sends a known bearer token.
 *
 * Nginx passes SSL_CLIENT_VERIFY and SSL_CLIENT_SERIAL as FastCGI parameters. Request headers
 * always arrive with an HTTP_ prefix, so a client cannot set them.
 */
class EnsureKnownAirportClient
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->hasKnownCertificate($request) && ! $this->hasKnownToken($request)) {
            return response()->json(['message' => 'This client is not allowed to look up airports.'], 403);
        }

        return $next($request);
    }

    private function hasKnownCertificate(Request $request): bool
    {
        $serial = $request->server('SSL_CLIENT_SERIAL');

        return $request->server('SSL_CLIENT_VERIFY') === 'SUCCESS'
            && is_string($serial)
            && in_array(strtoupper($serial), array_map(strtoupper(...), config('airports.lookup.certificate_serials')), true);
    }

    private function hasKnownToken(Request $request): bool
    {
        $token = $request->bearerToken();

        if ($token === null || $token === '') {
            return false;
        }

        $hash = hash('sha256', $token);

        foreach (config('airports.lookup.token_hashes') as $knownHash) {
            if (hash_equals(strtolower($knownHash), $hash)) {
                return true;
            }
        }

        return false;
    }
}
