<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Push\WebPushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class PushSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    /**
     * @return array<string, mixed>
     */
    private function subscriptionPayload(string $endpoint = self::ENDPOINT): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BPublicKey', 'auth' => 'AuthSecret']];
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/push/public-key')->assertUnauthorized();
        $this->postJson('/api/push/subscriptions', $this->subscriptionPayload())->assertUnauthorized();
    }

    public function test_returns_public_key_only_when_configured(): void
    {
        Sanctum::actingAs(User::factory()->create());

        config(['services.webpush.public_key' => null, 'services.webpush.private_key' => null]);
        $this->getJson('/api/push/public-key')->assertOk()->assertExactJson(['public_key' => null]);

        config(['services.webpush.public_key' => 'BPub', 'services.webpush.private_key' => 'priv']);
        $this->getJson('/api/push/public-key')->assertOk()->assertExactJson(['public_key' => 'BPub']);
    }

    public function test_subscribes_and_renews(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/push/subscriptions', $this->subscriptionPayload())->assertCreated();

        $this->postJson('/api/push/subscriptions', [
            'endpoint' => self::ENDPOINT,
            'keys' => ['p256dh' => 'BNewKey', 'auth' => 'NewSecret'],
        ])->assertOk();

        $subscription = $user->pushSubscriptions()->sole();
        $this->assertSame('BNewKey', $subscription->public_key);
        $this->assertSame('aes128gcm', $subscription->content_encoding);
    }

    public function test_validates_subscription(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/push/subscriptions', ['endpoint' => 'http://inseguro.test/x', 'keys' => []])
            ->assertJsonValidationErrors(['endpoint', 'keys', 'keys.p256dh', 'keys.auth']);
    }

    public function test_endpoint_moves_to_the_user_now_using_the_browser(): void
    {
        $previous = User::factory()->create();
        Sanctum::actingAs($previous);
        $this->postJson('/api/push/subscriptions', $this->subscriptionPayload())->assertCreated();

        $current = User::factory()->create();
        Sanctum::actingAs($current);
        $this->postJson('/api/push/subscriptions', $this->subscriptionPayload())->assertOk();

        $this->assertSame(0, $previous->pushSubscriptions()->count());
        $this->assertSame(1, $current->pushSubscriptions()->count());
    }

    public function test_unsubscribes(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->postJson('/api/push/subscriptions', $this->subscriptionPayload())->assertCreated();

        $this->deleteJson('/api/push/subscriptions', ['endpoint' => self::ENDPOINT])->assertNoContent();

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_cannot_remove_another_users_subscription(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/push/subscriptions', $this->subscriptionPayload())->assertCreated();

        Sanctum::actingAs(User::factory()->create());
        $this->deleteJson('/api/push/subscriptions', ['endpoint' => self::ENDPOINT])->assertNotFound();

        $this->assertSame(1, PushSubscription::count());
    }

    public function test_sends_test_notification_to_own_devices(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->mock(WebPushSender::class, function (MockInterface $mock) use ($user) {
            $mock->shouldReceive('send')
                ->once()
                ->withArgs(fn (User $to, array $payload) => $to->is($user) && $payload['data']['type'] === 'test')
                ->andReturn(2);
        });

        $this->postJson('/api/push/test')->assertOk()->assertExactJson(['sent' => 2]);
    }
}
