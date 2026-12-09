<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Support;

use Illuminate\Support\Str;

/**
 * The correlation id every event tracked in one request (or job, or
 * command) shares, stored in its `context.correlation_id`.
 *
 * The `spotlight.correlate` middleware sets it from a valid incoming
 * `X-Correlation-Id` or a new uuid, and echoes it in the response. Outside a
 * correlated request a uuid is made on first use. Bound scoped, so each
 * request and queued job starts with its own.
 */
final class Correlation
{
    public const string HEADER = 'X-Correlation-Id';

    private ?string $id = null;

    public function id(): string
    {
        return $this->id ??= (string) Str::uuid();
    }

    /**
     * Use the given id for the rest of the request.
     */
    public function use(string $id): void
    {
        $this->id = $id;
    }
}
