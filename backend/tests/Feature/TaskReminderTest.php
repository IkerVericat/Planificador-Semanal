<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_task_with_reminders_sorted_and_normalized(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/tasks', [
            'title' => 'Dentista',
            'task_date' => '2026-10-15',
            'start_time' => '09:30',
            'reminders' => [
                ['amount' => 1, 'unit' => 'days'],
                ['amount' => 15, 'unit' => 'minutes'],
                ['amount' => 0, 'unit' => 'hours'],
                ['amount' => 15, 'unit' => 'minutes'],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('reminders', [
                ['amount' => 0, 'unit' => 'minutes'],
                ['amount' => 15, 'unit' => 'minutes'],
                ['amount' => 1, 'unit' => 'days'],
            ]);

        $this->assertSame(3, Task::first()->reminders()->count());
    }

    public function test_task_without_reminders_returns_empty_list(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/tasks', ['title' => 'Sin avisos', 'task_date' => '2026-10-15'])
            ->assertCreated()
            ->assertJsonPath('reminders', []);
    }

    public function test_validates_reminders(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/tasks', [
            'title' => 'Muchos avisos',
            'task_date' => '2026-10-15',
            'reminders' => array_map(fn ($n) => ['amount' => $n, 'unit' => 'minutes'], range(1, 6)),
        ])->assertJsonValidationErrors(['reminders' => 'no puede tener más de 5 elementos']);

        $this->postJson('/api/tasks', [
            'title' => 'Avisos raros',
            'task_date' => '2026-10-15',
            'reminders' => [
                ['amount' => 13, 'unit' => 'months'],
                ['amount' => -1, 'unit' => 'minutes'],
                ['amount' => 1, 'unit' => 'years'],
            ],
        ])
            ->assertJsonValidationErrors([
                'reminders.0.amount' => 'como mucho de 12 meses antes',
                'reminders.1.amount',
                'reminders.2.unit',
            ]);
    }

    public function test_patch_keeps_reminders_unless_sent(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->create();
        $task->syncReminders([['amount' => 1, 'unit' => 'hours'], ['amount' => 1, 'unit' => 'days']]);
        $kept = $task->reminders()->where('unit', 'hours')->first();
        Sanctum::actingAs($user);

        $this->patchJson("/api/tasks/{$task->id}", ['title' => 'Otro título'])
            ->assertOk()
            ->assertJsonCount(2, 'reminders');

        $this->patchJson("/api/tasks/{$task->id}", ['reminders' => [
            ['amount' => 1, 'unit' => 'hours'],
            ['amount' => 2, 'unit' => 'weeks'],
        ]])
            ->assertOk()
            ->assertJsonPath('reminders', [['amount' => 1, 'unit' => 'hours'], ['amount' => 2, 'unit' => 'weeks']]);

        // El aviso que no cambia es la misma fila (conserva su created_at)
        $this->assertTrue($task->reminders()->whereKey($kept->id)->exists());

        $this->patchJson("/api/tasks/{$task->id}", ['reminders' => []])
            ->assertOk()
            ->assertJsonPath('reminders', []);
    }

    public function test_reminders_get_the_task_owner(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/tasks', [
            'title' => 'Con aviso',
            'task_date' => '2026-10-15',
            'reminders' => [['amount' => 10, 'unit' => 'minutes']],
            'user_id' => User::factory()->create()->id,
        ])->assertCreated();

        $this->assertSame($user->id, Task::first()->reminders()->first()->user_id);
    }

    public function test_cannot_read_or_change_reminders_of_another_users_task(): void
    {
        $owner = User::factory()->create();
        $task = Task::factory()->for($owner)->create();
        $task->syncReminders([['amount' => 1, 'unit' => 'hours']]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/tasks/{$task->id}")->assertNotFound();
        $this->patchJson("/api/tasks/{$task->id}", ['reminders' => []])->assertNotFound();

        $this->assertSame(1, $task->reminders()->count());
    }
}
