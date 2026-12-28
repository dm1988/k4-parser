<?php

return [
    'max_screenshot_uploads' => (int) env('SCHEDULE_MAX_SCREENSHOT_UPLOADS', 5),
    'api' => [
        'token_days' => (int) env('SCHEDULE_API_TOKEN_DAYS', 30),
        'retention_hours' => (int) env('SCHEDULE_API_RETENTION_HOURS', 24),
        'max_active' => (int) env('SCHEDULE_API_MAX_ACTIVE', 3),
        'max_request_bytes' => (int) env('SCHEDULE_API_MAX_REQUEST_BYTES', 18 * 1024 * 1024),
        'max_pdf_pages' => (int) env('SCHEDULE_API_MAX_PDF_PAGES', 5),
        'max_image_pixels' => (int) env('SCHEDULE_API_MAX_IMAGE_PIXELS', 15_000_000),
    ],
    'airline_codes' => [
        'iata' => env('SCHEDULE_AIRLINE_IATA_CODE', 'K4'),
        'icao' => env('SCHEDULE_AIRLINE_ICAO_CODE', 'CKS'),
    ],
    'legality' => [
        'part_117_election' => [
            'government_contract_cargo' => match (env('SCHEDULE_PART_117_GOVERNMENT_CONTRACT_CARGO')) {
                true => true,
                false => false,
                default => null,
            },
            'other_cargo' => match (env('SCHEDULE_PART_117_OTHER_CARGO')) {
                true => true,
                false => false,
                default => null,
            },
        ],
    ],
];
