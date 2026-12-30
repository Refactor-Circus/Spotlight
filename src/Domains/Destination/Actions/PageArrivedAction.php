<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Spotlight\Domains\Destination\Flows\DeliverFlow;
use RefactorCircus\Spotlight\Domains\Destination\Services\DeliveryPages;

/**
 * Wakes the delivery run a page belongs to, once the page has arrived and no
 * other page of the run is still on its way.
 *
 * An Impex action, recorded after the page's delivery. While the run is
 * still handing pages over there is nobody to wake: it looks for itself when
 * it is done.
 */
final class PageArrivedAction
{
    public function __construct(
        private readonly DeliveryPages $pages,
        private readonly Impex $impex,
    ) {}

    /**
     * @return bool whether the delivery run was woken
     */
    public function execute(string $messageId): bool
    {
        $message = MessageModel::query()->find($messageId);
        $run = $message?->run_id === null ? null : RunModel::query()->find($message->run_id);

        if ($message === null || ! $run instanceof RunModel || $run->flow !== DeliverFlow::SLUG) {
            return false;
        }

        $runId = (string) $run->getKey();

        if (! $this->pages->allHandedOver($runId) || $this->pages->underway($runId, $message->channel)) {
            return false;
        }

        return $this->impex->signalIfRunning($run, DeliverFlow::PAGES_ARRIVED);
    }
}
