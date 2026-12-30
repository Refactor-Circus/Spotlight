<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Actions;

use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Channel\Services\TransportManager;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\DestinationsContract;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\ForgetsUsers;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\PagesInFlight;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgetUserData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgottenUser;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgettingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgottenActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;
use RefactorCircus\Spotlight\Support\Tables;
use Throwable;

/**
 * Forget a user (D-017): delete every tracked event they did, then ask each
 * destination to forget them too.
 *
 * Their rows go 1000 a statement, each in its own transaction, so a user
 * with a long history never holds one long lock. Then each destination is
 * asked through its Impex channel, as Impex resolves it (a stored channel
 * of the same name wins): when the channel's transport implements
 * ForgetsUsers and is configured to forget, it sends the request and
 * records it in Impex's ledger on the channel. The others are reported as
 * not supported. A destination that fails, or whose channel is paused, is
 * reported as failed, and the exception, if any, is reported; it never
 * undoes the local delete.
 *
 * Every destination is resolved first, so one with an unknown driver is
 * refused before anything is deleted.
 *
 * The order is what keeps a page being sent meanwhile from leaving their
 * events at a destination. Impex holds a page as event ids, and its events
 * are read when it is sent, so once the rows are gone no attempt begun later
 * has them. An attempt begun before that may still land after the
 * destination is asked: while there may be one, a second request is queued
 * for when it is over (PagesInFlight), before the first is made.
 */
final class ForgetUserAction extends Action
{
    /**
     * How many rows one delete statement removes.
     */
    public const int CHUNK = 1000;

    public function __construct(
        private readonly DestinationsContract $destinations,
        private readonly ChannelRegistry $channels,
        private readonly TransportManager $transports,
        private readonly PagesInFlight $pages,
    ) {}

    /**
     * @throws UnknownDestinationException before anything is deleted
     */
    protected function handle(ForgetUserData $data): ForgottenUser
    {
        UserForgettingActionEvent::dispatch($data);

        $result = $this->perform($data);

        UserForgottenActionEvent::dispatch($result);

        return $result;
    }

    private function perform(ForgetUserData $data): ForgottenUser
    {
        $names = $this->destinations->names();

        foreach ($names as $name) {
            $this->destinations->resolve($name);
        }

        $deleted = $this->deleteEvents($data);
        $outcomes = [];

        foreach ($names as $name) {
            $outcomes[$name] = $this->forgetAt($name, $data);
        }

        return new ForgottenUser($data->userType, $data->userId, $deleted, $outcomes);
    }

    private function deleteEvents(ForgetUserData $data): int
    {
        $deleted = 0;

        do {
            $chunk = Tables::db()->transaction(fn (): int => (int) TrackedEventModel::query()
                ->where('user_type', $data->userType)
                ->where('user_id', $data->userId)
                ->limit(self::CHUNK)
                ->delete());

            $deleted += $chunk;
        } while ($chunk >= self::CHUNK);

        return $deleted;
    }

    /**
     * Ask one destination to forget the user, through its Impex channel.
     */
    private function forgetAt(string $destination, ForgetUserData $data): string
    {
        $channel = $this->channels->find($this->destinations->channel($destination));

        // A channel paused in Impex, or one naming no transport Impex has,
        // cannot be asked now: a failure to see to, not a lack of support.
        if ($channel === null || ! $channel->isActive() || ! $this->transports->has($channel->transport)) {
            return ForgottenUser::FAILED;
        }

        $transport = $this->transports->driver($channel->transport);

        if (! $transport instanceof ForgetsUsers || ! $transport->canForget($channel)) {
            return ForgottenUser::NOT_SUPPORTED;
        }

        try {
            $userIds = $transport->userIds($channel, $data->userType, $data->userId);
            $this->pages->forgetAfterwards($destination, $data->userType, $userIds);
            $result = $transport->forget($channel, $data->userType, $userIds);
        } catch (Throwable $e) {
            report($e);

            return ForgottenUser::FAILED;
        }

        return $result->forgotten ? ForgottenUser::FORGOTTEN : ForgottenUser::FAILED;
    }
}
