<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures;

use Illuminate\Support\Collection;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Facades\Impex;
use RefactorCircus\Impex\Support\Tables as ImpexTables;
use RefactorCircus\Spotlight\Database\Factories\TrackedEventFactory;
use RefactorCircus\Spotlight\Domains\Destination\DestinationServiceProvider;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * Shared setup for the destination tests.
 */
final class Destinations
{
    /**
     * Configure `spotlight.destinations` and boot the Destination domain
     * again, as a host's published config is read when it boots. The
     * channels merged for the destinations configured before are taken out
     * of `impex.channels` first, as a fresh process would not have them;
     * a channel the test defined there itself stays.
     *
     * @param  array<string, mixed>  $destinations
     */
    public static function configure(array $destinations): void
    {
        $merged = app(DestinationRegistry::class)->channels();
        $channels = (array) config('impex.channels', []);

        config()->set('impex.channels', array_filter(
            $channels,
            fn (mixed $channel, int|string $name): bool => ($merged[$name] ?? null) !== $channel,
            ARRAY_FILTER_USE_BOTH,
        ));

        config()->set('spotlight.destinations', $destinations);

        app()->register(DestinationServiceProvider::class, force: true);
    }

    /**
     * Stored tracked events, in id order.
     *
     * @param  array<string, mixed>  $attributes
     * @return Collection<int, TrackedEventModel>
     */
    public static function events(int $count = 1, array $attributes = []): Collection
    {
        return collect(TrackedEventFactory::new()->count($count)->create($attributes)->all())->values();
    }

    /**
     * Format a page with the destination's formatter and send it through
     * its Impex channel, as a delivery run does, on the sync queue. Answers
     * with the ledger message, which holds what came of it.
     *
     * @param  Collection<int, TrackedEventModel>  $events
     */
    public static function send(string $destination, Collection $events, ?string $runId = null): MessageModel
    {
        $registry = app(DestinationRegistry::class);
        $message = $registry->resolve($destination)->format($events);

        if ($runId !== null) {
            $message = new OutboundMessage(
                body: $message->body,
                headers: $message->headers,
                endpoint: $message->endpoint,
                method: $message->method,
                id: $message->id,
                idempotencyKey: $message->idempotencyKey,
                links: ['run_id' => $runId],
            );
        }

        config()->set('queue.default', 'sync');

        return MessageModel::query()->findOrFail(Impex::send($registry->channel($destination), $message)->messageId);
    }

    /**
     * An Impex run for a page's links to point at, as a delivery run's do.
     */
    public static function run(): string
    {
        $run = (new RunModel)->forceFill([
            'flow' => 'spotlight-deliver',
            'flow_class' => 'App\\Flows\\ExampleFlow',
            'status' => RunStatus::Running,
            'trigger' => RunTrigger::Code,
            'input' => ['value' => []],
        ]);
        $run->save();

        return (string) $run->getKey();
    }

    /**
     * The ledger messages recorded on a destination's channel, oldest first.
     *
     * @return list<MessageModel>
     */
    public static function ledger(string $destination): array
    {
        return array_values(MessageModel::query()
            ->where('channel', DestinationRegistry::CHANNEL_PREFIX.$destination)
            ->orderBy('created_at')
            ->get()
            ->all());
    }

    /**
     * Every row Impex keeps of messages and the runs that sent them, as the
     * database holds it, to prove a value never reached any column.
     */
    public static function rawLedger(): string
    {
        $db = MessageModel::query()->getConnection();

        return (string) json_encode(array_map(
            fn (string $table): array => $db->table(ImpexTables::name($table))->get()->all(),
            ['messages', 'runs', 'run_steps', 'artifacts'],
        ), JSON_UNESCAPED_SLASHES);
    }
}
