<?php

return [
    'max_screenshot_uploads' => (int) env('SCHEDULE_MAX_SCREENSHOT_UPLOADS', 5),
    'airline_codes' => [
        'iata' => env('SCHEDULE_AIRLINE_IATA_CODE', 'K4'),
        'icao' => env('SCHEDULE_AIRLINE_ICAO_CODE', 'CKS'),
    ],
];
