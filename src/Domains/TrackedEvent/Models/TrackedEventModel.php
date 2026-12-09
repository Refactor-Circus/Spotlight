<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;
use RefactorCircus\Spotlight\Database\Factories\TrackedEventFactory;
use RefactorCircus\Spotlight\Support\Tables;

/**
 * One thing a signed-in user did.
 *
 * The bigint `id` is internal: it orders rows for the delivery cursor and is
 * never shown. The `uuid` is the public identifier: the resource's `id`,
 * Segment's `messageId` and the Elasticsearch document `_id`, so a resent
 * event is never stored or delivered twice.
 *
 * @property int $id
 * @property string $uuid
 * @property string $user_type
 * @property string $user_id
 * @property string $event
 * @property array<string, mixed> $properties
 * @property array<string, mixed> $context
 * @property Carbon $occurred_at
 * @property Carbon|null $created_at
 * @property-read Model|null $user
 */
final class TrackedEventModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<TrackedEventFactory> */
    use HasFactory;

    use HasUuids;
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = [
        'uuid',
        'user_type',
        'user_id',
        'event',
        'properties',
        'context',
        'occurred_at',
    ];

    public function getTable(): string
    {
        return Tables::name('tracked_events');
    }

    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? Tables::connection();
    }

    /**
     * The uuid is filled in when the event is captured, or here when a row
     * is created without one; the bigint `id` stays the key.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * The user who did it.
     *
     * @return MorphTo<Model, $this>
     */
    public function user(): MorphTo
    {
        return $this->morphTo('user', 'user_type', 'user_id');
    }

    /**
     * Events older than `spotlight.retention_days`, by the indexed
     * `occurred_at`; none while it is null, which keeps events forever.
     * Events not yet delivered are pruned too: retention wins.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $days = config('spotlight.retention_days', 365);

        if (! is_numeric($days)) {
            return self::query()->whereKey([]);
        }

        return self::query()->where('occurred_at', '<', now()->subDays((int) $days));
    }

    protected static function newFactory(): TrackedEventFactory
    {
        return TrackedEventFactory::new();
    }

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'context' => 'array',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
