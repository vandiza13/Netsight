<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Vandiza\NetsightCore\Http\Middleware\LicenseGuardMiddleware;
use Vandiza\NetsightCore\Jobs\BulkAcsOperationJob;
use Vandiza\NetsightCore\Jobs\EvaluateAcsAlertsJob;
use Vandiza\NetsightCore\Models\AcsAlert;
use Vandiza\NetsightCore\Models\AcsAlertRule;
use Vandiza\NetsightCore\Services\AcsNotificationService;

class LicenseBackgroundGateTest extends TestCase
{
    use RefreshDatabase;

    private string $privateKey;

    private array $preservedFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['license.key', 'installation.id', 'license-state.json'] as $name) {
            $path = storage_path('app/'.$name);
            $this->preservedFiles[$path] = File::exists($path) ? File::get($path) : null;
            if (File::exists($path)) {
                File::delete($path);
            }
        }

        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($resource);
        openssl_pkey_export($resource, $privateKey);
        $this->privateKey = $privateKey;

        Config::set('netsight.license.central_url', 'https://central.test');
        Config::set('netsight.license.public_key', openssl_pkey_get_details($resource)['key']);
        Config::set('netsight.license.key', '');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        foreach ($this->preservedFiles as $path => $content) {
            if ($content === null) {
                if (File::exists($path)) {
                    File::delete($path);
                }
            } else {
                File::put($path, $content);
            }
        }

        parent::tearDown();
    }

    private function signedPayload(string $key, array $overrides = []): array
    {
        $payload = array_merge([
            'status' => 'valid',
            'plan' => 'trial',
            'max_routers' => 5,
            'expires_at' => now()->addDays(30)->toIso8601String(),
            'first_activated_at' => now()->toIso8601String(),
            'installation_id' => LicenseGuardMiddleware::installationId(),
            'license_key_hash' => hash('sha256', $key),
            'timestamp' => now()->timestamp,
        ], $overrides);

        openssl_sign(
            json_encode($payload, JSON_UNESCAPED_SLASHES),
            $signature,
            $this->privateKey,
            OPENSSL_ALGO_SHA256
        );
        $payload['signature_v2'] = base64_encode($signature);

        return $payload;
    }

    private function installState(string $key, int $lastValidAt, array $overrides = []): void
    {
        File::put(storage_path('app/license.key'), $key);
        LicenseGuardMiddleware::saveSignedState(
            $this->signedPayload($key, $overrides),
            $lastValidAt,
            'panel.example.test'
        );
    }

    private function refake(array $stubs): void
    {
        Http::swap(new HttpFactory);
        Http::fake($stubs);
    }

    public function test_background_work_blocked_without_license_key_and_data_kept(): void
    {
        Http::preventStrayRequests();

        $this->assertFalse(LicenseGuardMiddleware::backgroundWorkAllowed('test'));

        $rule = AcsAlertRule::create([
            'name' => 'RX lemah',
            'rule_type' => 'rx_threshold',
            'threshold_value' => -27,
            'condition' => '<',
            'is_active' => true,
        ]);
        (new EvaluateAcsAlertsJob())->handle(app(AcsNotificationService::class));
        $this->assertSame(0, AcsAlert::count());
        $this->assertDatabaseHas('acs_alert_rules', ['id' => $rule->id]);

        $job = new BulkAcsOperationJob([1, 2], 'reboot', [], null, 'batch-test-license');
        $job->handle(app(\Vandiza\NetsightCore\Services\GenieAcsService::class));
        $this->assertSame('blocked_license', Cache::get('acs_batch_batch-test-license')['status'] ?? null);
    }

    public function test_background_work_allowed_with_fresh_signed_state_without_central_call(): void
    {
        Http::preventStrayRequests();
        $this->installState('NS-TRIAL-KEY', now()->timestamp);

        $this->assertTrue(LicenseGuardMiddleware::backgroundWorkAllowed('test'));
    }

    public function test_background_work_blocked_when_trial_expired(): void
    {
        $this->installState('NS-TRIAL-KEY', now()->subDays(31)->timestamp, [
            'expires_at' => now()->subDay()->toIso8601String(),
            'first_activated_at' => now()->subDays(31)->toIso8601String(),
        ]);
        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response(['error' => 'expired'], 403),
        ]);

        $this->assertFalse(LicenseGuardMiddleware::backgroundWorkAllowed('test'));
    }

    public function test_background_work_offline_grace_72_hours_then_blocked(): void
    {
        $this->installState('NS-TRIAL-KEY', now()->subHours(48)->timestamp);
        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response('down', 500),
        ]);
        $this->assertTrue(LicenseGuardMiddleware::backgroundWorkAllowed('test'));

        Cache::flush();
        $this->installState('NS-TRIAL-KEY', now()->subHours(80)->timestamp);
        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response('down', 500),
        ]);
        $this->assertFalse(LicenseGuardMiddleware::backgroundWorkAllowed('test'));
    }

    public function test_background_work_revalidates_stale_state_and_rejects_invalid(): void
    {
        $this->installState('NS-TRIAL-KEY', now()->subHours(30)->timestamp);
        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response(['error' => 'revoked'], 403),
        ]);

        $this->assertFalse(LicenseGuardMiddleware::backgroundWorkAllowed('test'));
    }

    public function test_background_work_revalidates_missing_state_with_last_domain(): void
    {
        File::put(storage_path('app/license.key'), 'NS-PAID-KEY');
        $payload = $this->signedPayload('NS-PAID-KEY', [
            'plan' => 'paid',
            'expires_at' => null,
            'first_activated_at' => null,
        ]);
        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response($payload, 200),
        ]);

        $this->assertTrue(LicenseGuardMiddleware::backgroundWorkAllowed('test'));
        $this->assertSame('paid', LicenseGuardMiddleware::currentState()['plan'] ?? null);
    }

    public function test_trusted_proxies_only_private_ranges(): void
    {
        $middleware = new \Illuminate\Http\Middleware\TrustProxies;

        $resolve = function (string $remoteAddr) use ($middleware): ?string {
            $request = Request::create('/__test-ip', 'GET', [], [], [], [
                'REMOTE_ADDR' => $remoteAddr,
                'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
                'HTTP_X_FORWARDED_PROTO' => 'https',
            ]);
            $ip = null;
            $middleware->handle($request, function (Request $req) use (&$ip) {
                $ip = $req->ip();

                return response('ok');
            });

            return $ip;
        };

        // Klien publik langsung: X-Forwarded-For palsu diabaikan.
        $this->assertSame('198.51.100.20', $resolve('198.51.100.20'));

        // Proxy privat (Caddy di jaringan Docker): IP asli diteruskan,
        // rate limit login tetap per pengunjung.
        $this->assertSame('203.0.113.9', $resolve('172.17.0.5'));
    }
}
