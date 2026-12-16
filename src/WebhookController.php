<?php

declare(strict_types=1);

namespace Nativia\Passerelle\Laravel;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Nativia\Passerelle\SignatureException;
use Nativia\Passerelle\Webhook;

/** Checks a webhook, then dispatches its {@see \Nativia\Passerelle\Event} as a Laravel event, once. */
final class WebhookController
{
    public function __invoke(Request $request): Response
    {
        try {
            $event = Webhook::parse(
                $request->getContent(),
                $request->header('Passerelle-Signature'),
                config('passerelle.webhook_secret') ?? '',
            );
        } catch (SignatureException $e) {
            return response($e->getMessage(), 400);
        }

        // Passerelle delivers at least once, and again after any answer but a 2xx. An event counts as
        // handled only once its listeners are done: if one fails, or the server stops, it comes back.
        $handled = "passerelle:event:{$event->id}";
        $lock = Cache::lock("$handled:lock", 60);
        if (!$lock->get()) {
            return response('Already being handled', 409);
        }
        try {
            if (!Cache::has($handled)) {
                event($event);
                Cache::put($handled, true, now()->addWeek());
            }
        } finally {
            $lock->release();
        }

        return response()->noContent();
    }
}
