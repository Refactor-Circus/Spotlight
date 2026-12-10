<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions\ClientEventTooLargeException;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions\TooManyClientEventsException;

/**
 * The limits on client events that come before validation, shared by
 * `POST /track` and `track-spotlight-event-tool` so both refuse alike: the
 * request size (`spotlight.client.max_bytes`) and the per-user rate limit
 * (`spotlight.client.rate_limit`).
 *
 * The count and depth limits on properties are validation rules, in
 * TrackEventData.
 */
final class ClientLimits
{
    public function __construct(
        private readonly Repository $config,
        private readonly RateLimiter $limiter,
    ) {}

    /**
     * @throws ClientEventTooLargeException when the request is over `client.max_bytes`
     */
    public function ensureFits(int $bytes): void
    {
        $max = $this->config->get('spotlight.client.max_bytes');
        $max = is_numeric($max) ? (int) $max : 32768;

        if ($bytes > $max) {
            throw ClientEventTooLargeException::forBytes($bytes, $max);
        }
    }

    /**
     * Count one attempt by the user, refusing it once the user's window is
     * full.
     *
     * @throws TooManyClientEventsException
     */
    public function hit(Authenticatable $user): void
    {
        $limit = (array) $this->config->get('spotlight.client.rate_limit', []);
        $attempts = is_numeric($limit['attempts'] ?? null) ? max(1, (int) $limit['attempts']) : 60;
        $decay = is_numeric($limit['decay_seconds'] ?? null) ? max(1, (int) $limit['decay_seconds']) : 60;
        $key = $this->key($user);

        if ($this->limiter->tooManyAttempts($key, $attempts)) {
            throw TooManyClientEventsException::retryAfter($this->limiter->availableIn($key));
        }

        $this->limiter->hit($key, $decay);
    }

    private function key(Authenticatable $user): string
    {
        $type = $user instanceof Model ? $user->getMorphClass() : $user::class;
        $id = $user->getAuthIdentifier();

        return 'spotlight:track:'.$type.':'.(is_scalar($id) ? (string) $id : spl_object_id($user));
    }
}
