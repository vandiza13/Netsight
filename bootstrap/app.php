<?php

// Load Docker Secrets into environment if readable (prefer staged root:www-data copy)
$secrets = [
    'db_password' => 'DB_PASSWORD',
    'redis_password' => 'REDIS_PASSWORD',
    'app_key' => 'APP_KEY',
    'vpn_api_token' => 'VPN_API_TOKEN',
];

foreach ($secrets as $fileName => $envKey) {
    $candidates = [
        "/run/netsight-secrets/{$fileName}",
        "/run/secrets/{$fileName}",
    ];
    foreach ($candidates as $secretPath) {
        if (is_file($secretPath) && is_readable($secretPath)) {
            $raw = file_get_contents($secretPath);
            $value = $raw === false ? '' : trim($raw);
            if ($value !== '') {
                $_ENV[$envKey] = $value;
                $_SERVER[$envKey] = $value;
                putenv("{$envKey}={$value}");
            }
            break;
        }
    }
}

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Percayai X-Forwarded-For hanya dari proxy privat atau loopback
        // (Caddy atau reverse proxy lokal di jaringan Docker atau host yang
        // sama, termasuk proxy TLS di depannya). Klien publik langsung tidak
        // dipercaya, jadi header palsu dari internet diabaikan dan IP asli
        // untuk rate limit login tetap terbaca dari rantai proxy privat.
        // Topologi lain dapat menimpa lewat env TRUSTED_PROXIES, pisah koma.
        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', ''))
        )));
        $middleware->trustProxies(at: $trustedProxies !== [] ? $trustedProxies : [
            '127.0.0.0/8',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
            '::1/128',
            'fc00::/7',
            'fe80::/10',
        ]);

        // Register middleware aliases for RBAC and Audit
        $middleware->alias([
            'rbac' => \Vandiza\NetsightCore\Http\Middleware\RbacMiddleware::class,
            'audit' => \Vandiza\NetsightCore\Http\Middleware\AuditLogMiddleware::class,
        ]);

        $middleware->api(prepend: [
            \Vandiza\NetsightCore\Http\Middleware\SetPostgresSchema::class,
            \Vandiza\NetsightCore\Http\Middleware\AcceptQueryToken::class,
        ]);

        // Return 401 JSON for unauthenticated API calls instead of redirecting to missing route('login')
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/login');

        // Sanctum stateful middleware for SPA authentication
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, \Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->is('api/system/*')) {
                return null;
            }
            $retryAfter = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 60));
            return response()->json([
                'message' => "Terlalu banyak percobaan. Coba lagi dalam {$retryAfter} detik.",
                'retry_after' => $retryAfter,
            ], 429, $e->getHeaders());
        });
        \Sentry\Laravel\Integration::handles($exceptions);
    })->create();
