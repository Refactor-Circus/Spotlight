<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Contracts;

use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\Receipt;

/**
 * A transport that can ask its destination to forget a user: delete or
 * suppress everything sent for them (D-017).
 *
 * `spotlight:forget` asks every destination whose transport implements this
 * and can forget on its channel; the others are listed as not supported.
 * Like a send, the request is recorded in Impex's ledger on the channel.
 */
interface ForgetsUsers
{
    /**
     * Whether the channel is configured to forget users, for example
     * Segment only with a `regulations_token` and a `workspace`.
     */
    public function canForget(ChannelConfig $channel): bool;

    /**
     * Ask the destination to forget the user stored as this morph type and
     * key, recorded in the ledger. A refusal is a failed receipt, not an
     * exception.
     *
     * @param  array{run_id?: string|null, step_id?: string|null}  $links
     */
    public function forget(ChannelConfig $channel, string $userType, string $userKey, array $links = []): Receipt;
}
