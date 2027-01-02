<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Actions;

use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Channel\Services\TransportManager;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\DestinationsContract;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\ForgetsUsers;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgetUserData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgottenUser;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgettingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgettingFailedActionEvent;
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
 * Impex's ledger and batch tables are not edited: the ledger may hold a
 * failed page's body under the default `failures` body policy, and is
 * pruned by Impex's own retention.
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
    ) {}

    /**
     * @throws UnknownDestinationException before anything is deleted
     */
    protected function handle(ForgetUserData $data): ForgottenUser
    {
        UserForgettingActionEvent::dispatch($data);

        try {
            $result = $this->perform($data);
        } catch (Throwable $exception) {
            UserForgettingFailedActionEvent::dispatch($exception, $data);

            throw $exception;
        }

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
            $receipt = $transport->forget($channel, $data->userType, $data->userId);
        } catch (Throwable $e) {
            report($e);

            return ForgottenUser::FAILED;
        }

        return $receipt->successful ? ForgottenUser::FORGOTTEN : ForgottenUser::FAILED;
    }
}
