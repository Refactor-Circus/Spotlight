<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ForgetUserAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgetUserData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Resources\ForgottenUserResource;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Http\Requests\Request;

/**
 * `POST /users/forget` (`{user_type, user_id}`): deletes the user's
 * tracked events and asks each destination to forget them, as
 * `spotlight:forget` does. Needs `spotlight.users.forget`.
 */
final class ForgetUserRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('forget', TrackedEventModel::class);
    }

    public function rules(): array
    {
        return ForgetUserData::rules();
    }

    public function persist(): JsonResponse
    {
        $forgotten = app(ForgetUserAction::class)->execute(ForgetUserData::fromValidated($this->validated()));

        return (new ForgottenUserResource($forgotten))->response();
    }

    /**
     * A numeric key, as JSON sends a user's id, is the string its events
     * store it as.
     */
    protected function prepareForValidation(): void
    {
        $userId = $this->input('user_id');

        if (is_int($userId)) {
            $this->merge(['user_id' => (string) $userId]);
        }
    }
}
