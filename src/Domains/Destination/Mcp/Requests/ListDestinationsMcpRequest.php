<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ListDestinationsAction;
use RefactorCircus\Spotlight\Domains\Destination\Http\Resources\DestinationResource;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Mcp\Requests\Request;

/**
 * As `GET /destinations`: needs `spotlight.destinations.view`.
 */
final class ListDestinationsMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', DestinationCursorModel::class);
    }

    protected function handle(array $validated): ResponseFactory
    {
        return DestinationResource::collection(app(ListDestinationsAction::class)->execute())->toStructuredResponse();
    }
}
