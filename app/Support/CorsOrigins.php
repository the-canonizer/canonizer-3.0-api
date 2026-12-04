<?php

namespace App\Support;

/**
 * Builds the CORS allow-list for config/cors.php from two comma-separated env values.
 */
final class CorsOrigins
{
    /**
     * Used when neither env key is set. Keep at least two origins: with exactly one allowed origin
     * the underlying CORS library echoes it to every caller instead of omitting the header.
     */
    public const DEFAULT = ['http://localhost:4000', 'https://canonizer.com'];

    public static function parse(?string $primary, ?string $specific): array
    {
        $origins = [];
        foreach ([$primary, $specific] as $list) {
            foreach (explode(',', (string) $list) as $origin) {
                $origin = trim($origin);
                if ($origin !== '' && !in_array($origin, $origins, true)) {
                    $origins[] = $origin;
                }
            }
        }

        return $origins === [] ? self::DEFAULT : $origins;
    }
}
