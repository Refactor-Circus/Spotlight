<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Support;

use Throwable;

/**
 * Takes secrets out of text a transport records: an error message from an
 * HTTP client or a search client may quote a URL with its userinfo, an
 * Authorization header or the key itself, and the ledger and reported
 * exceptions must hold none of them.
 *
 * Each secret is removed as written and in the base64 forms basic auth
 * sends (`key:` and `key`), and any `user:password@` in a URL is masked.
 */
final class SecretScrubber
{
    public const string MASK = '[redacted]';

    /**
     * @param  list<string>  $secrets
     */
    public static function scrub(string $text, array $secrets): string
    {
        $text = (string) preg_replace('#(\b[a-z][a-z0-9+.-]*://)[^/\s@]+@#i', '$1'.self::MASK.'@', $text);

        foreach ($secrets as $secret) {
            if ($secret === '') {
                continue;
            }

            $text = str_replace([$secret, base64_encode($secret.':'), base64_encode($secret)], self::MASK, $text);
        }

        return $text;
    }

    /**
     * An exception as a recorded error, scrubbed.
     *
     * @param  list<string>  $secrets
     * @return array{message: string, class: string}
     */
    public static function exception(Throwable $e, array $secrets): array
    {
        return ['message' => self::scrub($e->getMessage(), $secrets), 'class' => $e::class];
    }

    /**
     * Scrub every string in a recorded error, at any depth.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>|null  $error
     * @param  list<string>  $secrets
     * @return ($error is null ? null : array<TKey, mixed>)
     */
    public static function error(?array $error, array $secrets): ?array
    {
        if ($error === null) {
            return null;
        }

        foreach ($error as $key => $value) {
            $error[$key] = match (true) {
                is_string($value) => self::scrub($value, $secrets),
                is_array($value) => self::error($value, $secrets),
                default => $value,
            };
        }

        return $error;
    }
}
