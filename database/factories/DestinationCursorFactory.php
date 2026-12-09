<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;

/**
 * @extends Factory<DestinationCursorModel>
 */
final class DestinationCursorFactory extends Factory
{
    protected $model = DestinationCursorModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'destination' => 'segment-'.Str::lower(Str::random(6)),
            'position' => 0,
            'last_run_id' => null,
        ];
    }
}
