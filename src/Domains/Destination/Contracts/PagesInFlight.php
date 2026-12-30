<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Contracts;

/**
 * What forgetting a user (TrackedEvent) needs to know about pages being sent
 * as it happens.
 *
 * @internal not an extension point
 */
interface PagesInFlight
{
    /**
     * Make sure a page on its way to the destination right now cannot leave
     * the user's events there: when there may be one, queue a second request
     * to forget them, made once it has landed.
     *
     * Call it after the user's events are deleted, so any attempt begun later
     * is built without them, and before the destination is asked the first
     * time, so a page that lands in between is covered by one or the other.
     *
     * @param  list<string>  $userIds
     * @return bool whether a second request was queued
     */
    public function forgetAfterwards(string $destination, string $userType, array $userIds): bool;
}
