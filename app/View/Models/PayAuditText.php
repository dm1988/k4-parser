<?php

namespace App\View\Models;

/**
 * Removes internal delivery labels that audits saved by earlier versions carry in their
 * explanations, so a reopened run reads like a current one. The saved payload is unchanged.
 */
final class PayAuditText
{
    private const REPLACEMENTS = [
        '/\s*\(checkpoint \d+\)/i' => '',
        '/\s*Arrives with checkpoint \d+\./i' => ', so it is not calculated yet.',
        '/Money rules arrive with the gross bridge\./' => 'Money amounts are not calculated yet.',
    ];

    public static function plain(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return str_replace('., so', ', so', (string) preg_replace(array_keys(self::REPLACEMENTS), array_values(self::REPLACEMENTS), $text));
    }
}
