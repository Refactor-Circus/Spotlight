<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Support;

/**
 * Strips secrets from an event's properties before they are stored.
 *
 * A key is dropped, at any depth, when it names a secret. Keys are matched
 * case-insensitively on their words, split from snake, kebab and camel
 * case (`discountCode` is `discount code`):
 *
 * - the short words (`pan`, `code`, `cvv`, `cvc`, `ssn`) match a whole
 *   word only, so `company`, `expand` and `postcode` are kept;
 * - the longer ones match anywhere in the key, so `access_token` and
 *   `passwordConfirmation` are dropped;
 * - the configured keys (`spotlight.redact`) match a whole run of words, so
 *   `email` drops `customerEmail` but keeps `emails_sent`.
 *
 * Values that are neither scalars nor arrays become their type
 * (`get_debug_type()`); null is kept. Levels deeper than `maxDepth` are
 * dropped, not stored: top-level keys are depth 1.
 *
 * Redaction is by key only: a secret inside a value is stored as it is.
 */
final readonly class Redactor
{
    /**
     * Secret words matched as whole words: as substrings they would catch
     * ordinary keys such as `company`, `expand` and `postcode`.
     *
     * @var list<string>
     */
    public const array WHOLE_WORDS = ['pan', 'code', 'cvv', 'cvc', 'ssn'];

    /**
     * Secret words matched anywhere in the key.
     *
     * @var list<string>
     */
    public const array SUBSTRINGS = [
        'password',
        'token',
        'secret',
        'card_number',
        'iban',
        'credential',
        'authorization',
        'api_key',
        'private_key',
    ];

    /**
     * The configured keys, each as its list of words.
     *
     * @var list<list<string>>
     */
    private array $keys;

    /**
     * @param  list<string>  $keys  Extra keys to drop (`spotlight.redact`).
     * @param  int  $maxDepth  The deepest level kept; deeper levels are dropped.
     */
    public function __construct(
        array $keys = [],
        private int $maxDepth = 5,
    ) {
        $this->keys = array_values(array_filter(array_map(self::words(...), $keys), fn (array $words): bool => $words !== []));
    }

    /**
     * @param  array<array-key, mixed>  $properties
     * @return array<array-key, mixed>
     */
    public function redact(array $properties): array
    {
        return $this->level($properties, 1);
    }

    /**
     * A key's lowercase words: `X-API-Key` is ['x', 'api', 'key'].
     *
     * @return list<string>
     */
    public static function words(string $key): array
    {
        // Split camel case (`discountCode`) and runs of capitals (`APIKey`).
        $key = (string) preg_replace(['/([a-z0-9])([A-Z])/', '/([A-Z]+)([A-Z][a-z])/'], '$1 $2', $key);

        return array_map(strtolower(...), preg_split('/[^A-Za-z0-9]+/', $key, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * Whether a key names a secret.
     */
    public function secret(string $key): bool
    {
        $words = self::words($key);

        if ($words === []) {
            return false;
        }

        if (array_intersect($words, self::WHOLE_WORDS) !== []) {
            return true;
        }

        $joined = implode('', $words);

        foreach (self::SUBSTRINGS as $secret) {
            if (str_contains($joined, str_replace('_', '', $secret))) {
                return true;
            }
        }

        foreach ($this->keys as $configured) {
            if (self::containsRun($words, $configured)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function level(array $values, int $depth): array
    {
        if ($depth > $this->maxDepth) {
            return [];
        }

        $kept = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && $this->secret($key)) {
                continue;
            }

            $kept[$key] = match (true) {
                is_array($value) => $this->level($value, $depth + 1),
                $value === null, is_scalar($value) => $value,
                default => get_debug_type($value),
            };
        }

        return $kept;
    }

    /**
     * Whether `$run` appears in `$words` as consecutive words.
     *
     * @param  list<string>  $words
     * @param  list<string>  $run
     */
    private static function containsRun(array $words, array $run): bool
    {
        $length = count($run);

        for ($start = 0; $start + $length <= count($words); $start++) {
            if (array_slice($words, $start, $length) === $run) {
                return true;
            }
        }

        return false;
    }
}
