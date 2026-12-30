<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use RefactorCircus\Impex\Domains\Message\Exceptions\MessageRefusedException;
use RefactorCircus\Impex\Domains\Message\Flows\DeliverMessage;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Spotlight\Domains\Destination\Services\PageBuilder;
use RefactorCircus\Spotlight\Support\Reentrancy;

/**
 * Sends one page through its channel's transport, with capture off.
 *
 * An Impex action. The page goes from a queued run of its own, after the
 * action that handed it over has ended, so the guard is raised here: a
 * formatter or transport that tracks, or whose client dispatches a tracked event, must
 * not make Spotlight send an event about sending events.
 *
 * Only a page PageBuilder builds is sent. A page kept by Spotlight 4 holds
 * the events themselves, perhaps of a user forgotten since.
 */
final class DeliverPageAction
{
    public function __construct(
        private readonly DeliverMessage $deliver,
        private readonly Reentrancy $reentrancy,
    ) {}

    /**
     * @return array{message_id: string, status_code: int|null, duration_ms: int|null}
     *
     * @throws MessageRefusedException when the message is not a page of event ids
     */
    public function execute(string $messageId): array
    {
        $message = MessageModel::query()->find($messageId);

        if ($message instanceof MessageModel && $message->builder !== PageBuilder::class) {
            throw MessageRefusedException::because('This message is not a page of event ids, so it may hold events deleted since and is not sent. Send stored events again with spotlight:replay.');
        }

        return $this->reentrancy->during(fn (): array => $this->deliver->execute($messageId));
    }
}
