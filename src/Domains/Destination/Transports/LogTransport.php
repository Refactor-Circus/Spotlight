<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Transports;

use Illuminate\Log\LogManager;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\Receipt;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Domains\Message\Services\MessageRecorder;
use Throwable;

/**
 * The `log` transport: writes a page to the log channel named by the
 * channel's `channel` option (the default log channel when unset), as one
 * info entry with the page as its `payload`, and records it in Impex's
 * ledger. Useful to see what a destination would receive.
 */
final class LogTransport implements Transport
{
    public function __construct(
        private readonly LogManager $log,
        private readonly MessageRecorder $recorder,
    ) {}

    public function send(ChannelConfig $channel, OutboundMessage $message): Receipt
    {
        $logChannel = $channel->option('channel');
        $logChannel = is_string($logChannel) && $logChannel !== '' ? $logChannel : null;
        $body = $message->body ?? '';
        $startedAt = microtime(true);
        $error = null;

        try {
            $this->log->channel($logChannel)->info(
                sprintf('Spotlight sent a page through [%s].', $channel->name),
                ['payload' => json_decode($body, true, flags: JSON_THROW_ON_ERROR)],
            );
        } catch (Throwable $e) {
            $error = ['message' => $e->getMessage(), 'class' => $e::class];
        }

        $recorded = $this->recorder->record(
            direction: Direction::Outbound,
            channel: $channel->name,
            transport: 'log',
            endpoint: 'log://'.($logChannel ?? 'default'),
            body: $body,
            runId: $message->link('run_id'),
            stepId: $message->link('step_id'),
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            error: $error,
            deliveryId: $message->link('delivery_id'),
        );

        return new Receipt(
            successful: $error === null,
            messageId: (string) $recorded->getKey(),
            durationMs: $recorded->duration_ms,
            error: $error,
        );
    }
}
