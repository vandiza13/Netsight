<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Vandiza\NetsightCore\Http\Controllers\Api\SystemUpdateController;
use Vandiza\NetsightCore\Http\Middleware\LicenseGuardMiddleware;
use Vandiza\NetsightCore\Models\StaffNoc;

class SystemUpdateCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('netsight.license.key', 'test-license-key');
        Cache::put(LicenseGuardMiddleware::CACHE_KEY, 'valid', 3600);
        Cache::forget(SystemUpdateController::CACHE_KEY);
        Config::set('netsight.version', '1.9.0');
        Config::set('netsight.updates.enabled', true);
        Config::set('netsight.updates.channel', 'stable');
        Config::set('netsight.updates.releases_url', 'https://central.test/api/v1/releases');
        Config::set('netsight.updates.github_repo', 'vandiza13/Netsight');
    }

    private function createStaff(string $role): StaffNoc
    {
        return StaffNoc::create([
            'name' => "User {$role}",
            'email' => strtolower($role) . '@example.test',
            'password_hash' => Hash::make('StrongPass!123'),
            'role' => $role,
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    private function releaseAssets(string $version): array
    {
        $names = ['release-manifest.json', 'SHA256SUMS', "netsight-bundle-{$version}.tar.zst", 'netsight-ctl', 'netsight-updater.py', 'compose.base.yml', 'env.defaults', 'mongo-init.js', 'install.sh'];
        $assets = [];
        foreach ($names as $name) {
            $assets[$name] = "https://central.test/releases/v{$version}/{$name}";
        }
        return $assets;
    }

    public function test_non_admin_cannot_access_system_version_endpoint(): void
    {
        Sanctum::actingAs($this->createStaff('TIER_1'));
        $this->getJson('/api/system/version')->assertStatus(403);

        Sanctum::actingAs($this->createStaff('TIER_2'));
        $this->getJson('/api/system/version')->assertStatus(403);
    }

    public function test_admin_sees_available_update_and_sanitizes_changelog_url(): void
    {
        Http::fake([
            'https://central.test/api/v1/releases*' => Http::response([
                'version' => 'v1.10.0',
                'min_from_version' => '1.9.0',
                'requires_vpn_restart' => true,
                'requires_acs_setup' => false,
                'breaking_changes' => ['Rename old queue'],
                'changelog_url' => 'javascript:alert(1)',
                'assets' => $this->releaseAssets('1.10.0'),
            ], 200),
        ]);

        Sanctum::actingAs($this->createStaff('ADMIN'));
        $res = $this->getJson('/api/system/version');

        $res->assertOk()
            ->assertJson([
                'current_version' => '1.9.0',
                'latest_version' => '1.10.0',
                'update_available' => true,
                'requires_vpn_restart' => true,
                'requires_acs_setup' => false,
                'breaking_changes' => ['Rename old queue'],
                'changelog_url' => 'https://netsight.xyz/changelog#v1.10.0',
                'update_command' => 'sudo netsight-ctl update',
                'check_status' => 'ok',
            ]);
    }

    public function test_offline_airgapped_network_returns_graceful_200(): void
    {
        Http::fake([
            'https://central.test/api/v1/releases*' => Http::response('Down', 503),
            'https://api.github.com/repos/vandiza13/Netsight/releases/latest' => Http::response('Down', 503),
        ]);

        Sanctum::actingAs($this->createStaff('ADMIN'));
        $this->getJson('/api/system/version')
            ->assertOk()
            ->assertJson([
                'current_version' => '1.9.0',
                'update_available' => false,
                'check_status' => 'offline',
            ]);
    }

    public function test_refresh_query_bypasses_cached_release_info(): void
    {
        Cache::put(SystemUpdateController::CACHE_KEY, [
            'check_status' => 'ok',
            'latest_version' => '1.9.0',
            'min_from_version' => '1.9.0',
            'requires_vpn_restart' => false,
            'requires_acs_setup' => false,
            'breaking_changes' => [],
            'changelog_url' => null,
            'checked_at' => now()->toIso8601String(),
        ], 3600);

        Http::fake([
            'https://central.test/api/v1/releases*' => Http::response([
                'version' => '1.9.1',
                'changelog_url' => 'https://netsight.xyz/changelog#v1.9.1',
                'assets' => $this->releaseAssets('1.9.1'),
            ], 200),
        ]);

        Sanctum::actingAs($this->createStaff('ADMIN'));
        $this->getJson('/api/system/version')->assertJson(['update_available' => false]);
        $this->getJson('/api/system/version?refresh=1')->assertJson([
            'latest_version' => '1.9.1',
            'update_available' => true,
            'changelog_url' => 'https://netsight.xyz/changelog#v1.9.1',
        ]);
    }

    public function test_disabled_update_check_makes_no_outbound_http_calls(): void
    {
        Config::set('netsight.updates.enabled', false);
        Http::fake();

        Sanctum::actingAs($this->createStaff('ADMIN'));
        $this->getJson('/api/system/version')
            ->assertOk()
            ->assertJson([
                'check_status' => 'disabled',
                'update_available' => false,
            ]);

        Http::assertNothingSent();
    }

    public function test_admin_can_queue_update_once_and_non_admin_cannot(): void
    {
        $dir = sys_get_temp_dir() . '/netsight-updater-test-' . uniqid();
        mkdir($dir . '/queue', 0770, true);
        file_put_contents($dir . '/host-updater.installed', $dir);
        Config::set('netsight.updates.updater_dir', $dir);
        Http::fake([
            'https://central.test/api/v1/releases*' => Http::response([
                'version' => '1.10.0',
                'min_from_version' => '1.9.0',
                'assets' => $this->releaseAssets('1.10.0'),
            ], 200),
        ]);

        Sanctum::actingAs($this->createStaff('TIER_2'));
        $this->postJson('/api/system/update', ['confirm_version' => '1.10.0'])->assertStatus(403);

        Sanctum::actingAs($this->createStaff('ADMIN'));
        $this->postJson('/api/system/update', ['confirm_version' => '1.10.0'])
            ->assertStatus(202)
            ->assertJson(['target_version' => '1.10.0']);
        $this->assertFileExists($dir . '/queue/request.json');
        $request = json_decode(file_get_contents($dir . '/queue/request.json'), true);
        $this->assertSame('1.10.0', $request['target_version']);
        $this->assertArrayNotHasKey('command', $request);

        $this->postJson('/api/system/update', ['confirm_version' => '1.10.0'])->assertStatus(409);
        $this->getJson('/api/system/update/status')->assertOk()->assertJsonPath('update_status.state', 'queued');
    }

    public function test_update_rejects_wrong_confirmed_version(): void
    {
        $dir = sys_get_temp_dir() . '/netsight-updater-test-' . uniqid();
        mkdir($dir . '/queue', 0770, true);
        file_put_contents($dir . '/host-updater.installed', $dir);
        Config::set('netsight.updates.updater_dir', $dir);
        Http::fake([
            'https://central.test/api/v1/releases*' => Http::response([
                'version' => '1.10.0',
                'assets' => $this->releaseAssets('1.10.0'),
            ], 200),
        ]);
        Sanctum::actingAs($this->createStaff('ADMIN'));
        $this->postJson('/api/system/update', ['confirm_version' => '9.9.9'])->assertStatus(422);
        $this->assertFileDoesNotExist($dir . '/queue/request.json');
    }

    public function test_real_admin_can_queue_update_on_demo_instance_but_sandbox_cannot(): void
    {
        $dir = sys_get_temp_dir() . '/netsight-updater-test-' . uniqid();
        mkdir($dir . '/queue', 0770, true);
        file_put_contents($dir . '/host-updater.installed', $dir);
        Config::set('netsight.updates.updater_dir', $dir);
        Config::set('netsight.demo_mode', true);
        Http::fake([
            'https://central.test/api/v1/releases*' => Http::response([
                'version' => '1.10.0',
                'assets' => $this->releaseAssets('1.10.0'),
            ], 200),
        ]);

        Sanctum::actingAs($this->createStaff('ADMIN'));
        $this->withHeader('X-Demo-Schema', 'demo_test')
            ->postJson('/api/system/update', ['confirm_version' => '1.10.0'])
            ->assertStatus(403);
        $this->assertFileDoesNotExist($dir . '/queue/request.json');

        $this->withoutHeader('X-Demo-Schema')
            ->postJson('/api/system/update', ['confirm_version' => '1.10.0'])
            ->assertStatus(202);
        $this->assertFileExists($dir . '/queue/request.json');
    }

    public function test_missing_updater_mount_reports_block_reason(): void
    {
        Config::set('netsight.updates.updater_dir', sys_get_temp_dir() . '/netsight-updater-missing-' . uniqid());
        Http::fake([
            'https://central.test/api/v1/releases*' => Http::response([
                'version' => '1.10.0',
                'assets' => $this->releaseAssets('1.10.0'),
            ], 200),
        ]);

        Sanctum::actingAs($this->createStaff('ADMIN'));
        $this->getJson('/api/system/version')->assertOk()->assertJson([
            'update_available' => true,
            'updater_available' => false,
            'update_block_reason' => 'Host updater belum terhubung ke aplikasi.',
        ]);
    }

    public function test_version_checks_do_not_consume_update_rate_limit(): void
    {
        $dir = sys_get_temp_dir() . '/netsight-updater-test-' . uniqid();
        mkdir($dir . '/queue', 0770, true);
        file_put_contents($dir . '/host-updater.installed', $dir);
        Config::set('netsight.updates.updater_dir', $dir);
        Http::fake([
            'https://central.test/api/v1/releases*' => Http::response([
                'version' => '1.10.0',
                'assets' => $this->releaseAssets('1.10.0'),
            ], 200),
        ]);
        Sanctum::actingAs($this->createStaff('ADMIN'));

        // Lebih dari batas lama 10/menit: bucket cek versi terpisah dari bucket update.
        for ($i = 0; $i < 15; $i++) {
            $this->getJson('/api/system/version')->assertOk();
        }
        $this->postJson('/api/system/update', ['confirm_version' => '1.10.0'])->assertStatus(202);

        // Batas update 10/menit tetap ada sebagai pagar anti abuse.
        for ($i = 0; $i < 9; $i++) {
            $this->postJson('/api/system/update', ['confirm_version' => '1.10.0'])->assertStatus(409);
        }
        $this->postJson('/api/system/update', ['confirm_version' => '1.10.0'])
            ->assertStatus(429)
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Terlalu banyak percobaan. Coba lagi dalam '))
            ->assertJsonStructure(['retry_after']);
    }
}
