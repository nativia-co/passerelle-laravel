<?php

declare(strict_types=1);

namespace Nativia\Passerelle\Laravel;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Nativia\Passerelle\Passerelle;

final class PasserelleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/passerelle.php', 'passerelle');

        $this->app->singleton(Passerelle::class, static fn () => new Passerelle(
            (string) config('passerelle.url'),
            (string) config('passerelle.key'),
            // Laravel's HTTP client, so Http::fake() works in your tests.
            transport: static function (string $method, string $url, array $headers, ?string $body): array {
                $request = Http::withHeaders($headers)->connectTimeout(5)->timeout((int) config('passerelle.timeout'));
                $response = ($body === null ? $request : $request->withBody($body))->send($method, $url);

                return [$response->status(), $response->body()];
            },
        ));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__ . '/../config/passerelle.php' => config_path('passerelle.php')], 'passerelle-config');

        // Outside the "web" group: no session and no CSRF token, the signature proves who is calling.
        if (is_string($path = config('passerelle.webhook_path'))) {
            Route::post($path, WebhookController::class)->name('passerelle.webhook');
        }
    }
}
