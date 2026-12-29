<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Vandiza\NetsightCore\Http\Middleware\AuditLogMiddleware;
use Vandiza\NetsightCore\Jobs\PollOltSnmpJob;
use Vandiza\NetsightCore\Jobs\PollRouterSnmpJob;
use Vandiza\NetsightCore\Models\AuditLog;
use Vandiza\NetsightCore\Models\Olt;
use Vandiza\NetsightCore\Models\Router;
use Vandiza\NetsightCore\Models\StaffNoc;
use Vandiza\NetsightCore\Services\OltProfileManager;
use Vandiza\NetsightCore\Services\SnmpHealthService;

class SnmpHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Config::set('netsight.license.key', 'test-license-key');
        Cache::put('netsight_license_status', 'valid', 3600);
    }

    private function staff(string $role): StaffNoc
    {
        return StaffNoc::factory()->create(['role' => $role]);
    }

    private function routerWithCommunity(string $community = 'rahasia-uji'): Router
    {
        return Router::factory()->create([
            'host' => '10.0.0.1',
            'snmp_community' => $community,
            'monitored_interface' => 'ether1',
        ]);
    }

    public function test_poll_jobs_unique_per_bucket_and_on_snmp_queue(): void
    {
        $router = $this->routerWithCommunity();
        $a = new PollRouterSnmpJob($router, 'traffic', 1000000000);
        $b = new PollRouterSnmpJob($router, 'traffic', 1000000005);
        $c = new PollRouterSnmpJob($router, 'traffic', 1000000010);
        $h = new PollRouterSnmpJob($router, 'health', 1000000000);
        $this->assertSame($a->uniqueId(), $b->uniqueId());
        $this->assertNotSame($a->uniqueId(), $c->uniqueId());
        $this->assertNotSame($a->uniqueId(), $h->uniqueId());
        $this->assertSame('snmp', $a->queue);
        $this->assertSame(1, $a->tries);
        $this->assertLessThan(360, $a->timeout);

        $olt = Olt::create(['name' => 'OLT Uji', 'ip_address' => '10.0.0.2', 'snmp_community' => 'rahasia-uji', 'vendor_code' => 'hioso']);
        $oj = new PollOltSnmpJob($olt);
        $this->assertSame('snmp', $oj->queue);
        $this->assertSame(1, $oj->tries);
        $this->assertLessThan(360, $oj->timeout);
        $this->assertSame('olt-' . $olt->id, $oj->uniqueId());
    }

    public function test_stale_poll_job_is_skipped(): void
    {
        $router = $this->routerWithCommunity();
        $job = new PollRouterSnmpJob($router, 'traffic', now()->timestamp - 3600);
        $job->handle(app(\Vandiza\NetsightCore\Services\SnmpTrafficService::class), app(SnmpHealthService::class));
        $this->assertNull(Cache::get('router_live_traffic_' . $router->id));
        $this->assertNull($router->fresh()->last_polled_at);
    }

    public function test_health_failure_is_null_not_fake_zero(): void
    {
        $failed = SnmpHealthService::failed('SNMP tidak merespons');
        $this->assertSame('failed', $failed['status']);
        $this->assertNull($failed['cpu_load']);
        $this->assertNull($failed['ram_total']);
        $this->assertNull($failed['uptime']);

        $router = $this->routerWithCommunity();
        $router->host = '127.0.0.1';
        $start = microtime(true);
        $health = (new SnmpHealthService())->getHealth($router);
        $this->assertLessThan(10, microtime(true) - $start);
        $this->assertSame('failed', $health['status']);
        $this->assertNull($health['cpu_load']);
    }

    public function test_community_encrypted_at_rest_and_hidden_from_api(): void
    {
        $router = $this->routerWithCommunity();
        $raw = DB::table('routers')->where('id', $router->id)->value('snmp_community');
        $this->assertNotSame('rahasia-uji', $raw);
        $this->assertSame('rahasia-uji', $router->fresh()->snmp_community);
        $this->assertArrayNotHasKey('snmp_community', $router->fresh()->toArray());
        $this->assertTrue($router->fresh()->snmp_community_configured);

        // Data lama plaintext tetap terbaca.
        DB::table('routers')->where('id', $router->id)->update(['snmp_community' => 'lama-plaintext']);
        $this->assertSame('lama-plaintext', $router->fresh()->snmp_community);

        $token = $this->staff('TIER_1')->createToken('test', ['*'])->plainTextToken;
        $res = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/routers');
        $res->assertOk();
        $this->assertStringNotContainsString('lama-plaintext', $res->getContent());
        $this->assertStringNotContainsString('"snmp_community":', $res->getContent());

        $olt = Olt::create(['name' => 'OLT Uji', 'ip_address' => '10.0.0.2', 'snmp_community' => 'rahasia-olt', 'vendor_code' => 'hioso']);
        $res = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/olts');
        $res->assertOk();
        $this->assertStringNotContainsString('rahasia-olt', $res->getContent());
        $this->assertStringNotContainsString('"snmp_community":', $res->getContent());
    }

    public function test_audit_redacts_community(): void
    {
        $out = AuditLogMiddleware::sanitizeForAudit([
            'snmp_community' => 'rahasia-uji',
            'nested' => ['community' => 'rahasia-uji', 'name' => 'OLT'],
        ]);
        $this->assertSame('[REDACTED]', $out['snmp_community']);
        $this->assertSame('[REDACTED]', $out['nested']['community']);
        $this->assertSame('OLT', $out['nested']['name']);
    }

    public function test_debug_oid_admin_only_and_validated(): void
    {
        foreach (['TIER_1', 'TIER_2'] as $role) {
            $token = $this->staff($role)->createToken('test', ['*'])->plainTextToken;
            $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/olts/debug-oid', ['ip_address' => '10.0.0.2', 'snmp_community' => 'x', 'oid' => '1.3.6.1.2.1.1'])
                ->assertStatus(403);
        }
    }

    public function test_debug_oid_admin_validation(): void
    {
        $token = $this->staff('ADMIN')->createToken('test', ['*'])->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/olts/debug-oid', ['ip_address' => '169.254.169.254', 'snmp_community' => 'x', 'oid' => '1.3.6.1.2.1.1'])
            ->assertStatus(422);
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/olts/debug-oid', ['ip_address' => '10.0.0.2', 'snmp_community' => 'x', 'oid' => 'bukan-oid'])
            ->assertStatus(422);
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/olts/debug-oid', ['ip_address' => '10.0.0.2', 'oid' => '1.3.6.1.2.1.1'])
            ->assertStatus(422);
        // Audit tidak menyimpan community.
        $this->assertStringNotContainsString('rahasia-debug', (string) AuditLog::query()->pluck('metadata')->implode(' '));
    }

    public function test_profiles_deduped_and_unverified_marked(): void
    {
        $profiles = OltProfileManager::getProfiles();
        $codes = array_column($profiles, 'code');
        $this->assertSame($codes, array_values(array_unique($codes)));
        $byCode = array_column($profiles, null, 'code');
        $this->assertTrue($byCode['vsol_epon']['verified']);
        $this->assertFalse($byCode['fiberhome_gpon']['verified']);
        $this->assertFalse($byCode['tplink_gpon']['verified']);
        $this->assertFalse($byCode['cdata_gpon']['verified']);
    }

    public function test_olt_store_requires_community_no_public_default(): void
    {
        $token = $this->staff('ADMIN')->createToken('test', ['*'])->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/olts', ['name' => 'OLT', 'ip_address' => '10.0.0.9', 'vendor_code' => 'hioso'])
            ->assertStatus(422);
    }
}
