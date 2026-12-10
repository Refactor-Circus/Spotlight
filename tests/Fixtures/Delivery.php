<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures;

use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Facades\Impex;
use RefactorCircus\Spotlight\Domains\Destination\Flows\DeliverFlow;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;

/**
 * Shared setup for the delivery tests: a Segment destination whose
 * requests are recorded, and readers for what each run sent.
 */
final class Delivery
{
    public const string SEGMENT_URL = 'https://api.segment.io/v1/batch';

    /**
     * Configure a Segment destination (plus any others) and answer its
     * requests: 200 while `$up` holds true, else 500.
     *
     * @param  array<string, mixed>  $segment  extra keys for the destination
     * @param  array<string, mixed>  $others  more destinations, by name
     */
    public static function segment(array $segment = [], array $others = [], bool &$up = true): void
    {
        Destinations::configure([
            'segment' => ['driver' => 'segment', 'write_key' => 'wk_delivery_test', ...$segment],
            ...$others,
        ]);

        Http::fake([self::SEGMENT_URL => function () use (&$up): mixed {
            return $up ? Http::response(['success' => true]) : Http::response(['error' => 'down'], 500);
        }]);
    }

    /**
     * Start a live run for the destination, as the schedule does, but with
     * no idempotency key: each call is a new run.
     */
    public static function run(string $destination): RunModel
    {
        return Impex::run(DeliverFlow::SLUG, [$destination]);
    }

    /**
     * The destination's delivered position; 0 when it has none yet.
     */
    public static function position(string $destination): int
    {
        return DestinationCursorModel::query()->find($destination)->position ?? 0;
    }

    /**
     * The uuids of the events each Segment request carried, one list per
     * request, in the order they were sent.
     *
     * @return list<list<string>>
     */
    public static function sentPages(): array
    {
        return array_values(array_map(
            function (array $pair): array {
                [$request] = $pair;
                $batch = $request->data()['batch'] ?? [];

                return array_values(array_map(
                    fn (mixed $call): string => is_array($call) && is_string($call['messageId'] ?? null) ? $call['messageId'] : '',
                    is_array($batch) ? $batch : [],
                ));
            },
            Http::recorded(fn (Request $request, ?Response $response): bool => $request->url() === self::SEGMENT_URL)->all(),
        ));
    }

    /**
     * Every uuid Segment was sent, in order.
     *
     * @return list<string>
     */
    public static function sent(): array
    {
        return array_merge([], ...self::sentPages());
    }
}
