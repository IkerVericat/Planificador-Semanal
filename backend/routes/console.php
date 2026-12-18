<?php

use App\Models\ReminderDelivery;
use Illuminate\Support\Facades\Schedule;

// Lo ejecuta el contenedor "scheduler" (php artisan schedule:work)
Schedule::command('reminders:send')->everyMinute()->withoutOverlapping(5);
Schedule::command('model:prune', ['--model' => [ReminderDelivery::class]])->daily();
