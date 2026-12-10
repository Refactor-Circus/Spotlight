<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ListDestinationsAction;
use RefactorCircus\Spotlight\Domains\Destination\Http\Resources\DestinationResource;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Http\Requests\Request;

/**
 * `GET /destinations`: needs `spotlight.destinations.view`.
 */
final class IndexDestinationRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('viewAny', DestinationCursorModel::class);
    }

    public function persist(): JsonResponse
    {
        return DestinationResource::collection(app(ListDestinationsAction::class)->execute())->response();
    }
}
