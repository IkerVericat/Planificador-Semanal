<?php

namespace App\Console\Commands;

use App\Jobs\SendPushNotification;
use App\Models\ReminderDelivery;
use App\Services\DueReminders;
use App\Services\ReminderMessage;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Lo ejecuta el scheduler cada minuto (routes/console.php). Revisa los últimos WINDOW_MINUTES
 * para no perder avisos si una ejecución se retrasa o el servidor se reinicia; reminder_deliveries
 * evita que un aviso se envíe dos veces.
 */
class SendReminders extends Command
{
    public const WINDOW_MINUTES = 10;

    protected $signature = 'reminders:send';

    protected $description = 'Envía las notificaciones push de los avisos de tareas que tocan ahora';

    public function handle(DueReminders $dueReminders): int
    {
        $now = CarbonImmutable::now();
        $sent = 0;

        foreach ($dueReminders->between($now->subMinutes(self::WINDOW_MINUTES), $now) as $due) {
            $reminder = $due['reminder'];

            $isNew = ReminderDelivery::query()->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'user_id' => $reminder->user_id,
                'task_reminder_id' => $reminder->id,
                'occurrence_date' => $due['occurrence']['original_date'],
                'fire_at' => $due['fire_at']->utc()->format('Y-m-d H:i:sP'),
                'created_at' => $now->utc()->format('Y-m-d H:i:sP'),
            ]) === 1;

            if (! $isNew) {
                continue;
            }

            $user = $reminder->user;
            $timezone = $user->timezone ?: config('app.timezone');

            SendPushNotification::dispatch($user, ReminderMessage::payload(
                $due['occurrence'],
                $reminder->task->category?->color,
                $now->setTimezone($timezone),
            ));
            $sent++;
        }

        $this->info("Avisos enviados: $sent");

        return self::SUCCESS;
    }
}
