<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Vandiza\NetsightCore\Http\Middleware\LicenseGuardMiddleware;
use Vandiza\NetsightCore\Models\Router;
use Vandiza\NetsightCore\Models\StaffNoc;

class TrialLicenseClientTest extends TestCase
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
        Cache::forget(LicenseGuardMiddleware::CACHE_KEY);

        // Aktivasi lisensi dan trial wajib sesi admin penuh sejak v1.10.18.
        Sanctum::actingAs(StaffNoc::create([
            'name' => 'Owner Admin',
            'email' => 'owner-admin@example.test',
            'password_hash' => Hash::make('StrongPass!123'),
            'role' => 'ADMIN',
            'is_active' => true,
            'must_change_password' => false,
        ]), ['*']);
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

    private function refake(array $stubs): void
    {
        Http::swap(new HttpFactory);
        Http::fake($stubs);
    }

    private function activate(string $key = 'NS-TRIAL-KEY', array $overrides = []): void
    {
        Http::fake([
            'https://central.test/api/v1/validate-license' => Http::response(
                $this->signedPayload($key, $overrides),
                200
            ),
        ]);

        $this->postJson('/api/settings/license', ['license_key' => $key])
            ->assertOk()
            ->assertJsonPath('success', true);
    }


    public function test_unlicensed_dashboard_features_are_locked_but_activation_is_open(): void
    {
        Sanctum::actingAs(StaffNoc::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password_hash' => Hash::make('StrongPass!123'),
            'role' => 'ADMIN',
            'is_active' => true,
            'must_change_password' => false,
        ]));

        $this->getJson('/api/routers')
            ->assertForbidden()
            ->assertJsonPath('error', 'LICENSE_EXPIRED')
            ->assertJsonPath('message', 'Netsight sudah terpasang. Masukkan kunci lisensi atau aktifkan trial 30 hari untuk membuka dashboard.');

        $this->getJson('/api/settings/license-check')
            ->assertForbidden()
            ->assertJsonPath('status', 'invalid');
    }

    public function test_unlicensed_first_login_can_finish_onboarding_then_dashboard_stays_locked(): void
    {
        $admin = StaffNoc::create([
            'name' => 'Admin Awal',
            'email' => 'admin-awal@example.test',
            'password_hash' => Hash::make('InitialPass!123'),
            'role' => 'ADMIN',
            'is_active' => true,
            'must_change_password' => true,
        ]);
        Sanctum::actingAs($admin, ['*']);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true);
        $this->postJson('/api/settings/trial-request', [
            'business_name' => 'Jaya Net',
            'whatsapp' => '081234567890',
            'email' => 'owner@jaya.net',
            'website' => '',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Selesaikan onboarding dan ganti password admin dulu sebelum aktivasi lisensi.');
        $this->getJson('/api/auth/generate-totp-setup')
            ->assertOk()
            ->assertJsonStructure(['secret', 'qr_code_url']);
        $this->postJson('/api/auth/complete-onboarding', [
            'new_password' => 'NewStrongPass!123',
        ])->assertOk()
            ->assertJsonPath('user.must_change_password', false);

        $this->assertFalse($admin->fresh()->must_change_password);
        $this->getJson('/api/routers')
            ->assertForbidden()
            ->assertJsonPath('error', 'LICENSE_EXPIRED');
        $this->getJson('/api/auth/generate-totp-setup')
            ->assertForbidden()
            ->assertJsonPath('error', 'LICENSE_EXPIRED');
        $this->getJson('/api/settings/license-check')
            ->assertForbidden()
            ->assertJsonPath('status', 'invalid')
            ->assertJsonPath('error', 'LICENSE_EXPIRED')
            ->assertJsonPath('message', 'Netsight sudah terpasang. Masukkan kunci lisensi atau aktifkan trial 30 hari untuk membuka dashboard.');
    }

    public function test_dashboard_trial_click_creates_fills_and_activates_license(): void
    {
        Config::set('netsight.license.machine_fingerprint', hash('sha256', 'machine-a'));
        Http::fake([
            'https://central.test/api/v1/trial-requests' => Http::response([
                'message' => 'Trial siap.',
                'license_key' => 'NS-TRIAL-KEY',
                'expires_after_activation_days' => 30,
            ], 201),
            'https://central.test/api/v1/validate-license' => Http::response(
                $this->signedPayload('NS-TRIAL-KEY'),
                200
            ),
        ]);

        $this->postJson('/api/settings/trial-request', [
            'business_name' => 'Jaya Net',
            'whatsapp' => '0812-3456-7890',
            'email' => 'owner@jaya.net',
            'website' => '',
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('license_key', 'NS-TRIAL-KEY')
            ->assertJsonPath('license.plan', 'trial');

        $this->assertSame('NS-TRIAL-KEY', trim(File::get(storage_path('app/license.key'))));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/v1/trial-requests')
            && $request['installation_id'] === LicenseGuardMiddleware::installationId()
            && $request['machine_fingerprint'] === hash('sha256', 'machine-a'));

        $this->getJson('/api/settings/license-check')
            ->assertOk()
            ->assertJsonPath('status', 'valid');
    }

    public function test_dashboard_trial_duplicate_does_not_unlock_features(): void
    {
        Config::set('netsight.license.machine_fingerprint', hash('sha256', 'machine-a'));
        Http::fake([
            'https://central.test/api/v1/trial-requests' => Http::response([
                'message' => 'Trial sudah pernah dibuat.',
            ], 409),
        ]);

        $this->postJson('/api/settings/trial-request', [
            'business_name' => 'Jaya Net',
            'whatsapp' => '0812-3456-7890',
            'email' => 'owner@jaya.net',
            'website' => '',
        ])->assertStatus(409)->assertJsonPath('success', false);

        $this->assertFileDoesNotExist(storage_path('app/license.key'));
        $this->getJson('/api/settings/license-check')->assertForbidden();
    }

    public function test_paid_license_replaces_active_trial(): void
    {
        $this->activate('NS-TRIAL-KEY');
        $paidPayload = $this->signedPayload('NS-PAID-KEY', [
            'plan' => 'paid',
            'expires_at' => null,
            'max_routers' => 10,
        ]);
        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response($paidPayload, 200),
        ]);

        $admin = StaffNoc::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password_hash' => Hash::make('StrongPass!123'),
            'role' => 'ADMIN',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        Sanctum::actingAs($admin, ['*']);

        $this->postJson('/api/settings/license', ['license_key' => 'NS-PAID-KEY'])
            ->assertOk()
            ->assertJsonPath('license.plan', 'paid');
        $this->assertSame('NS-PAID-KEY', trim(File::get(storage_path('app/license.key'))));
    }

    public function test_installation_id_is_persistent_and_sent_on_activation(): void
    {
        $installationId = LicenseGuardMiddleware::installationId();
        $this->assertTrue(Str::isUuid($installationId));
        $this->assertSame($installationId, LicenseGuardMiddleware::installationId());

        $this->activate();

        Http::assertSent(fn ($request) => $request['installation_id'] === $installationId);
        $this->assertFileExists(storage_path('app/license-state.json'));
        $this->assertSame('trial', LicenseGuardMiddleware::currentState()['plan']);
    }

    public function test_tamper_stale_timestamp_hash_and_installation_mismatch_are_rejected(): void
    {
        $cases = [];

        $tampered = $this->signedPayload('NS-CASE-1');
        $tampered['plan'] = 'paid';
        $tampered['expires_at'] = null;
        $cases[] = ['NS-CASE-1', $tampered];

        $cases[] = ['NS-CASE-2', $this->signedPayload('NS-CASE-2', [
            'timestamp' => time() - 3600,
        ])];

        $cases[] = ['NS-CASE-3', $this->signedPayload('NS-OTHER-KEY')];

        $cases[] = ['NS-CASE-4', $this->signedPayload('NS-CASE-4', [
            'installation_id' => (string) Str::uuid(),
        ])];

        foreach ($cases as [$key, $payload]) {
            $this->refake([
                'https://central.test/api/v1/validate-license' => Http::response($payload, 200),
            ]);
            $this->postJson('/api/settings/license', ['license_key' => $key])
                ->assertForbidden();
            $this->assertFileDoesNotExist(storage_path('app/license.key'));
        }
    }

    public function test_banner_state_when_trial_seven_days_or_less(): void
    {
        $this->activate('NS-TRIAL-KEY', [
            'expires_at' => now()->addDays(6)->addHour()->toIso8601String(),
        ]);

        $this->getJson('/api/settings/license-check')
            ->assertOk()
            ->assertJsonPath('status', 'valid')
            ->assertJsonPath('banner', 'Trial habis 7 hari lagi.');
    }

    public function test_offline_grace_72_hours_and_not_past_expiry(): void
    {
        $this->activate();
        Cache::forget(LicenseGuardMiddleware::CACHE_KEY);

        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response('down', 500),
        ]);
        $this->getJson('/api/settings/license-check')
            ->assertOk()
            ->assertJsonPath('status', 'valid');

        // Lewat 72 jam sejak valid terakhir.
        $statePath = storage_path('app/license-state.json');
        $stored = json_decode(File::get($statePath), true);
        $stored['last_valid_at'] = time() - (73 * 3600);
        File::put($statePath, json_encode($stored));
        Cache::forget(LicenseGuardMiddleware::CACHE_KEY);

        $this->getJson('/api/settings/license-check')->assertForbidden();
    }

    public function test_first_activation_requires_online(): void
    {
        File::put(storage_path('app/license.key'), 'NS-TRIAL-KEY');
        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response('down', 500),
        ]);

        $this->getJson('/api/settings/license-check')->assertForbidden();
    }

    public function test_expired_trial_locks_but_paid_key_unlocks(): void
    {
        $this->activate('NS-TRIAL-KEY', [
            'expires_at' => now()->addHour()->toIso8601String(),
        ]);

        $this->travel(2)->hours();
        Cache::forget(LicenseGuardMiddleware::CACHE_KEY);
        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response([
                'status' => 'invalid',
                'message' => 'Trial habis.',
            ], 403),
        ]);
        $this->getJson('/api/settings/license-check')->assertForbidden();

        $paidPayload = $this->signedPayload('NS-PAID-KEY', [
            'plan' => 'paid',
            'expires_at' => null,
            'max_routers' => 10,
        ]);
        $this->refake([
            'https://central.test/api/v1/validate-license' => Http::response($paidPayload, 200),
        ]);
        $this->postJson('/api/settings/license', ['license_key' => 'NS-PAID-KEY'])
            ->assertOk()
            ->assertJsonPath('license.plan', 'paid');
        $this->getJson('/api/settings/license-check')
            ->assertOk()
            ->assertJsonPath('banner', null);
    }

    public function test_max_routers_enforced_from_signed_state(): void
    {
        $this->activate('NS-TRIAL-KEY', ['max_routers' => 2]);

        foreach (range(1, 2) as $i) {
            $router = new Router;
            $router->name = "Router {$i}";
            $router->host = "10.0.0.{$i}";
            $router->api_user = 'admin';
            $router->api_port = 8728;
            $router->credential = 'secret';
            $router->sync_offset_minutes = 1;
            $router->status = 'HEALTHY';
            $router->save();
        }

        Sanctum::actingAs(StaffNoc::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password_hash' => Hash::make('StrongPass!123'),
            'role' => 'ADMIN',
            'is_active' => true,
            'must_change_password' => false,
        ]));

        $this->postJson('/api/routers', [
            'name' => 'Router 3',
            'host' => '10.0.0.3',
            'api_port' => 8728,
            'credential' => 'secret',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Batas router tercapai.');

        $this->assertSame(2, Router::count());
    }
}
