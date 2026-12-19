# Passerelle for Laravel

Mobile money payments in your Laravel app with [Passerelle](https://github.com/nativia-co/passerelle): a client configured from your `.env`, and webhooks that arrive as Laravel events once their signature is checked. It is a thin layer on [the PHP client](https://github.com/nativia-co/passerelle/blob/main/sdk/php/README.md), which documents the calls, the errors and the idempotency keys.

> **Status: preview.** The API can still change before 1.0.

## Install

Laravel 12 or 13. Not on Packagist yet. Until then, install it from a clone of this repository:

```bash
git clone https://github.com/nativia-co/passerelle.git
cd my-app
composer config repositories.passerelle path "../passerelle/sdk/*"
composer require nativia/passerelle-laravel
```

In `.env`, with the local simulator's values:

```dotenv
PASSERELLE_URL=http://localhost:8787
PASSERELLE_API_KEY=sk_test_passerelle
PASSERELLE_WEBHOOK_SECRET=whsec_test_passerelle
```

## Ask a customer to pay

Type-hint `Passerelle` and Laravel gives you the configured client:

```php
use Nativia\Passerelle\Passerelle;

public function pay(Request $request, Order $order, Passerelle $passerelle)
{
    return $passerelle->createPayment(
        amount: $order->total,              // from your database, never from the app
        currency: 'XAF',
        phone: $request->input('phone'),
        operator: $request->input('operator'),
        reference: $order->reference,
        idempotencyKey: "{$order->reference}-{$order->payment_tries}",
    );
}
```

Returned from a controller, the payment is the JSON that the Android, iOS, Flutter and React Native payment sheets expect. `payment_tries` is a counter on your order: the same key gives back the same payment, even a failed one, so each new try needs its own.

## Know when it is paid

Passerelle calls `https://your-app/passerelle/webhook`. The package checks the signature, then dispatches the event. Listen to it as to any Laravel event:

```php
namespace App\Listeners;

use App\Models\Order;
use Nativia\Passerelle\Event;
use Nativia\Passerelle\EventType;

class UpdateOrder
{
    public function handle(Event $event): void
    {
        $order = Order::firstWhere('reference', $event->data->reference);

        match ($event->type) {
            EventType::PaymentSucceeded => $order?->markAsPaid(),
            EventType::PaymentFailed, EventType::PaymentExpired => $order?->increment('payment_tries'),
            default => null, // PaymentUnconfirmed: do not deliver, do not cancel, the final event follows
        };
    }
}
```

- Each event is handled once. Your cache remembers the ones already handled for a week: use one your servers share (database, Redis), not `array`.
- If a listener throws, Passerelle sends the event again and every listener runs again. Queue the slow ones (`ShouldQueue`).
- The route has no session and no CSRF token: the signature proves who is calling.

## Settings

`php artisan vendor:publish --tag=passerelle-config` writes `config/passerelle.php`: another webhook path, none at all, the timeout, or two webhook secrets while you replace one.

## Test your integration

The client goes through Laravel's own HTTP client, so `Http::fake()` works. For the whole flow, run the simulator:

```bash
npx @nativia/passerelle dev --forward-to http://localhost:8000/passerelle/webhook
```

The last four digits of the number choose what happens: `0000` pays, `0001` lacks funds, `0005` sends the webhook twice.

## Develop

```bash
composer install && composer test
```
