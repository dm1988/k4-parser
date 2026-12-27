<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Token-Only Authentication
    |--------------------------------------------------------------------------
    |
    | The API is used by the Crew Compass iPhone app alone, which sends a bearer
    | token. No browser domain is stateful and no session guard is consulted, so
    | a web session can never authenticate an API request.
    |
    */

    'stateful' => [],

    'guard' => [],

    'routes' => false,

    /*
    |--------------------------------------------------------------------------
    | Expiration and Prefix
    |--------------------------------------------------------------------------
    |
    | Each token stores its own expiry; see "api.token_days" in the schedule
    | configuration. The prefix lets secret scanners recognize a leaked token.
    |
    */

    'expiration' => null,

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),

];
