<?php

declare(strict_types=1);

namespace Nativia\Passerelle\Laravel\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Nativia\Passerelle\ConnectionException;
use Nativia\Passerelle\Event;
use Nativia\Passerelle\EventType;
use Nativia\Passerelle\Laravel\PasserelleServiceProvider;
use Nativia\Passerelle\Passerelle;
use Nativia\Passerelle\Webhook;
use Orchestra\Testbench\TestCase;

final class LaravelTest extends TestCase
{
    private const PAYMENT = [
        'id' => 'pay_1', 'object' => 'payment', 'account_id' => 'acct_default', 'amount' => 15000, 'currency' => 'XAF',
        'operator' => 'mtn_momo', 'phone' => '+237670000000', 'status' => 'succeeded', 'failure_code' => null,
        'failure_message' => null, 'reference' => 'CMD-1042', 'description' => null, 'metadata' => [],
        'operator_reference' => null, 'payment_id' => null, 'amount_refunded' => 0, 'next_action' => null,
        'livemode' => false, 'created_at' => '2026-12-16T09:00:00.000Z', 'updated_at' => '2026-12-16T09:00:00.000Z',
        'expires_at' => '2026-12-16T09:05:00.000Z',
    ];

    /** @var list<Event> */
    private array $heard = [];

    protected function getPackageProviders($app): array
    {
        return [PasserelleServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('passerelle.key', 'sk_test');
        $app['config']->set('passerelle.webhook_secret', 'whsec');
        $app['config']->set('cache.default', 'array');
    }

    private function deliver(string $secret = 'whsec', string $id = 'evt_1'): TestResponse
    {
        $body = json_encode(['id' => $id, 'object' => 'event', 'type' => 'payment.succeeded', 'created_at' => '2026-12-16T09:00:03.000Z', 'data' => self::PAYMENT]);

        return $this->call('POST', '/passerelle/webhook', server: ['HTTP_PASSERELLE_SIGNATURE' => Webhook::sign($body, $secret)], content: $body);
    }

    public function testTheClientGoesThroughLaravelsHttp(): void
    {
        Http::fake(['localhost:8787/v1/payments' => Http::response(self::PAYMENT, 201)]);
        Route::post('/pay', fn (Passerelle $passerelle) => $passerelle->createPayment(15000, 'XAF', '+237670000000', idempotencyKey: 'CMD-1042'));

        // A controller can return the payment as it is: the mobile sheets read Passerelle's own JSON.
        $this->post('/pay')->assertOk()->assertExactJson(self::PAYMENT);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk_test')
            && $r->hasHeader('Idempotency-Key', 'CMD-1042')
            && $r->hasHeader('Content-Type', 'application/json')
            && $r->data() === ['amount' => 15000, 'currency' => 'XAF', 'phone' => '+237670000000']);
    }

    public function testACutConnectionIsAPasserelleException(): void
    {
        Http::fake(fn () => Http::failedConnection());
        $this->expectException(ConnectionException::class);
        $this->app->make(Passerelle::class)->getPayment('pay_1');
    }

    public function testAWebhookBecomesAnEventOnce(): void
    {
        Events::listen(function (Event $event): void {
            $this->heard[] = $event;
        });

        $this->deliver()->assertNoContent();
        $this->deliver()->assertNoContent();
        $this->deliver(id: 'evt_2')->assertNoContent();

        self::assertSame(['evt_1', 'evt_2'], array_column($this->heard, 'id'));
        self::assertSame([EventType::PaymentSucceeded, 'CMD-1042'], [$this->heard[0]->type, $this->heard[0]->data->reference]);
        self::assertEquals($this->heard[0], unserialize(serialize($this->heard[0])), 'a queued listener gets the same event');
    }

    public function testAnEventWhoseListenerFailedComesBack(): void
    {
        Events::listen(function (Event $event): void {
            $this->heard[] = $event;
            if (count($this->heard) === 1) {
                throw new \RuntimeException('the database is down');
            }
        });

        $this->deliver()->assertServerError();
        $this->deliver()->assertNoContent();
        $this->deliver()->assertNoContent();
        self::assertCount(2, $this->heard);
    }

    public function testASecondDeliveryWaitsForTheFirst(): void
    {
        Events::fake([Event::class]);
        $lock = Cache::lock('passerelle:event:evt_1:lock', 60);
        $lock->get();
        $this->deliver()->assertStatus(409);
        Events::assertNotDispatched(Event::class);

        $lock->release();
        $this->deliver()->assertNoContent();
        Events::assertDispatchedTimes(Event::class, 1);
    }

    public function testRefusesAWrongSignatureAndAMissingSecret(): void
    {
        Events::fake([Event::class]);
        $this->deliver('other')->assertStatus(400);
        config(['passerelle.webhook_secret' => null]);
        $this->deliver('')->assertServerError();
        Events::assertNotDispatched(Event::class);
    }
}
