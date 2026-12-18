<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Texto y datos de la notificación de un aviso, con el formato visible de la app:
 * "Hoy · 9:30 AM – 10:30 AM", "Mañana · Todo el día", "Jueves 15 de octubre · 7 PM".
 *
 * @phpstan-import-type Occurrence from OccurrenceExpander
 */
class ReminderMessage
{
    /**
     * @param  Occurrence  $occurrence
     * @param  CarbonImmutable  $now  En la zona horaria del usuario
     * @return array{title: string, body: string, tag: string, data: array<string, mixed>}
     */
    public static function payload(array $occurrence, ?string $color, CarbonImmutable $now): array
    {
        $date = CarbonImmutable::parse($occurrence['date'], $now->getTimezone());

        return [
            'title' => $occurrence['title'],
            'body' => self::dayLabel($date, $now).' · '.self::timeLabel($occurrence['start_time'], $occurrence['end_time']),
            // Varios avisos de la misma ocurrencia se sustituyen en vez de amontonarse
            'tag' => 'task-'.$occurrence['task_id'].'-'.$occurrence['original_date'],
            'data' => [
                'type' => 'reminder',
                'task_id' => $occurrence['task_id'],
                'date' => $occurrence['date'],
                'original_date' => $occurrence['original_date'],
                'start_time' => $occurrence['start_time'],
                'end_time' => $occurrence['end_time'],
                'category_id' => $occurrence['category_id'],
                'is_recurring' => $occurrence['is_recurring'],
                'color' => $color,
                // Vista Semana con ese día (?d= es el día de referencia del planificador)
                'url' => '/week?d='.$occurrence['date'],
            ],
        ];
    }

    public static function dayLabel(CarbonImmutable $date, CarbonImmutable $now): string
    {
        return match ($date->startOfDay()->diffInDays($now->startOfDay(), absolute: false)) {
            0.0 => 'Hoy',
            -1.0 => 'Mañana',
            default => ucfirst($date->locale('es')->isoFormat('dddd D [de] MMMM')),
        };
    }

    public static function timeLabel(?string $start, ?string $end): string
    {
        if ($start === null) {
            return 'Todo el día';
        }

        return $end === null ? self::time12h($start) : self::time12h($start).' – '.self::time12h($end);
    }

    /** "09:00" → "9 AM", "19:30" → "7:30 PM" */
    public static function time12h(string $time): string
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));
        $suffix = $hours < 12 ? 'AM' : 'PM';
        $hours12 = $hours % 12 === 0 ? 12 : $hours % 12;

        return $minutes === 0 ? "$hours12 $suffix" : sprintf('%d:%02d %s', $hours12, $minutes, $suffix);
    }
}
