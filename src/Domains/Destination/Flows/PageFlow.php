<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Flows;

use RefactorCircus\Impex\Domains\Flow\Support\Flow;
use RefactorCircus\Spotlight\Domains\Destination\Actions\DeliverPageAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\PageArrivedAction;

/**
 * `spotlight-page`: the flow of every destination's channel, one run per
 * page.
 *
 * It delivers the page, retried as the channel says, and only then says that
 * the page has arrived. A page that never gets across fails this run, and
 * the delivery run finds it so.
 *
 * It takes no argument on purpose: a run keeps its arguments, and the page
 * holds event data, which only the ledger may hold, under the channel's body
 * policy.
 */
final class PageFlow extends Flow
{
    public const string SLUG = 'spotlight-page';

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        /** @var array<string, mixed> $sent */
        $sent = $this->deliver(DeliverPageAction::class)->run();

        $this->action(PageArrivedAction::class, (string) $this->messageId())->tries(3)->run();

        return $sent;
    }
}
