<?php

namespace App\Services\Schedule\Validity;

final class ScheduleEventKey
{
    /**
     * Identify an event by its source content, so the key survives filtering, caching and new download IDs.
     *
     * @param  array<string, mixed>  $event
     */
    public static function for(array $event): string
    {
        return substr(hash('sha256', implode('|', [
            $event['type'] ?? '',
            $event['title'] ?? '',
            $event['start'] ?? '',
            $event['end'] ?? '',
        ])), 0, 16);
    }
}
