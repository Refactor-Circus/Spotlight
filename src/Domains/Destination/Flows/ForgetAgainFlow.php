<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Flows;

use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Domains\Flow\Support\Flow;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ForgetAgainAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\PagesLandedAction;
use RefactorCircus\Spotlight\Domains\Destination\Services\InFlightPages;

/**
 * `spotlight-forget-again`: asks a destination a second time to forget a
 * user, because a page with their events may have been on the wire the first
 * time.
 *
 * It waits, holding no worker, until every attempt that was being made is
 * over, gives what it sent time to become deletable, and asks. An attempt
 * made since is built without the user, so once is enough.
 */
final class ForgetAgainFlow extends Flow
{
    public const string SLUG = 'spotlight-forget-again';

    /**
     * @param  string  $user  the user's type and ids, encrypted
     * @param  array<string, int>  $attempts  the attempts to wait for, by step id
     */
    public function handle(string $destination, string $user, array $attempts): mixed
    {
        while ($this->action(PagesLandedAction::class, $attempts)->run() !== true) {
            $this->sleepUntil(Carbon::now()->addSeconds(InFlightPages::LANDING_SECONDS));
        }

        $this->sleepUntil(Carbon::now()->addSeconds(InFlightPages::LANDING_SECONDS));

        return $this->action(ForgetAgainAction::class, $destination, $user, (string) $this->context()->run->getKey())
            ->tries(5)
            ->backoff([60, 300, 900, 3600])
            ->run();
    }
}
