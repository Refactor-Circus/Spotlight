<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Transports;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\Receipt;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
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
 * 2xx is a failed receipt with its status code, never an exception, so
 * Impex retries the page. The page is recorded once in Impex's ledger,
 * whatever the number of requests, and neither the write key nor the
 * Authorization header is ever recorded.
 */
final class SegmentTransport implements Transport
{
    public const string ENDPOINT = 'https://api.segment.io/v1/batch';

    public function __construct(
        private readonly Http $http,
        private readonly MessageRecorder $recorder,
        private readonly Config $config,
    ) {}

    public function send(ChannelConfig $channel, OutboundMessage $message): Receipt
    {
        $url = $message->endpoint ?? self::ENDPOINT;
        $body = $message->body ?? '';
        $writeKey = $this->secret($channel, 'write_key');
        $startedAt = microtime(true);
        $status = null;
        $error = null;
        $response = null;

        try {
            foreach ($this->requests($body) as $request) {
                if ($writeKey === null) {
                    $error = ['message' => sprintf('The channel [%s] has no write_key credential. Set write_key on the destination.', $channel->name)];

                    break;
                }

                $answer = $this->post($url, $writeKey, $request);
                $status = $answer->status();
                $response = $this->preview($answer);

                if (! $answer->successful()) {
                    $error = ['message' => sprintf('Segment answered %d.', $status), 'response' => $response];

                    break;
                }
            }
        } catch (Throwable $e) {
            $error = ['message' => $e->getMessage(), 'class' => $e::class];
        }

        $secrets = $writeKey === null ? [] : [$writeKey];
        $error = SecretScrubber::error($error, $secrets);

        $recorded = $this->recorder->record(
            direction: Direction::Outbound,
            channel: $channel->name,
            transport: 'segment',
            endpoint: SecretScrubber::scrub($url, $secrets),
            body: $body,
            method: 'POST',
            statusCode: $status,
            runId: $message->link('run_id'),
            stepId: $message->link('step_id'),
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            error: $error,
            deliveryId: $message->link('delivery_id'),
        );

        return new Receipt(
            successful: $error === null,
            messageId: (string) $recorded->getKey(),
            statusCode: $status,
            durationMs: $recorded->duration_ms,
            error: $error,
            response: $response === null ? null : SecretScrubber::scrub($response, $secrets),
        );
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
        $timeout = $this->config->get('impex.outbound.timeout', 10);
        $connectTimeout = $this->config->get('impex.outbound.connect_timeout', 10);

        return $this->http
            ->withBasicAuth($writeKey, '')
            ->acceptJson()
            ->timeout(is_numeric($timeout) ? (int) $timeout : 10)
            ->connectTimeout(is_numeric($connectTimeout) ? (int) $connectTimeout : 10)
            ->withBody($body, 'application/json')
            ->post($url);
    }

    private function secret(ChannelConfig $channel, string $key): ?string
    {
        $value = $channel->credentials[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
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
