<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aviso de una tarea: "amount unit antes" del inicio de cada ocurrencia.
 * Las tareas de todo el día toman como inicio las ALL_DAY_TIME del día (hora local del usuario).
 */
#[Fillable(['amount', 'unit'])]
class TaskReminder extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const MAX_PER_TASK = 5;

    /** Hora de referencia de las tareas sin hora de inicio */
    public const ALL_DAY_TIME = '09:00';

    /** Unidades y su máximo (como mucho, un año antes) */
    public const UNITS = [
        'minutes' => 999,
        'hours' => 999,
        'days' => 365,
        'weeks' => 52,
        'months' => 12,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * Momento en que salta el aviso para una ocurrencia que empieza en $start.
     * Los meses son de calendario (el 31 de marzo − 1 mes = 28 o 29 de febrero).
     */
    public function fireAt(CarbonImmutable $start): CarbonImmutable
    {
        return self::subtract($start, $this->amount, $this->unit);
    }

    public static function subtract(CarbonImmutable $date, int $amount, string $unit): CarbonImmutable
    {
        return match ($unit) {
            'minutes' => $date->subMinutes($amount),
            'hours' => $date->subHours($amount),
            'days' => $date->subDays($amount),
            'weeks' => $date->subWeeks($amount),
            'months' => $date->subMonthsNoOverflow($amount),
        };
    }

    /**
     * Duración aproximada en minutos, solo para ordenar.
     */
    public function approxMinutes(): int
    {
        return $this->amount * match ($this->unit) {
            'minutes' => 1,
            'hours' => 60,
            'days' => 1440,
            'weeks' => 10080,
            'months' => 43200,
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
