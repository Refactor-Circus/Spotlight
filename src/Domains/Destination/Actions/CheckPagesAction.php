<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Spotlight\Domains\Destination\Exceptions\PageNotSentException;
use RefactorCircus\Spotlight\Domains\Destination\Services\DeliveryPages;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;

/**
 * Whether every page a delivery run handed over has arrived.
 *
 * An Impex action, so a replayed drive reads the same answer back. A page
 * that failed for good fails the run, but only once no other page is on its
 * way: the next run sends the whole window again, and must not overlap one
 * still being sent.
 */
final class CheckPagesAction
{
    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly DeliveryPages $pages,
    ) {}

    /**
     * @return bool false while a page is still on its way
     *
     * @throws PageNotSentException when a page did not arrive and is no longer being sent
     */
    public function execute(string $destination, string $runId): bool
    {
        $channel = $this->destinations->channel($destination);

        if ($this->pages->underway($runId, $channel)) {
            return false;
        }

        $failed = $this->pages->failed($runId, $channel);

        return $failed instanceof MessageModel ? throw PageNotSentException::forMessage($destination, $failed) : true;
    }
}
