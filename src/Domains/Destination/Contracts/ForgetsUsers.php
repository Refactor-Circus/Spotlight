<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Contracts;

use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Spotlight\Domains\Destination\Data\ForgetResult;

/**
 * A transport that can ask its destination to forget a user: delete or
 * suppress everything sent for them (D-017).
 *
 * `spotlight:forget` asks every destination whose transport implements this
 * and can forget on its channel; the others are listed as not supported.
 * The request is recorded in Impex's ledger on the channel. Unlike a send it
 * is not queued: whoever asked is told what each destination answered.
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
     * key, and wait for its answer. The transport records the request in
     * the ledger itself. A refusal is a failed result, not an exception.
     *
     * @param  array{run_id?: string|null, step_id?: string|null}  $links
     */
    public function forget(ChannelConfig $channel, string $userType, string $userKey, array $links = []): ForgetResult;
}
