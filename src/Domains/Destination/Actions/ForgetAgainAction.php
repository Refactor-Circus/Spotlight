<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use Illuminate\Contracts\Encryption\StringEncrypter;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Channel\Services\TransportManager;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\ForgetsUsers;
use RefactorCircus\Spotlight\Domains\Destination\Exceptions\UserNotForgottenException;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;

/**
 * Asks a destination once more to forget a user, after the pages that were
 * on their way when it was first asked.
 *
 * An Impex action. A destination that cannot be asked, or refuses, throws,
 * so Impex tries again; the exception names the ledger message, never the
 * user.
 */
final class ForgetAgainAction
{
    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly ChannelRegistry $channels,
        private readonly TransportManager $transports,
        private readonly StringEncrypter $encrypter,
    ) {}

    /**
     * @param  string  $user  the encrypted user type and ids
     * @return array{message_id: string|null}
     *
     * @throws UserNotForgottenException
     */
    public function execute(string $destination, string $user, ?string $runId = null): array
    {
        $channel = $this->channels->find($this->destinations->channel($destination));
        $transport = $channel !== null && $channel->isActive() && $this->transports->has($channel->transport)
            ? $this->transports->driver($channel->transport)
            : null;

        if ($channel === null || ! $transport instanceof ForgetsUsers || ! $transport->canForget($channel)) {
            throw UserNotForgottenException::unavailable($destination);
        }

        /** @var array{type: string, ids: list<string>} $who */
        $who = json_decode($this->encrypter->decryptString($user), true, flags: JSON_THROW_ON_ERROR);
        $result = $transport->forget($channel, $who['type'], $who['ids'], ['run_id' => $runId]);

        return $result->forgotten
            ? ['message_id' => $result->messageId]
            : throw UserNotForgottenException::refused($destination, $result->messageId);
    }
}
