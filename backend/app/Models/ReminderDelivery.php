<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro de un aviso ya enviado (task_reminder_id + occurrence_date + fire_at), para no enviarlo dos veces.
 */
class ReminderDelivery extends Model
{
    use HasUuids, MassPrunable;

    public const UPDATED_AT = null;

    /** Días que se conservan los registros */
    public const KEEP_DAYS = 7;

    protected $guarded = [];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurrence_date' => 'immutable_date',
            'fire_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
