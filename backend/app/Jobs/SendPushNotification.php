<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Push\WebPushSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envía una notificación Web Push a todos los dispositivos de un usuario (en la cola, fuera del scheduler).
 */
class SendPushNotification implements ShouldQueue
{
    use Queueable;

    /** Si el usuario se ha borrado mientras tanto, el trabajo se descarta */
    public bool $deleteWhenMissingModels = true;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public User $user, public array $payload) {}

    public function handle(WebPushSender $sender): void
    {
        $sender->send($this->user, $this->payload);
    }
}
