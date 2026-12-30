<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Transports;

use Illuminate\Contracts\Container\Container;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\ForgetsUsers;
use RefactorCircus\Spotlight\Domains\Destination\Data\ForgetResult;
use RefactorCircus\Spotlight\Domains\Destination\Support\SecretScrubber;
use RefactorCircus\Stretch\Domains\Connection\Contracts\ClientContract;
use RefactorCircus\Stretch\Domains\Connection\Services\ElasticsearchClient;
use RefactorCircus\Stretch\Domains\Connection\Services\ElasticsearchManager;
use Throwable;

/**
 * The `elasticsearch` transport: sends a page's operations in one Stretch
 * bulk() call into the channel's `index` option, on its `connection` (the
 * Stretch connection; the default when unset).
 *
 * A bulk call that throws or answers with item errors is a failed result,
 * never an exception, so Impex retries the page; the documents' `_id` is the
 * event uuid, so a retry overwrites rather than duplicates. Connection
 * userinfo in an error is masked before Impex records it, and what
 * Elasticsearch says about a document is recorded by its type and field only:
 * its reasons quote the document's values.
 *
 * It can also forget a user (D-017): it deletes their documents by query.
 */
final class ElasticsearchTransport implements ForgetsUsers, Transport
{
    /**
     * How many refused documents a failed result quotes.
     */
    private const int QUOTED_ERRORS = 5;

    public function __construct(
        private readonly Container $container,
        private readonly MessageRecorder $recorder,
    ) {}

    /**
     * Whether the channel can forget users: it needs the `index` option.
     */
    public function canForget(ChannelConfig $channel): bool
    {
        return $this->string($channel->option('index')) !== null;
    }

    /**
     * Documents carry the stored key only.
     */
    public function userIds(ChannelConfig $channel, string $userType, string $userKey): array
    {
        return [$userKey];
    }

    /**
     * Delete the user's documents from the index: one Stretch
     * deleteByQuery() on both `userType` and `userId`, as EventDocument sends
     * them, so another user type's user with the same key keeps theirs.
     * Recorded in Impex's ledger on the channel. Each field matches mapped
     * as a keyword or as text with a `.keyword` subfield, as dynamic mapping
     * makes it. Shard failures or a thrown exception are a failed result.
     */
    public function forget(ChannelConfig $channel, string $userType, array $userIds, array $links = []): ForgetResult
    {
        $index = $this->index($channel);
        $connection = $this->string($channel->option('connection'));
        $body = ['query' => ['bool' => ['filter' => [
            $this->keywordTerms('userId', $userIds),
            $this->keywordTerms('userType', [$userType]),
        ]]]];
        $startedAt = microtime(true);
        $error = null;

        try {
            $result = $this->client($connection)->deleteByQuery(['index' => $index, 'conflicts' => 'proceed', 'body' => $body]);
            $failures = is_array($result['failures'] ?? null) ? $result['failures'] : [];

            if ($failures !== []) {
                $error = [
                    'message' => sprintf('Elasticsearch failed to delete the user\'s documents on %d shards.', count($failures)),
                    'failures' => array_slice($failures, 0, self::QUOTED_ERRORS),
                ];
            }
        } catch (Throwable $e) {
            $error = ['message' => $e->getMessage(), 'class' => $e::class];
        }

        $error = SecretScrubber::error($error, []);

        $recorded = $this->recorder->record(
            direction: Direction::Outbound,
            channel: $channel->name,
            transport: 'elasticsearch',
            endpoint: sprintf('elasticsearch://%s/%s/_delete_by_query', $connection ?? 'default', $index),
            body: (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            method: 'POST',
            runId: $links['run_id'] ?? null,
            stepId: $links['step_id'] ?? null,
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            error: $error,
        );

        return $error === null
            ? ForgetResult::forgotten((string) $recorded->getKey())
            : ForgetResult::failed($error, (string) $recorded->getKey());
    }

    /**
     * The index the page goes to. A channel without one is refused before
     * anything is recorded.
     */
    public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
    {
        return sprintf('elasticsearch://%s/%s/_bulk', $this->string($channel->option('connection')) ?? 'default', $this->index($channel));
    }

    public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
    {
        try {
            $index = $this->index($channel);
            $operations = $this->operations($message->body ?? '');
            $error = $operations === []
                ? null
                : $this->refusals($this->client($this->string($channel->option('connection')))->bulk(['index' => $index, 'body' => $operations]));
        } catch (ChannelUnavailableException $e) {
            // The channel's own setup: trying again cannot help.
            return TransportResult::failed($e, method: 'POST');
        } catch (Throwable $e) {
            return TransportResult::failed($this->failure($e), method: 'POST');
        }

        return $error === null
            ? TransportResult::sent(method: 'POST')
            : TransportResult::failed(SecretScrubber::error($error, []), method: 'POST');
    }

    /**
     * An exact match on a field mapped as a keyword, or as text with a
     * `.keyword` subfield.
     *
     * @param  list<string>  $values
     * @return array{bool: array{should: list<array{terms: array<string, list<string>>}>, minimum_should_match: int}}
     */
    private function keywordTerms(string $field, array $values): array
    {
        return ['bool' => [
            'should' => [
                ['terms' => [$field => $values]],
                ['terms' => [$field.'.keyword' => $values]],
            ],
            'minimum_should_match' => 1,
        ]];
    }

    /**
     * The bulk operations of a page: `{"operations": [...]}`.
     *
     * @return list<mixed>
     */
    private function operations(string $body): array
    {
        $page = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        $operations = is_array($page) ? ($page['operations'] ?? null) : null;

        return is_array($operations) ? array_values($operations) : [];
    }

    /**
     * The documents Elasticsearch refused, as a recorded error, or null when
     * it took them all.
     *
     * @param  array<array-key, mixed>  $result
     * @return array<string, mixed>|null
     */
    private function refusals(array $result): ?array
    {
        if (($result['errors'] ?? false) !== true) {
            return null;
        }

        $items = is_array($result['items'] ?? null) ? $result['items'] : [];
        $refused = [];

        foreach ($items as $item) {
            $operation = is_array($item) ? reset($item) : null;

            if (is_array($operation) && isset($operation['error'])) {
                $refused[] = ['_id' => $operation['_id'] ?? null, 'status' => $operation['status'] ?? null, ...$this->refusal($operation['error'])];
            }
        }

        return [
            'message' => sprintf('Elasticsearch refused %d of the page\'s documents.', count($refused)),
            'items' => array_slice($refused, 0, self::QUOTED_ERRORS),
        ];
    }

    /**
     * Why a document was refused, without the values its reason quotes.
     *
     * @return array{type: string|null, field: string|null}
     */
    private function refusal(mixed $error): array
    {
        $type = is_array($error) ? ($error['type'] ?? null) : null;
        $reason = is_array($error) ? ($error['reason'] ?? null) : $error;

        return [
            'type' => is_string($type) ? $type : null,
            'field' => is_string($reason) && preg_match('/field \[([\w.@-]+)\]/', $reason, $field) === 1 ? $field[1] : null,
        ];
    }

    /**
     * An exception as a recorded error. An answer from Elasticsearch may
     * quote the request, so only its status and error types are kept; a
     * failed connection says what it says.
     *
     * @return array<string, mixed>
     */
    private function failure(Throwable $e): array
    {
        if ($e->getCode() < 400) {
            return SecretScrubber::exception($e, []);
        }

        preg_match_all('/"type"\s*:\s*"([a-z_]+)"/', $e->getMessage(), $types);

        return [
            'message' => sprintf('Elasticsearch answered %d%s.', $e->getCode(), $types[1] === [] ? '' : ' ('.implode(', ', array_unique($types[1])).')'),
            'class' => $e::class,
        ];
    }

    /**
     * The bound client for the default connection, which a test may fake,
     * or one built on the named Stretch connection.
     */
    private function client(?string $connection): ClientContract
    {
        $manager = $this->container->bound('elasticsearch.manager') ? $this->container->make('elasticsearch.manager') : null;

        if ($connection === null || ! $manager instanceof ElasticsearchManager || $connection === $manager->getDefaultConnection()) {
            return $this->container->make(ClientContract::class);
        }

        return new ElasticsearchClient($manager->connection($connection));
    }

    /**
     * @throws ChannelUnavailableException when the channel names no index
     */
    private function index(ChannelConfig $channel): string
    {
        return $this->string($channel->option('index'))
            ?? throw ChannelUnavailableException::missingOption($channel->name, 'index');
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
