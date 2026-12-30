<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Transports;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\ForgetsUsers;
use RefactorCircus\Spotlight\Domains\Destination\Data\ForgetResult;
use RefactorCircus\Spotlight\Domains\Destination\Formatters\SegmentFormatter;
use RefactorCircus\Spotlight\Domains\Destination\Support\SecretScrubber;
use stdClass;
use Throwable;

/**
 * The `segment` transport: POSTs a page to Segment's `/v1/batch`, with basic
 * auth from the channel's `write_key` credential.
 *
 * A page larger than Segment's 500 KB is split across requests, sent in
 * order; the first that fails stops the page, and the page is sent again
 * whole on retry (Segment drops repeats by messageId). Any answer outside
 * 2xx is a failed result with its status code, never an exception, so Impex
 * retries the page, unless Segment refused the page itself. Impex records
 * the page once, whatever the number of requests, with what this reports:
 * the write key and the Authorization header are never in it.
 *
 * It can also forget a user (D-017), through Segment's Public API, when the
 * destination has a `regulations_token` and a `workspace`.
 */
final class SegmentTransport implements ForgetsUsers, Transport
{
    public const string ENDPOINT = 'https://api.segment.io/v1/batch';

    /**
     * The Public API's endpoint for regulations of the token's workspace.
     */
    public const string REGULATIONS_ENDPOINT = 'https://api.segmentapis.com/regulations';

    /**
     * Stop collecting the user's data and delete what Segment holds.
     */
    public const string REGULATION = 'SUPPRESS_WITH_DELETE';

    /**
     * The answers that refuse the page itself, which sending it again cannot
     * change: as Impex's own http transport.
     */
    private const array REFUSED = [400, 413, 415, 422];

    public function __construct(
        private readonly Http $http,
        private readonly MessageRecorder $recorder,
        private readonly Config $config,
    ) {}

    /**
     * Whether the channel can ask Segment to forget users: it needs a
     * Public API `regulations_token` credential and the `workspace` option.
     */
    public function canForget(ChannelConfig $channel): bool
    {
        return $this->secret($channel, 'regulations_token') !== null && $this->workspace($channel) !== null;
    }

    /**
     * Ask Segment to suppress and delete the user: a `SUPPRESS_WITH_DELETE`
     * regulation, POSTed to the Public API with the `regulations_token`.
     *
     * The user is named by every userId the formatter may have sent them
     * under: their `user_key` attribute, when the destination sets one and
     * the user still exists, and their stored key. The request is recorded
     * in Impex's ledger on the channel, without the token. Any answer
     * outside 2xx is a failed result with its status code.
     *
     * Segment's regulations name userIds only, with no user type: when two
     * user types share a key, forgetting one also forgets the other's data
     * at Segment. `spotlight:forget` says so whenever a Segment destination
     * forgot a user; a `user_key` that is unique across user types (such as
     * an email) avoids it.
     */
    public function forget(ChannelConfig $channel, string $userType, string $userKey, array $links = []): ForgetResult
    {
        $token = $this->secret($channel, 'regulations_token');
        $body = $this->encode([
            'regulationType' => self::REGULATION,
            'subjectType' => 'USER_ID',
            'subjectIds' => $this->subjectIds($channel, $userType, $userKey),
        ]);
        $startedAt = microtime(true);
        $status = null;
        $error = null;
        $response = null;

        try {
            if ($token === null || $this->workspace($channel) === null) {
                $error = ['message' => sprintf('The channel [%s] cannot forget users. Set regulations_token and workspace on the destination.', $channel->name)];
            } else {
                $answer = $this->withTimeouts($this->http->withToken($token))
                    ->withBody($body, 'application/json')
                    ->post(self::REGULATIONS_ENDPOINT);
                $status = $answer->status();
                $response = $this->preview($answer);

                if (! $answer->successful()) {
                    $error = ['message' => sprintf('Segment answered %d.', $status), 'response' => $response];
                }
            }
        } catch (Throwable $e) {
            $error = ['message' => $e->getMessage(), 'class' => $e::class];
        }

        $error = SecretScrubber::error($error, $this->secrets($channel));

        $recorded = $this->recorder->record(
            direction: Direction::Outbound,
            channel: $channel->name,
            transport: 'segment',
            endpoint: self::REGULATIONS_ENDPOINT,
            body: $body,
            method: 'POST',
            statusCode: $status,
            runId: $links['run_id'] ?? null,
            stepId: $links['step_id'] ?? null,
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            error: $error,
        );

        return $error === null
            ? ForgetResult::forgotten((string) $recorded->getKey(), $status)
            : ForgetResult::failed($error, (string) $recorded->getKey(), $status);
    }

    /**
     * Where the page goes, as the ledger shows it.
     */
    public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
    {
        return SecretScrubber::scrub($message->endpoint ?? self::ENDPOINT, $this->secrets($channel));
    }

    public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
    {
        $writeKey = $this->secret($channel, 'write_key');
        $secrets = $this->secrets($channel);
        $status = null;
        $response = null;

        try {
            foreach ($this->requests($message->body ?? '') as $request) {
                if ($writeKey === null) {
                    return TransportResult::failed(
                        sprintf('The channel [%s] has no write_key credential. Set write_key on the destination.', $channel->name),
                        retryable: false,
                        method: 'POST',
                    );
                }

                $answer = $this->post($message->endpoint ?? self::ENDPOINT, $writeKey, $request);
                $status = $answer->status();
                $preview = $this->preview($answer);
                $response = $preview === null ? null : SecretScrubber::scrub($preview, $secrets);

                if (! $answer->successful()) {
                    return TransportResult::failed(
                        sprintf('Segment answered %d.', $status),
                        $status,
                        $response,
                        retryable: ! in_array($status, self::REFUSED, true),
                        method: 'POST',
                    );
                }
            }
        } catch (Throwable $e) {
            return TransportResult::failed(SecretScrubber::exception($e, $secrets), method: 'POST');
        }

        return TransportResult::sent($status, $response, method: 'POST');
    }

    /**
     * The page's request bodies, each under Segment's 500 KB. A page with no
     * calls sends nothing; a body that is not a batch goes as it is. Decoded
     * as objects, so an empty `{}` is sent back as `{}`.
     *
     * @return list<string>
     */
    private function requests(string $body): array
    {
        $page = json_decode($body);

        if (! $page instanceof stdClass || ! isset($page->batch) || ! is_array($page->batch)) {
            return [$body];
        }

        $calls = array_values($page->batch);

        if ($calls === []) {
            return [];
        }

        $envelope = clone $page;
        $envelope->batch = [];
        $overhead = strlen($this->encode($envelope));

        $requests = [];
        $chunk = [];
        $size = $overhead;

        foreach ($calls as $call) {
            $bytes = strlen($this->encode($call)) + 1;

            if ($chunk !== [] && $size + $bytes > SegmentFormatter::REQUEST_BYTES) {
                $requests[] = $this->request($envelope, $chunk);
                $chunk = [];
                $size = $overhead;
            }

            $chunk[] = $call;
            $size += $bytes;
        }

        $requests[] = $this->request($envelope, $chunk);

        return $requests;
    }

    /**
     * @param  list<mixed>  $calls
     */
    private function request(stdClass $envelope, array $calls): string
    {
        $request = clone $envelope;
        $request->batch = $calls;

        return $this->encode($request);
    }

    private function post(string $url, string $writeKey, string $body): Response
    {
        return $this->withTimeouts($this->http->withBasicAuth($writeKey, ''))
            ->withBody($body, 'application/json')
            ->post($url);
    }

    /**
     * A JSON request with Impex's outbound timeouts.
     */
    private function withTimeouts(PendingRequest $request): PendingRequest
    {
        $timeout = $this->config->get('impex.outbound.timeout', 10);
        $connectTimeout = $this->config->get('impex.outbound.connect_timeout', 10);

        return $request
            ->acceptJson()
            ->timeout(is_numeric($timeout) ? (int) $timeout : 10)
            ->connectTimeout(is_numeric($connectTimeout) ? (int) $connectTimeout : 10);
    }

    private function secret(ChannelConfig $channel, string $key): ?string
    {
        $value = $channel->credentials[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Every credential of the channel, none of which may be recorded.
     *
     * @return list<string>
     */
    private function secrets(ChannelConfig $channel): array
    {
        return array_values(array_filter($channel->credentials, is_string(...)));
    }

    private function workspace(ChannelConfig $channel): ?string
    {
        $workspace = $channel->option('workspace');

        return is_string($workspace) && $workspace !== '' ? $workspace : null;
    }

    /**
     * Every userId the user may have been sent to Segment under: the
     * `user_key` attribute of the user, while they exist, and the stored
     * key, as SegmentFormatter falls back to it.
     *
     * @return list<string>
     */
    private function subjectIds(ChannelConfig $channel, string $userType, string $userKey): array
    {
        $attribute = $channel->option('user_key');

        if (! is_string($attribute) || $attribute === '') {
            return [$userKey];
        }

        $class = $this->userModel($userType);
        $user = $class === null ? null : $class::query()->find($userKey);
        $value = $user instanceof Model ? $user->getAttribute($attribute) : null;

        return is_scalar($value) && (string) $value !== '' && (string) $value !== $userKey
            ? [(string) $value, $userKey]
            : [$userKey];
    }

    /**
     * The Eloquent model a stored user type names: through the morph map, or
     * a model class already loaded. The type comes from the caller, so an
     * unknown class name is never autoloaded; null when it names no model.
     *
     * @return class-string<Model>|null
     */
    private function userModel(string $userType): ?string
    {
        $mapped = Relation::getMorphedModel($userType);
        $class = $mapped ?? $userType;

        if ($mapped === null && ! class_exists($class, false)) {
            return null;
        }

        return is_subclass_of($class, Model::class) ? $class : null;
    }

    private function preview(Response $response): ?string
    {
        $body = $response->body();

        if ($body === '') {
            return null;
        }

        $length = $this->config->get('impex.messages.preview_bytes', 2048);

        return mb_strcut($body, 0, is_numeric($length) ? (int) $length : 2048);
    }

    private function encode(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
