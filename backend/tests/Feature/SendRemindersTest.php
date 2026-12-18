<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\Category;
use App\Models\PushSubscription;
use App\Models\Task;
use App\Models\TaskException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class SendRemindersTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Europe/Madrid';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        // Todo se crea antes de que salte ningún aviso
        $this->at('2026-10-01 08:00');
    }

    private function at(string $localTime): void
    {
        $this->travelTo(CarbonImmutable::parse($localTime, self::TZ));
    }

    private function sendAt(string $localTime): void
    {
        $this->at($localTime);
        $this->artisan('reminders:send')->assertSuccessful();
    }

    private function subscribedUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        PushSubscription::query()->make([
            'endpoint' => 'https://push.example.com/'.Str::random(12),
            'public_key' => 'BKey',
            'auth_token' => 'secret',
        ])->forceFill(['user_id' => $user->id])->save();

        return $user;
    }

    /**
     * @param  list<array{amount: int, unit: string}>  $reminders
     */
    private function taskWithReminders(User $user, array $reminders, array $attributes = [], ?string $recurrence = null): Task
    {
        $factory = Task::factory()->for($user);
        $task = ($recurrence ? $factory->recurring($recurrence) : $factory)->create($attributes);
        $task->syncReminders($reminders);

        return $task;
    }

    public function test_sends_reminder_at_its_minute_and_only_once(): void
    {
        $user = $this->subscribedUser();
        $category = Category::factory()->for($user)->create(['color' => '#EB775A']);
        $task = $this->taskWithReminders($user, [['amount' => 15, 'unit' => 'minutes']], [
            'title' => 'Dentista',
            'task_date' => '2026-10-15',
            'start_time' => '09:30',
            'end_time' => '10:30',
            'category_id' => $category->id,
        ]);

        $this->sendAt('2026-10-15 09:14');
        Queue::assertNothingPushed();

        $this->sendAt('2026-10-15 09:15');
        $this->sendAt('2026-10-15 09:16');

        Queue::assertPushed(SendPushNotification::class, 1);
        Queue::assertPushed(SendPushNotification::class, function (SendPushNotification $job) use ($user, $task) {
            return $job->user->is($user)
                && $job->payload['title'] === 'Dentista'
                && $job->payload['body'] === 'Hoy · 9:30 AM – 10:30 AM'
                && $job->payload['tag'] === "task-{$task->id}-2026-10-15"
                && $job->payload['data']['color'] === '#EB775A'
                && $job->payload['data']['url'] === '/week?d=2026-10-15'
                && $job->payload['data']['is_recurring'] === false;
        });
    }

    public function test_catches_up_with_a_late_run_inside_the_window(): void
    {
        $user = $this->subscribedUser();
        $this->taskWithReminders($user, [['amount' => 0, 'unit' => 'minutes']], ['task_date' => '2026-10-15', 'start_time' => '09:00']);

        $this->sendAt('2026-10-15 09:08');
        Queue::assertPushed(SendPushNotification::class, 1);
    }

    public function test_all_day_tasks_use_nine_in_the_users_timezone(): void
    {
        $user = $this->subscribedUser(['timezone' => 'America/Mexico_City']);
        $this->taskWithReminders($user, [['amount' => 1, 'unit' => 'days']], ['task_date' => '2026-10-15', 'start_time' => null]);

        // 14 oct a las 9:00 en México = 17:00 en Madrid
        $this->sendAt('2026-10-14 16:59');
        Queue::assertNothingPushed();

        $this->sendAt('2026-10-14 17:00');
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->payload['body'] === 'Mañana · Todo el día');
    }

    public function test_recurring_task_reminds_every_occurrence_except_skipped_moved_or_completed(): void
    {
        $user = $this->subscribedUser();
        $task = $this->taskWithReminders($user, [['amount' => 1, 'unit' => 'hours']], ['task_date' => '2026-10-12', 'start_time' => '10:00'], 'daily');

        $exception = fn (string $date, array $attributes) => TaskException::query()
            ->make(['occurrence_date' => $date] + $attributes)
            ->forceFill(['user_id' => $user->id, 'task_id' => $task->id])
            ->save();
        $exception('2026-10-13', ['is_skipped' => true]);
        $exception('2026-10-14', ['is_completed' => true]);
        $exception('2026-10-15', ['moved_to_date' => '2026-10-17']);

        foreach (['12', '13', '14', '15', '16'] as $day) {
            $this->sendAt("2026-10-$day 09:00");
        }
        Queue::assertPushed(SendPushNotification::class, 2); // 12 y 16

        // La del 15 avisa en su nuevo día, el 17 (que además tiene la suya propia)
        $this->sendAt('2026-10-17 09:00');
        Queue::assertPushed(SendPushNotification::class, 4);
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->payload['tag'] === "task-{$task->id}-2026-10-15"
            && $job->payload['data']['date'] === '2026-10-17');
    }

    public function test_month_reminders_use_calendar_months(): void
    {
        $user = $this->subscribedUser();
        $this->taskWithReminders($user, [['amount' => 1, 'unit' => 'months']], ['task_date' => '2026-12-15', 'start_time' => '18:00']);

        $this->sendAt('2026-11-15 17:59');
        Queue::assertNothingPushed();

        $this->sendAt('2026-11-15 18:00');
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->payload['body'] === 'Martes 15 de diciembre · 6 PM');
    }

    public function test_skips_users_without_devices_and_completed_tasks(): void
    {
        $this->taskWithReminders(User::factory()->create(), [['amount' => 0, 'unit' => 'minutes']], ['task_date' => '2026-10-15', 'start_time' => '09:00']);
        $this->taskWithReminders($this->subscribedUser(), [['amount' => 0, 'unit' => 'minutes']], [
            'task_date' => '2026-10-15', 'start_time' => '09:00', 'is_completed' => true,
        ]);

        $this->sendAt('2026-10-15 09:00');
        Queue::assertNothingPushed();
    }

    public function test_reminder_added_after_its_time_does_not_fire_late(): void
    {
        $user = $this->subscribedUser();

        $this->at('2026-10-15 09:05');
        $this->taskWithReminders($user, [['amount' => 15, 'unit' => 'minutes']], ['task_date' => '2026-10-15', 'start_time' => '09:15']);

        $this->sendAt('2026-10-15 09:06');
        Queue::assertNothingPushed();
    }

    public function test_each_user_only_gets_their_own_reminders(): void
    {
        $ana = $this->subscribedUser();
        $luis = $this->subscribedUser();
        $this->taskWithReminders($ana, [['amount' => 0, 'unit' => 'minutes']], ['title' => 'De Ana', 'task_date' => '2026-10-15', 'start_time' => '09:00']);

        $this->sendAt('2026-10-15 09:00');

        Queue::assertPushed(SendPushNotification::class, 1);
        Queue::assertNotPushed(SendPushNotification::class, fn ($job) => $job->user->is($luis));
    }
}
