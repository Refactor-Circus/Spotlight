<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Contracts;

use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;

/**
 * The configured destinations, as another domain may ask about them: their
 * names, each one's formatter and its Impex channel. Forgetting a user
 * (TrackedEvent) depends on this, not on the Destination domain's services
 * (architecture/dependencies).
 *
 * Bound to the `DestinationRegistry` singleton, which
 * `Spotlight::destinations()` returns.
 *
 * @internal not an extension point: a host configures destinations in
 *           `spotlight.destinations` and registers drivers with
 *           `Spotlight::extend()`
 */
interface DestinationsContract
{
    /**
     * The configured destinations' names, in config order.
     *
     * @return list<string>
     */
    public function names(): array;

    /**
     * The destination's formatter, made for it with its name and non-secret
     * options.
     *
     * @throws UnknownDestinationException when no destination of that name is
     *                                     configured, or its driver has no
     *                                     formatter
     */
    public function resolve(string $name): Destination;

    /**
     * The name of the destination's Impex channel.
     */
    public function channel(string $name): string;
}
