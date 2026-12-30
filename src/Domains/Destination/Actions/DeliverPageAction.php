<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use RefactorCircus\Impex\Domains\Message\Flows\DeliverMessage;
use RefactorCircus\Spotlight\Support\Reentrancy;

/**
 * Sends one page through its channel's transport, with capture off.
 *
 * An Impex action. The page goes from a queued run of its own, after the
 * action that formatted it has ended, so the guard is raised again here: a
 * transport that tracks, or whose client dispatches a tracked event, must
 * not make Spotlight send an event about sending events.
 */
final class DeliverPageAction
{
    public function __construct(
        private readonly DeliverMessage $deliver,
        private readonly Reentrancy $reentrancy,
    ) {}

    /**
     * @return array{message_id: string, status_code: int|null, duration_ms: int|null}
     */
    public function execute(string $messageId): array
    {
        return $this->reentrancy->during(fn (): array => $this->deliver->execute($messageId));
    }
}
