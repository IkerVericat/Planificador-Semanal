<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Push\WebPushSender;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Mockery;
use Tests\TestCase;

class WebPushSenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_delivered_and_removes_expired_subscriptions(): void
    {
        config(['services.webpush.public_key' => 'BPub', 'services.webpush.private_key' => 'priv']);
        $user = User::factory()->create();

        foreach (['ok', 'gone'] as $name) {
            PushSubscription::query()->make([
                'endpoint' => "https://push.example.com/$name",
                'public_key' => 'BKey',
                'auth_token' => 'secret',
            ])->forceFill(['user_id' => $user->id])->save();
        }

        $client = Mockery::mock(WebPush::class);
        $client->shouldReceive('queueNotification')->twice();
        $client->shouldReceive('flush')->once()->andReturnUsing(function () {
            yield new MessageSentReport(new Request('POST', 'https://push.example.com/ok'), new Response(201));
            yield new MessageSentReport(new Request('POST', 'https://push.example.com/gone'), new Response(410), false, 'Gone');
        });

        $sender = new class($client) extends WebPushSender
        {
            public function __construct(private WebPush $fake) {}

            protected function client(): WebPush
            {
                return $this->fake;
            }
        };

        $this->assertSame(1, $sender->send($user, ['title' => 'Hola']));
        $this->assertSame(['https://push.example.com/ok'], $user->pushSubscriptions()->pluck('endpoint')->all());
    }

    public function test_does_nothing_without_vapid_keys(): void
    {
        config(['services.webpush.public_key' => null]);

        $this->assertSame(0, app(WebPushSender::class)->send(User::factory()->create(), ['title' => 'Hola']));
    }
}
