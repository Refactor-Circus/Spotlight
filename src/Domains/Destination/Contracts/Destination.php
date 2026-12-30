<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Contracts;

use Illuminate\Support\Collection;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * A destination's formatter: it turns one page of tracked events into the
 * message sent through the destination's Impex channel, `spotlight.{name}`.
 *
 * Register your own with `Spotlight::extend('name', YourFormatter::class)`
 * and a transport of the same name with `Impex::transports()->extend()`;
 * a destination whose `driver` is that name then uses both. Spotlight makes
 * the formatter through the container for each destination, passing the
 * destination's name as `$destination` and its non-secret settings as
 * `$options` to a constructor that takes them. Secrets (`write_key`,
 * `regulations_token`) are never passed: they reach the transport only, in
 * the channel's credentials.
 *
 * It is called each time the page is sent, a retry included, with the events
 * stored at that moment; what it returns is sent and never stored. An
 * exception fails the attempt and its text is recorded in Impex, so keep
 * event data out of it. The message's idempotency key and links are ignored.
 */
interface Destination
{
    /**
     * One page of tracked events, in id order, as one message.
     *
     * An event the destination cannot take is skipped and reported, never
     * thrown, so the rest of its page is still sent.
     *
     * @param  Collection<int, TrackedEventModel>  $events
     */
    public function format(Collection $events): OutboundMessage;

    /**
     * The destination's size limits in bytes, null for none: `event_bytes`,
     * the largest event it accepts (a larger one is skipped and reported),
     * and `request_bytes`, the largest request its transport sends (a
     * larger page is split across requests).
     *
     * @return array{event_bytes: int|null, request_bytes: int|null}
     */
    public function limits(): array;
}
