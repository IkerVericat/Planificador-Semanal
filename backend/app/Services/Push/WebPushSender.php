<?php

namespace App\Services\Push;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Envía notificaciones Web Push (claves VAPID de config/services.php) a todos los dispositivos de un usuario.
 * Las suscripciones que el servicio de push da por caducadas (404/410) se borran.
 */
class WebPushSender
{
    /** Si el dispositivo no se conecta en este tiempo, el aviso ya no tiene sentido */
    public const TTL_SECONDS = 3600;

    public function isConfigured(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    public function publicKey(): ?string
    {
        return config('services.webpush.public_key');
    }

    /**
     * @param  array<string, mixed>  $payload  Lo que recibe el service worker (title, body, tag, data…)
     * @return int Dispositivos a los que ha llegado
     */
    public function send(User $user, array $payload): int
    {
        $subscriptions = $user->pushSubscriptions()->get();

        if ($subscriptions->isEmpty() || ! $this->isConfigured()) {
            return 0;
        }

        $client = $this->client();
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        foreach ($subscriptions as $subscription) {
            $client->queueNotification(new Subscription(
                endpoint: $subscription->endpoint,
                publicKey: $subscription->public_key,
                authToken: $subscription->auth_token,
                contentEncoding: $subscription->content_encoding,
            ), $json);
        }

        $sent = 0;
        $expired = [];

        /** @var MessageSentReport $report */
        foreach ($client->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;
            } elseif ($report->isSubscriptionExpired()) {
                $expired[] = $report->getEndpoint();
            } else {
                Log::warning('Web Push no entregado', ['reason' => $report->getReason()]);
            }
        }

        if ($expired !== []) {
            PushSubscription::query()->whereIn('endpoint', $expired)->delete();
        }

        return $sent;
    }

    protected function client(): WebPush
    {
        return new WebPush(
            auth: ['VAPID' => [
                'subject' => config('services.webpush.subject'),
                'publicKey' => config('services.webpush.public_key'),
                'privateKey' => config('services.webpush.private_key'),
            ]],
            defaultOptions: ['TTL' => self::TTL_SECONDS, 'urgency' => 'high'],
        );
    }
}
