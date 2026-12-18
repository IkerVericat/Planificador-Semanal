<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PushSubscriptionRequest;
use App\Models\PushSubscription;
use App\Services\Push\WebPushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Dispositivos del usuario suscritos a las notificaciones Web Push.
 */
class PushSubscriptionController extends Controller
{
    /**
     * Clave pública VAPID con la que el navegador crea la suscripción (null si el servidor no tiene claves).
     */
    public function publicKey(WebPushSender $sender): JsonResponse
    {
        return response()->json(['public_key' => $sender->isConfigured() ? $sender->publicKey() : null]);
    }

    /**
     * Crea o renueva la suscripción de este navegador. Un endpoint pertenece a un navegador, no a una persona:
     * si ya estaba guardado con otro usuario (otra cuenta usó antes este navegador), pasa al usuario actual
     * para que los avisos de la cuenta anterior no lleguen aquí.
     */
    public function store(PushSubscriptionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $subscription = PushSubscription::query()->firstOrNew(['endpoint' => $data['endpoint']]);
        $subscription->forceFill([
            'user_id' => $request->user()->id,
            'public_key' => $data['keys']['p256dh'],
            'auth_token' => $data['keys']['auth'],
            'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ])->save();

        return response()->json([
            'id' => $subscription->id,
            'created_at' => $subscription->created_at?->toIso8601String(),
        ], $subscription->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request): Response
    {
        $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        $request->user()->pushSubscriptions()->where('endpoint', $request->input('endpoint'))->firstOrFail()->delete();

        return response()->noContent();
    }

    /**
     * Notificación de prueba a todos los dispositivos del usuario.
     */
    public function test(Request $request, WebPushSender $sender): JsonResponse
    {
        $sent = $sender->send($request->user(), [
            'title' => 'Las notificaciones funcionan',
            'body' => 'Así te avisaremos de tus tareas.',
            'tag' => 'test',
            'data' => ['type' => 'test', 'url' => '/'],
        ]);

        return response()->json(['sent' => $sent]);
    }
}
