<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Vandiza\NetsightCore\Http\Middleware\LicenseGuardMiddleware;
use Vandiza\NetsightCore\Models\StaffNoc;

class LicenseHardeningTest extends TestCase
{
    use RefreshDatabase;

    private string $privateKey;
    private string $publicKey;
    private string $licenseFile;
    private ?string $originalLicenseContent = null;
    private bool $hadLicenseFile = false;
    private array $preservedFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['installation.id', 'license-state.json'] as $name) {
            $path = storage_path('app/' . $name);
            $this->preservedFiles[$path] = File::exists($path) ? File::get($path) : null;
            if (File::exists($path)) {
                File::delete($path);
            }
        }

        $this->licenseFile = storage_path('app/license.key');
        if (File::exists($this->licenseFile)) {
            $this->hadLicenseFile = true;
            $this->originalLicenseContent = File::get($this->licenseFile);
            File::delete($this->licenseFile);
        }

        // Generate ephemeral RSA keypair for deterministic signature verification
        $res = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        if ($res === false) {
            $opensslConf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
            $res = openssl_pkey_new([
                'config' => $opensslConf,
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ]);
        }
        $this->assertNotFalse($res, 'Failed to generate RSA keypair for test.');

        openssl_pkey_export($res, $privKey, null, file_exists(dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf') ? ['config' => dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf'] : null);
        $details = openssl_pkey_get_details($res);

        $this->privateKey = $privKey;
        $this->publicKey = $details['key'];

        Config::set('netsight.license.central_url', 'https://central.test');
        Config::set('netsight.license.public_key', $this->publicKey);
        Config::set('netsight.license.key', '');
        Cache::forget(LicenseGuardMiddleware::CACHE_KEY);

        // Aktivasi lisensi wajib sesi admin penuh sejak v1.10.18.
        Sanctum::actingAs($this->createStaff('ADMIN'), ['*']);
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

        if ($this->hadLicenseFile && $this->originalLicenseContent !== null) {
            File::put($this->licenseFile, $this->originalLicenseContent);
        } elseif (File::exists($this->licenseFile)) {
            File::delete($this->licenseFile);
        }

        parent::tearDown();
    }

    private function signedPayload(string $status = 'valid', ?int $maxRouters = 10, string $licenseKey = 'NS-VALID-KEY-1234'): array
    {
        $payload = [
            'status' => $status,
            'plan' => 'paid',
            'max_routers' => $maxRouters,
            'expires_at' => now()->addYear()->toIso8601String(),
            'first_activated_at' => null,
            'installation_id' => LicenseGuardMiddleware::installationId(),
            'license_key_hash' => hash('sha256', $licenseKey),
            'timestamp' => time(),
        ];

        openssl_sign(json_encode($payload, JSON_UNESCAPED_SLASHES), $signature, $this->privateKey, OPENSSL_ALGO_SHA256);
        $payload['signature_v2'] = base64_encode($signature);

        return $payload;
    }

    private function createStaff(string $role): StaffNoc
    {
        return StaffNoc::create([
            'name' => "User {$role}",
            'email' => strtolower($role) . '-' . \Illuminate\Support\Str::random(6) . '@example.test',
            'password_hash' => Hash::make('StrongPass!123'),
            'role' => $role,
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    public function test_unlicensed_system_accepts_valid_signed_key_and_does_not_wipe_unrelated_cache(): void
    {
        Cache::put('unrelated_sentinel_key', 'keep-me', 600);

        Http::fake([
            'https://central.test/api/v1/validate-license' => Http::response($this->signedPayload('valid', 10, 'NS-VALID-KEY-1234'), 200),
        ]);

        $response = $this->postJson('/api/settings/license', [
            'license_key' => 'NS-VALID-KEY-1234',
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertFileExists($this->licenseFile);
        $this->assertSame('NS-VALID-KEY-1234', trim(File::get($this->licenseFile)));
        $this->assertSame('valid', Cache::get(LicenseGuardMiddleware::CACHE_KEY));
        $this->assertSame('keep-me', Cache::get('unrelated_sentinel_key'));
    }

    public function test_missing_signature_is_rejected_and_not_persisted(): void
    {
        Http::fake([
            'https://central.test/api/v1/validate-license' => Http::response([
                'status' => 'valid',
                'max_routers' => 50,
            ], 200),
        ]);

        $response = $this->postJson('/api/settings/license', [
            'license_key' => 'NS-UNSIGNED-SPOOF',
        ]);

        $response->assertStatus(403)->assertJson(['success' => false]);
        $this->assertFileDoesNotExist($this->licenseFile);
    }

    public function test_tampered_signature_is_rejected_and_not_persisted(): void
    {
        $payload = $this->signedPayload('valid', 10, 'NS-TAMPERED-KEY');
        $payload['max_routers'] = 9999; // tamper after signing

        Http::fake([
            'https://central.test/api/v1/validate-license' => Http::response($payload, 200),
        ]);

        $response = $this->postJson('/api/settings/license', [
            'license_key' => 'NS-TAMPERED-KEY',
        ]);

        $response->assertStatus(403)->assertJson(['success' => false]);
        $this->assertFileDoesNotExist($this->licenseFile);
    }

    public function test_empty_public_key_fails_closed_in_production(): void
    {
        Config::set('netsight.license.public_key', '');
        $origEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            Http::fake([
                'https://central.test/api/v1/validate-license' => Http::response([
                    'status' => 'valid',
                ], 200),
            ]);

            $response = $this->postJson('/api/settings/license', [
                'license_key' => 'NS-ANY-KEY',
            ]);

            $response->assertStatus(403)->assertJson(['success' => false]);
            $this->assertFileDoesNotExist($this->licenseFile);
        } finally {
            $this->app['env'] = $origEnv;
        }
    }

    public function test_central_outage_returns_503_without_overwriting_existing_license(): void
    {
        File::put($this->licenseFile, 'NS-EXISTING-KEY');

        Http::fake([
            'https://central.test/api/v1/validate-license' => Http::response('Server Error', 500),
        ]);

        $response = $this->postJson('/api/settings/license', [
            'license_key' => 'NS-NEW-UNVERIFIED',
        ]);

        $response->assertStatus(503)->assertJson(['success' => false]);
        $this->assertSame('NS-EXISTING-KEY', trim(File::get($this->licenseFile)));
    }

    public function test_active_license_blocks_unauthenticated_and_non_admin_replacement(): void
    {
        File::put($this->licenseFile, 'NS-ACTIVE-KEY');
        Cache::put(LicenseGuardMiddleware::CACHE_KEY, 'valid', 3600);

        Http::fake([
            'https://central.test/api/v1/validate-license' => Http::response($this->signedPayload('valid', 10, 'NS-REPLACE-ADMIN'), 200),
        ]);

        // Unauthenticated
        auth()->forgetGuards();
        $this->postJson('/api/settings/license', ['license_key' => 'NS-REPLACE-1'])
            ->assertStatus(401);
        $this->assertSame('NS-ACTIVE-KEY', trim(File::get($this->licenseFile)));

        // Non-admin (TIER_2)
        Sanctum::actingAs($this->createStaff('TIER_2'));
        $this->postJson('/api/settings/license', ['license_key' => 'NS-REPLACE-2'])
            ->assertStatus(403);
        $this->assertSame('NS-ACTIVE-KEY', trim(File::get($this->licenseFile)));

        // Admin allowed
        Sanctum::actingAs($this->createStaff('ADMIN'), ['*']);
        $this->postJson('/api/settings/license', ['license_key' => 'NS-REPLACE-ADMIN'])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertSame('NS-REPLACE-ADMIN', trim(File::get($this->licenseFile)));
    }

    public function test_license_key_rejects_control_characters(): void
    {
        $response = $this->postJson('/api/settings/license', [
            'license_key' => "NS-KEY\nAPP_DEBUG=true",
        ]);

        $response->assertStatus(422);
        $this->assertFileDoesNotExist($this->licenseFile);
    }

    public function test_version_config_reads_version_file(): void
    {
        $expected = trim(File::get(base_path('VERSION')));
        $this->assertSame($expected, config('netsight.version'));
    }

    public function test_debug_log_route_is_not_registered(): void
    {
        $routes = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->map(fn ($r) => $r->uri());

        $this->assertFalse($routes->contains('debug-log'));
    }

    public function test_demo_endpoint_respects_config_demo_mode(): void
    {
        Config::set('netsight.license.key', 'test-license-key');
        Cache::put(LicenseGuardMiddleware::CACHE_KEY, 'valid', 3600);
        Config::set('netsight.demo_mode', false);

        $this->postJson('/api/demo/start')->assertStatus(403);
    }
}
