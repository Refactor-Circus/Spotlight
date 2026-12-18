<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures;

use RefactorCircus\Stretch\Domains\Connection\Contracts\ClientContract;
use Throwable;

/**
 * Stands in for Stretch's Elasticsearch client in every test, so no test
 * reaches a real cluster. It records each call with its arguments and
 * answers with a queued response (or throws a queued exception), falling
 * back to an empty, successful answer.
 *
 *     $client = app(ClientContract::class);
 *     $client->respond('bulk', ['errors' => true, 'items' => [...]]);
 *     // ... deliver a page ...
 *     expect($client->calls('bulk'))->toHaveCount(1);
 */
final class RecordingStretchClient implements ClientContract
{
    /**
     * Answers for calls that have nothing queued.
     *
     * @var array<string, array<string, mixed>|bool>
     */
    private const array DEFAULTS = [
        'bulk' => ['took' => 0, 'errors' => false, 'items' => []],
        'deleteByQuery' => ['deleted' => 0, 'failures' => []],
        'indexExists' => false,
        'indexTemplateExists' => false,
    ];

    /**
     * Every call, in order.
     *
     * @var list<array{method: string, arguments: list<mixed>}>
     */
    private array $calls = [];

    /**
     * Queued answers per method, used first in, first out.
     *
     * @var array<string, list<array<string, mixed>|bool|Throwable>>
     */
    private array $responses = [];

    /**
     * Queue answers for a method: an array or bool is returned, a Throwable thrown.
     *
     * @param  array<string, mixed>|bool|Throwable  ...$responses
     */
    public function respond(string $method, array|bool|Throwable ...$responses): self
    {
        $this->responses[$method] = [...($this->responses[$method] ?? []), ...array_values($responses)];

        return $this;
    }

    /**
     * The argument lists of every call to a method, or every call when no method is given.
     *
     * @return list<list<mixed>>|list<array{method: string, arguments: list<mixed>}>
     */
    public function calls(?string $method = null): array
    {
        if ($method === null) {
            return $this->calls;
        }

        return array_values(array_map(
            fn (array $call): array => $call['arguments'],
            array_filter($this->calls, fn (array $call): bool => $call['method'] === $method),
        ));
    }

    public function search(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function index(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function update(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function delete(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function deleteByQuery(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function bulk(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function indices(): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function getMapping(string $index): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function indexExists(string $index): bool
    {
        return $this->check(__FUNCTION__, func_get_args());
    }

    public function createIndex(string $index, array $settings = []): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function deleteIndex(string $index): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function health(): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function get(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function msearch(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function count(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function updateByQuery(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function openPointInTime(string $index, string $keepAlive): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function closePointInTime(string $id): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function analyze(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function explain(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function termvectors(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function scroll(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function clearScroll(array $params): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function putSynonym(string $id, array $synonymsSet, array $options = []): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function getSynonym(string $id, array $options = []): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function deleteSynonym(string $id): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function getSynonymsSets(array $options = []): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function putSynonymRule(string $setId, string $ruleId, array $rule, array $options = []): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function getSynonymRule(string $setId, string $ruleId): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function deleteSynonymRule(string $setId, string $ruleId, array $options = []): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function esql(string $query, array $options = [], ?int $timeoutMs = null): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function inference(string $inferenceId, string|array $input, ?string $taskType = null, array $body = [], ?string $timeout = null): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function aliasTargets(string $alias): array
    {
        return array_values(array_filter($this->answer(__FUNCTION__, func_get_args()), is_string(...)));
    }

    public function putIndexTemplate(string $name, array $body): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function getIndexTemplate(string $name): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function indexTemplateExists(string $name): bool
    {
        return $this->check(__FUNCTION__, func_get_args());
    }

    public function deleteIndexTemplate(string $name): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function putPipeline(string $id, array $body): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function getPipeline(string $id): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function deletePipeline(string $id): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function fieldCaps(string $index, array $fields): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function putInferenceEndpoint(string $inferenceId, string $taskType, array $body): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function getInferenceEndpoint(string $inferenceId): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function deleteInferenceEndpoint(string $inferenceId): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function getTrainedModelStats(string $modelId): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function putMapping(string $index, array $mapping): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function reindex(string $source, string $dest, array $options = []): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function updateAliases(array $actions): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    public function getTask(string $id): array
    {
        return $this->answer(__FUNCTION__, func_get_args());
    }

    /**
     * @param  list<mixed>  $arguments
     * @return array<string, mixed>
     */
    private function answer(string $method, array $arguments): array
    {
        $response = $this->record($method, $arguments) ?? [];

        return is_array($response) ? $response : [];
    }

    /**
     * @param  list<mixed>  $arguments
     */
    private function check(string $method, array $arguments): bool
    {
        return $this->record($method, $arguments) === true;
    }

    /**
     * Record the call, then hand back its queued answer or the default.
     *
     * @param  list<mixed>  $arguments
     * @return array<string, mixed>|bool|null
     *
     * @throws Throwable
     */
    private function record(string $method, array $arguments): array|bool|null
    {
        $this->calls[] = ['method' => $method, 'arguments' => $arguments];

        if (($this->responses[$method] ?? []) === []) {
            return self::DEFAULTS[$method] ?? null;
        }

        $response = array_shift($this->responses[$method]);

        if ($response instanceof Throwable) {
            throw $response;
        }

        return $response;
    }
}
