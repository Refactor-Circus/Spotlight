<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Services;

use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\StepStatus;
use RefactorCircus\Impex\Domains\Run\Models\RunStepModel;
use RefactorCircus\Impex\Impex;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\PagesInFlight;
use RefactorCircus\Spotlight\Domains\Destination\Flows\ForgetAgainFlow;

/**
 * Reads from Impex which attempts at a destination's pages are being made,
 * and starts the run that forgets a user again after them.
 *
 * Impex marks a step running before it does its work, so an attempt that
 * read the user's events before they were deleted is either still running
 * here or already over. One that was over only a moment ago counts too: a
 * destination may take a little while before a delete can see what it holds.
 */
final class InFlightPages implements PagesInFlight
{
    /**
     * How long after an attempt what it sent may not be deletable yet.
     */
    public const int LANDING_SECONDS = 60;

    public function __construct(
        private readonly DestinationRegistry $destinations,
        private readonly Impex $impex,
        private readonly StringEncrypter $encrypter,
    ) {}

    public function forgetAfterwards(string $destination, string $userType, array $userIds): bool
    {
        $channel = $this->destinations->channel($destination);
        $attempts = $this->running($channel);

        if ($attempts === [] && ! $this->justLanded($channel)) {
            return false;
        }

        // Encrypted, as a run keeps its arguments and an id may be an email.
        $user = $this->encrypter->encryptString((string) json_encode(['type' => $userType, 'ids' => $userIds], JSON_THROW_ON_ERROR));

        $this->impex->run(ForgetAgainFlow::SLUG, [$destination, $user, $attempts]);

        return true;
    }

    /**
     * Whether every one of these attempts is over: finished, taken over by a
     * later attempt, or past its lease, which is longer than Impex lets a
     * step run.
     *
     * @param  array<string, int>  $attempts
     */
    public function over(array $attempts): bool
    {
        return RunStepModel::query()->useWritePdo()
            ->whereKey(array_keys($attempts))
            ->where('status', StepStatus::Running)
            ->get()
            ->every(fn (RunStepModel $step): bool => $step->attempts !== $attempts[(string) $step->getKey()] || $step->leaseHasLapsed());
    }

    /**
     * The steps now running for the channel's pages, each with the number of
     * its attempt.
     *
     * @return array<string, int>
     */
    private function running(string $channel): array
    {
        $steps = RunStepModel::query()->useWritePdo()->where('status', StepStatus::Running)->get(['id', 'run_id', 'attempts']);
        $runs = [];

        foreach ($steps->pluck('run_id')->unique()->chunk(500) as $ids) {
            $runs += MessageModel::query()->useWritePdo()
                ->whereIn('started_run_id', $ids->values())
                ->where('channel', $channel)
                ->pluck('id', 'started_run_id')
                ->all();
        }

        $attempts = [];

        foreach ($steps as $step) {
            if (isset($runs[$step->run_id])) {
                $attempts[(string) $step->getKey()] = $step->attempts;
            }
        }

        return $attempts;
    }

    private function justLanded(string $channel): bool
    {
        return MessageModel::query()->useWritePdo()
            ->where('channel', $channel)
            ->where('builder', PageBuilder::class)
            ->where('updated_at', '>=', Carbon::now()->subSeconds(self::LANDING_SECONDS))
            ->exists();
    }
}
