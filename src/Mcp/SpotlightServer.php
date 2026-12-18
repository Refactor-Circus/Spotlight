<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Mcp\Server;
use RefactorCircus\Spotlight\Domains\Destination\Mcp\Tools\ListSpotlightDestinationsTool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools\ForgetSpotlightUserTool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools\ListSpotlightEventsTool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools\ShowSpotlightEventTool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools\TrackSpotlightEventTool;

#[Name('Spotlight')]
#[Version('3.0.0')]
#[Instructions(
    'Read and record first-party product analytics: the events signed-in users trigger in this application, such as '.
    'Order Completed, with their properties and context. List and show tracked events, see how far each destination '.
    '(Segment, Elasticsearch, a log) has been delivered, track an allowed client event, and forget a user. Listings are '.
    'cursor paginated: pass meta.next_cursor back as cursor for the next page.',
)]
final class SpotlightServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        ListSpotlightEventsTool::class,
        ShowSpotlightEventTool::class,
        ListSpotlightDestinationsTool::class,
        TrackSpotlightEventTool::class,
        ForgetSpotlightUserTool::class,
    ];

    /**
     * @var array<int, class-string<Tool>|Tool>
     */
    protected array $tools = self::TOOLS;

    /**
     * The declared tools plus Keen's `list-spotlight-history-tool` while
     * Spotlight audits and `spotlight.keen.history.mcp` is on, decided again
     * for every context, so building one twice adds it once.
     */
    public function createContext(): ServerContext
    {
        $this->tools = [...self::TOOLS, ...Keen::historyTools('spotlight')];

        return parent::createContext();
    }
}
