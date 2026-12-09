<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ForgetUserAction: the user to forget, as their tracked events
 * store them, by morph type and key. The user need not exist any more.
 */
final readonly class ForgetUserData extends Data
{
    public function __construct(
        public string $userType,
        public string $userId,
    ) {}

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'user_type' => ['required', 'string', 'max:255'],
            'user_id' => ['required', 'string', 'max:191'],
        ];
    }
}
