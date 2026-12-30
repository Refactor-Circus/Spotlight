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
     * Every id the user stored as this morph type and key may have been sent
     * under, for `forget()`. Read while the user may still exist, since the
     * request can be repeated after they are gone.
     *
     * @return list<string>
     */
    public function userIds(ChannelConfig $channel, string $userType, string $userKey): array;

    /**
     * Ask the destination to forget the user of this morph type, known to it
     * by these ids, and wait for its answer. The transport records the request in
     * the ledger itself. A refusal is a failed result, not an exception.
     *
     * It may be asked twice for one user: again once a page that was being
     * sent the first time has landed.
     *
     * @param  list<string>  $userIds
     * @param  array{run_id?: string|null, step_id?: string|null}  $links
     */
    public function forget(ChannelConfig $channel, string $userType, array $userIds, array $links = []): ForgetResult;
}
