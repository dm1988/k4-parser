<?php

return [
    'crew_bids' => [
        'enabled' => env('FEATURES_CREW_BIDS_ENABLED', true),
    ],
    'flight_release' => [
        'enabled' => env('FEATURES_FLIGHT_RELEASE_ENABLED', true),
        'for_all_users' => env('FEATURES_FLIGHT_RELEASE_FOR_ALL_USERS', false),
    ],
    'schedule_extractor' => [
        'enabled' => env('FEATURES_SCHEDULE_EXTRACTOR_ENABLED', env('FEATURES_SCHEDULE_PARSER_ENABLED', true)),
        'for_all_users' => env('FEATURES_SCHEDULE_EXTRACTOR_FOR_ALL_USERS', env('FEATURES_SCHEDULE_PARSER_FOR_ALL_USERS', true)),
        'duty_export_for_all_users' => env('FEATURES_SCHEDULE_EXTRACTOR_DUTY_EXPORT_FOR_ALL_USERS', env('FEATURES_SCHEDULE_PARSER_DUTY_EXPORT_FOR_ALL_USERS', false)),
    ],
    'pilot_schedule' => [
        'enabled' => env('FEATURES_PILOT_SCHEDULE_ENABLED', true),
        'for_all_users' => env('FEATURES_PILOT_SCHEDULE_FOR_ALL_USERS', false),
    ],
    'pilot_logbook' => [
        'enabled' => env('FEATURES_PILOT_LOGBOOK_ENABLED', true),
    ],
    'pay_audit' => [
        'enabled' => env('FEATURES_PAY_AUDIT_ENABLED', true),
        'for_all_users' => env('FEATURES_PAY_AUDIT_FOR_ALL_USERS', false),
    ],
];
