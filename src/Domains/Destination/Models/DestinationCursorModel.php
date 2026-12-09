<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;
use RefactorCircus\Spotlight\Database\Factories\DestinationCursorFactory;
use RefactorCircus\Spotlight\Support\Tables;

/**
 * How far one destination has been delivered: the highest tracked event
 * `id` sent to it by a completed live run, and the last Impex run started
 * for it, which the schedule checks so two runs never overlap. Keyed by the
 * destination's name in `spotlight.destinations`.
 *
 * @property string $destination
 * @property int $position
 * @property string|null $last_run_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class DestinationCursorModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<DestinationCursorFactory> */
    use HasFactory;

    public $incrementing = false;

    protected $primaryKey = 'destination';

    protected $keyType = 'string';

    protected $fillable = [
        'destination',
        'position',
        'last_run_id',
    ];

    public function getTable(): string
    {
        return Tables::name('destination_cursors');
    }

    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? Tables::connection();
    }

    protected static function newFactory(): DestinationCursorFactory
    {
        return DestinationCursorFactory::new();
    }

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }
}
