<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateVapidKeys extends Command
{
    protected $signature = 'push:vapid';

    protected $description = 'Genera un par de claves VAPID para las notificaciones Web Push';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->line('Añade estas líneas a .env (y no las cambies después: invalidarían todas las suscripciones):');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->line('VAPID_SUBJECT=mailto:tu-correo@ejemplo.com');
        $this->newLine();
        $this->line('(scripts/vapid-keys.sh hace lo mismo y las escribe en .env si faltan)');

        return self::SUCCESS;
    }
}
