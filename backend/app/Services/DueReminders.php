<?php

namespace App\Services;

use App\Models\TaskReminder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Avisos que tocan en una ventana de tiempo (from, to], con las ocurrencias ya expandidas
 * (recurrencias, días quitados, movidos y completados) y en la zona horaria de cada usuario.
 *
 * Solo se miran los usuarios con algún dispositivo suscrito. Por cada usuario y cada antelación
 * distinta ("15 minutes", "1 days"…) se expanden uno o pocos días, así que el coste no depende
 * de lo lejos que esté el aviso.
 *
 * @phpstan-import-type Occurrence from OccurrenceExpander
 *
 * @phpstan-type DueReminder array{reminder: TaskReminder, occurrence: Occurrence, fire_at: CarbonImmutable}
 */
class DueReminders
{
    public function __construct(private OccurrenceExpander $expander) {}

    /**
     * @return list<DueReminder>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $reminders = TaskReminder::query()
            ->whereHas('user.pushSubscriptions')
            // Las tareas sueltas que ya pasaron no pueden avisar (las recurrentes se miran siempre)
            ->whereHas('task', fn (Builder $q) => $q
                ->where('recurrence', '<>', 'none')
                ->orWhere('task_date', '>=', $from->subDays(2)->toDateString()))
            ->with(['user', 'task.category'])
            ->get();

        $due = [];

        foreach ($reminders->groupBy('user_id') as $userReminders) {
            array_push($due, ...$this->forUser($userReminders->first()->user, $userReminders, $from, $to));
        }

        return $due;
    }

    /**
     * @param  Collection<int, TaskReminder>  $reminders
     * @return list<DueReminder>
     */
    private function forUser(User $user, Collection $reminders, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $timezone = $user->timezone ?: config('app.timezone');
        $from = $from->setTimezone($timezone);
        $to = $to->setTimezone($timezone);
        $due = [];

        foreach ($reminders->groupBy(fn (TaskReminder $r) => $r->amount.' '.$r->unit) as $sameLead) {
            /** @var TaskReminder $sample */
            $sample = $sameLead->first();
            $byTask = $sameLead->keyBy('task_id');

            // Ocurrencias que empiezan entre from + antelación y to + antelación (con margen por los meses de calendario)
            $margin = $sample->unit === 'months' ? 3 : 1;
            $occurrences = $this->expander->forUser(
                $user,
                self::add($from, $sample)->startOfDay()->subDays($margin),
                self::add($to, $sample)->startOfDay()->addDays($margin),
            );

            foreach ($occurrences as $occurrence) {
                $reminder = $byTask->get($occurrence['task_id']);

                if ($reminder === null || $occurrence['is_completed']) {
                    continue;
                }

                $start = CarbonImmutable::parse(
                    $occurrence['date'].' '.($occurrence['start_time'] ?? TaskReminder::ALL_DAY_TIME),
                    $timezone,
                );
                $fireAt = $reminder->fireAt($start);

                // Un aviso creado (o una tarea editada) después de su momento no salta con retraso
                if ($fireAt->lte($from) || $fireAt->gt($to)
                    || $fireAt->lt($reminder->created_at) || $fireAt->lt($reminder->task->updated_at)) {
                    continue;
                }

                $due[] = ['reminder' => $reminder, 'occurrence' => $occurrence, 'fire_at' => $fireAt];
            }
        }

        return $due;
    }

    private static function add(CarbonImmutable $date, TaskReminder $reminder): CarbonImmutable
    {
        return TaskReminder::subtract($date, -$reminder->amount, $reminder->unit);
    }
}
