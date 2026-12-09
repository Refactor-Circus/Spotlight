<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ForgetUserAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgetUserData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Resources\ForgottenUserResource;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Mcp\Requests\Request;

/**
 * As `POST /users/forget`: needs `spotlight.users.forget`.
 */
final class ForgetUserMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('forget', TrackedEventModel::class);
    }

    protected function rules(): array
    {
        return ForgetUserData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $forgotten = app(ForgetUserAction::class)->execute(ForgetUserData::fromValidated($validated));

        return (new ForgottenUserResource($forgotten))->toStructuredResponse();
    }
}
