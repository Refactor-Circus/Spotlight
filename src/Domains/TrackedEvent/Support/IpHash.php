<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Support;

/**
 * The caller's ip as stored when `spotlight.context.hash_ip` is on: an HMAC
 * keyed by the application key, never the raw address (D-014).
 *
 * An unkeyed hash of an ip can be reversed by trying every address, so the
 * key matters. Rotating APP_KEY changes every later hash.
 */
final class IpHash
{
    /**
     * @param  string  $appKey  The application key as configured (`app.key`),
     *                          with or without its `base64:` prefix.
     */
    public static function make(string $ip, string $appKey): string
    {
        return hash_hmac('sha256', $ip, self::key($appKey));
    }

    private static function key(string $appKey): string
    {
        if (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);

            if ($decoded !== false) {
                return $decoded;
            }
        }

        return $appKey;
    }
}
