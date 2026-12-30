<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Transports;

use Illuminate\Log\LogManager;
use Illuminate\Support\Str;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Spotlight\Domains\Destination\Support\SecretScrubber;
use Throwable;

/**
 * The `log` transport: writes a page to the log channel named by the
 * channel's `channel` option (the default log channel when unset), as one
 * info entry with the page as its `payload`. Useful to see what a
 * destination would receive.
 */
final class LogTransport implements Transport
{
    public function __construct(private readonly LogManager $log) {}

    public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
    {
        return 'log://'.($this->channel($channel) ?? 'default');
    }

    public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
    {
        try {
            $this->log->channel($this->channel($channel))->info(
                sprintf('Spotlight sent a page through [%s].', $channel->name),
                ['payload' => json_decode($message->body ?? '', true, flags: JSON_THROW_ON_ERROR)],
            );
        } catch (Throwable $e) {
            // A log channel may post elsewhere, and its error quote the URL.
            $error = SecretScrubber::exception($e, []);

            // Monolog quotes the record it could not write, the page included.
            return TransportResult::failed([...$error, 'message' => trim(Str::before($error['message'], 'The exception occurred while attempting to log'))]);
        }

        return TransportResult::sent();
    }

    private function channel(ChannelConfig $channel): ?string
    {
        $name = $channel->option('channel');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
