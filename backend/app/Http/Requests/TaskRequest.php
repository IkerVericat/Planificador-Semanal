<?php

namespace App\Http\Requests;

use App\Models\Task;
use App\Models\TaskReminder;
use App\Services\OccurrenceExpander;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Crear (POST) y editar (PATCH) tareas.
 *
 * En PATCH se rellenan los campos que no llegan con los valores actuales de la tarea,
 * así las reglas que cruzan campos (hora fin > hora inicio, fin de recurrencia >= fecha)
 * se comprueban igual que al crear y nunca llega a saltar un CHECK de la base de datos.
 */
class TaskRequest extends FormRequest
{
    private ?Task $resolvedTask = null;

    /**
     * Tarea de la ruta, buscada solo entre las del usuario (404 si es de otro).
     */
    public function task(): ?Task
    {
        $id = $this->route('task');

        if ($id === null) {
            return null;
        }

        return $this->resolvedTask ??= $this->user()->tasks()->findOrFail($id);
    }

    protected function prepareForValidation(): void
    {
        $task = $this->task();

        if ($task === null) {
            return;
        }

        $current = [
            'category_id' => $task->category_id,
            'title' => $task->title,
            'notes' => $task->notes,
            'task_date' => $task->task_date->toDateString(),
            'start_time' => OccurrenceExpander::formatTime($task->start_time),
            'end_time' => OccurrenceExpander::formatTime($task->end_time),
            'recurrence' => $task->recurrence,
            'recurrence_days' => $task->recurrence_days,
            'recurrence_until' => $task->recurrence_until?->toDateString(),
        ];

        $this->merge(array_diff_key($current, $this->all()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'task_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:end_time'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'category_id' => ['nullable', 'uuid',
                Rule::exists('categories', 'id')->where('user_id', $this->user()->id),
            ],
            'is_completed' => ['sometimes', 'boolean'],
            'recurrence' => ['sometimes', Rule::in(Task::RECURRENCES)],
            'recurrence_days' => ['nullable', 'array'],
            'recurrence_days.*' => ['integer', 'between:1,7', 'distinct'],
            'recurrence_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:task_date'],
            // Sin "reminders" en un PATCH, los avisos no cambian; [] los quita todos
            'reminders' => ['sometimes', 'array', 'max:'.TaskReminder::MAX_PER_TASK],
            'reminders.*' => ['array:amount,unit'],
            'reminders.*.amount' => ['required', 'integer', 'min:0'],
            'reminders.*.unit' => ['required', 'string', Rule::in(array_keys(TaskReminder::UNITS))],
        ];
    }

    /**
     * Cada unidad tiene su máximo (como mucho, un año antes).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('reminders', []) as $i => $reminder) {
                    $max = TaskReminder::UNITS[$reminder['unit'] ?? ''] ?? null;

                    if ($max !== null && is_numeric($reminder['amount'] ?? null) && $reminder['amount'] > $max) {
                        $validator->errors()->add("reminders.$i.amount", __('validation.reminder_max', [
                            'max' => $max,
                            'unit' => __('validation.reminder_units.'.$reminder['unit']),
                        ]));
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated($key, $default);

        if ($key !== null) {
            return $data;
        }

        // Los días de la semana solo tienen sentido en 'weekly' y el fin solo si se repite
        $recurrence = $data['recurrence'] ?? 'none';

        if ($recurrence !== 'weekly') {
            $data['recurrence_days'] = null;
        } elseif (! empty($data['recurrence_days'])) {
            $data['recurrence_days'] = collect($data['recurrence_days'])->map(fn ($d) => (int) $d)->sort()->values()->all();
        }

        if ($recurrence === 'none') {
            $data['recurrence_until'] = null;
        }

        // "0 horas antes" es lo mismo que "0 minutos antes"; los repetidos se quitan
        if (isset($data['reminders'])) {
            $data['reminders'] = collect($data['reminders'])
                ->map(fn (array $r) => [
                    'amount' => (int) $r['amount'],
                    'unit' => (int) $r['amount'] === 0 ? 'minutes' : $r['unit'],
                ])
                ->unique(fn (array $r) => $r['amount'].'|'.$r['unit'])
                ->values()
                ->all();
        }

        return $data;
    }
}
