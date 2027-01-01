<?php

/**
 * Parses "name:value,name:value". The names only identify each client to people.
 *
 * @return array<string, string>
 */
$clients = static function (?string $list): array {
    $clients = [];

    foreach (explode(',', (string) $list) as $entry) {
        [$name, $value] = array_map(trim(...), [...explode(':', $entry, 2), '']);

        if ($name !== '' && $value !== '') {
            $clients[$name] = $value;
        }
    }

    return $clients;
};

return [
    /*
     * Clients allowed to call /api/v1/airports/lookup. Remove an entry to revoke that client.
     * With both lists empty, every request is refused.
     */
    'lookup' => [
        'certificate_serials' => $clients(env('AIRPORT_LOOKUP_CERTIFICATE_SERIALS')),
        'token_hashes' => $clients(env('AIRPORT_LOOKUP_TOKEN_HASHES')),
    ],
];
