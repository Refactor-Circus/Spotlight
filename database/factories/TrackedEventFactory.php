<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * @extends Factory<TrackedEventModel>
 */
final class TrackedEventFactory extends Factory
{
    protected $model = TrackedEventModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid7(),
            'user_type' => 'user',
            'user_id' => (string) random_int(1, 1_000_000),
            'event' => 'Order Completed',
            'properties' => ['order_id' => 'A-'.random_int(1000, 9999)],
            'context' => ['surface' => 'code'],
            'occurred_at' => now(),
        ];
    }

    /**
     * An event done by the given user.
     */
    public function forUser(Model $user): self
    {
        return $this->state([
            'user_type' => $user->getMorphClass(),
            'user_id' => (string) $user->getKey(),
        ]);
    }
}
