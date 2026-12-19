<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Mockery;
use RouterOS\Client;
use Tests\TestCase;
use Vandiza\NetsightCore\Models\Router;
use Vandiza\NetsightCore\Models\StaffNoc;
use Vandiza\NetsightCore\Models\TorchSession;
use Vandiza\NetsightCore\Services\MikrotikApiService;
use Vandiza\NetsightCore\Services\TorchGuardrailService;

class TorchEngineTest extends TestCase
{
    use RefreshDatabase;

    private StaffNoc $tier1User;
    private StaffNoc $tier2User;
    private StaffNoc $otherTier2User;
    private StaffNoc $adminUser;
    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Config::set('netsight.license.key', 'test-license-key');
        Cache::put('netsight_license_status', 'valid', 3600);

        $this->tier1User = StaffNoc::create([
            'name' => 'Teknisi Lapangan',
            'email' => 'tier1@torch.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'TIER_1',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->tier2User = StaffNoc::create([
            'name' => 'NOC Alpha',
            'email' => 'noc1@torch.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'TIER_2',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->otherTier2User = StaffNoc::create([
            'name' => 'NOC Beta',
            'email' => 'noc2@torch.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'TIER_2',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->adminUser = StaffNoc::create([
            'name' => 'Admin NOC',
            'email' => 'admin@torch.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'ADMIN',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->router = Router::create([
            'name' => 'Core MikroTik',
            'host' => '10.99.99.2',
            'api_user' => 'apiuser',
            'api_port' => 1717,
            'credential_encrypted' => Crypt::encryptString('secret123'),
            'sync_offset_minutes' => 0,
            'status' => 'HEALTHY',
        ]);
    }

    private function mockRouterClient(): Client
    {
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('getSocket')->andReturn(null);
        return $client;
    }

    public function test_torch_inspect_creates_session_acquires_lock_and_populates_snapshot(): void
    {
        $fakeClient = $this->mockRouterClient();

        $this->mock(MikrotikApiService::class, function ($mock) use ($fakeClient) {
            $mock->shouldReceive('connect')->once()->andReturn($fakeClient);
            $mock->shouldReceive('getSystemResource')->once()->andReturn([
                'cpu_load' => 25,
                'free_memory' => 1000000,
                'total_memory' => 2000000,
            ]);
            $mock->shouldReceive('getActivePppoeSession')->once()->andReturn([
                [
                    '.id' => '*A1B2',
                    'name' => 'pelanggan@isp.net',
                    'address' => '10.120.1.15',
                    'caller-id' => 'E4:C3:2A:11:22:33',
                ],
            ]);
            $mock->shouldReceive('getUserQueueLimit')->once()->andReturn([
                'name' => '<pppoe-pelanggan@isp.net>',
                'tx_limit' => 5000000,
                'rx_limit' => 12000000,
                'burst_limit' => null,
                'dynamic' => true,
            ]);
        });

        $response = $this->actingAs($this->tier2User, 'sanctum')
            ->postJson('/api/torch/inspect', [
                'router_id' => $this->router->id,
                'username' => 'pelanggan@isp.net',
            ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'session_tag',
            'interface',
            'caller_id',
            'vendor_name',
            'queue' => ['name', 'tx_limit', 'rx_limit'],
        ]);
        $response->assertJsonPath('vendor_name', 'TP-Link');

        $tag = $response->json('session_tag');

        $this->assertDatabaseHas('torch_sessions', [
            'router_id' => $this->router->id,
            'username' => 'pelanggan@isp.net',
            'session_id_snapshot' => '*A1B2',
            'tag' => $tag,
            'status' => 'RUNNING',
            'initiated_by' => $this->tier2User->id,
        ]);

        $this->assertTrue(app(TorchGuardrailService::class)->isHeartbeatAlive($tag));
    }

    public function test_torch_inspect_rejects_invalid_username_with_422(): void
    {
        $response = $this->actingAs($this->tier2User, 'sanctum')
            ->postJson('/api/torch/inspect', [
                'router_id' => $this->router->id,
                'username' => 'bad;user/inject',
            ]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('torch_sessions', 0);
    }

    public function test_torch_inspect_fails_if_cpu_high(): void
    {
        $fakeClient = $this->mockRouterClient();

        $this->mock(MikrotikApiService::class, function ($mock) use ($fakeClient) {
            $mock->shouldReceive('connect')->once()->andReturn($fakeClient);
            $mock->shouldReceive('getSystemResource')->once()->andReturn([
                'cpu_load' => 95,
            ]);
        });

        $response = $this->actingAs($this->tier2User, 'sanctum')
            ->postJson('/api/torch/inspect', [
                'router_id' => $this->router->id,
                'username' => 'testuser',
            ]);

        $response->assertStatus(503);
        $response->assertJsonFragment(['cpu_load' => 95]);
        $this->assertDatabaseCount('torch_sessions', 0);
    }

    public function test_torch_inspect_enforces_concurrency_limit(): void
    {
        for ($i = 1; $i <= 2; $i++) {
            TorchSession::create([
                'router_id' => $this->router->id,
                'username' => "user{$i}",
                'dynamic_interface' => "<pppoe-user{$i}>",
                'initiated_by' => $this->tier2User->id,
                'tag' => "torch-existing-{$i}",
                'status' => 'RUNNING',
                'started_at' => now(),
            ]);
        }

        $fakeClient = $this->mockRouterClient();

        $this->mock(MikrotikApiService::class, function ($mock) use ($fakeClient) {
            $mock->shouldReceive('connect')->once()->andReturn($fakeClient);
            $mock->shouldReceive('getSystemResource')->once()->andReturn(['cpu_load' => 20]);
            $mock->shouldReceive('getActivePppoeSession')->once()->andReturn([
                ['.id' => '*1', 'name' => 'testuser', 'address' => '10.0.0.5'],
            ]);
        });

        $response = $this->actingAs($this->tier2User, 'sanctum')
            ->postJson('/api/torch/inspect', [
                'router_id' => $this->router->id,
                'username' => 'testuser',
            ]);

        $response->assertStatus(429);
        $this->assertDatabaseCount('torch_sessions', 2);
    }

    public function test_torch_inspect_rolls_back_lock_and_session_on_mid_flight_exception(): void
    {
        $fakeClient = $this->mockRouterClient();

        $this->mock(MikrotikApiService::class, function ($mock) use ($fakeClient) {
            $mock->shouldReceive('connect')->once()->andReturn($fakeClient);
            $mock->shouldReceive('getSystemResource')->once()->andReturn(['cpu_load' => 20]);
            $mock->shouldReceive('getActivePppoeSession')->once()->andReturn([
                ['.id' => '*2', 'name' => 'testuser', 'address' => '10.0.0.6'],
            ]);
            $mock->shouldReceive('getUserQueueLimit')->once()->andThrow(new \RuntimeException('Socket closed'));
        });

        $response = $this->actingAs($this->tier2User, 'sanctum')
            ->postJson('/api/torch/inspect', [
                'router_id' => $this->router->id,
                'username' => 'testuser',
            ]);

        $response->assertStatus(502);

        $session = TorchSession::first();
        $this->assertNotNull($session);
        $this->assertEquals('CANCELLED', $session->status);
        $this->assertFalse(app(TorchGuardrailService::class)->isHeartbeatAlive($session->tag));
    }

    public function test_session_ownership_enforced_for_tier2_but_admin_allowed(): void
    {
        $guardrail = app(TorchGuardrailService::class);
        $tag = 'torch-owned-by-noc1';
        $guardrail->acquireHeartbeatLock($tag);

        TorchSession::create([
            'router_id' => $this->router->id,
            'username' => 'cust01',
            'dynamic_interface' => '<pppoe-cust01>',
            'initiated_by' => $this->tier2User->id,
            'tag' => $tag,
            'status' => 'RUNNING',
            'started_at' => now(),
        ]);

        // Staf TIER_2 lain dilarang mengakses/mengontrol sesi milik NOC Alpha
        $this->actingAs($this->otherTier2User, 'sanctum')
            ->postJson("/api/torch/{$tag}/heartbeat")
            ->assertStatus(403);

        $this->actingAs($this->otherTier2User, 'sanctum')
            ->postJson("/api/torch/{$tag}/cancel")
            ->assertStatus(403);

        $this->actingAs($this->otherTier2User, 'sanctum')
            ->postJson("/api/torch/{$tag}/kick")
            ->assertStatus(403);

        // Pemilik sesi diizinkan
        $this->actingAs($this->tier2User, 'sanctum')
            ->postJson("/api/torch/{$tag}/heartbeat")
            ->assertStatus(200);

        // ADMIN diizinkan membatalkan sesi staf lain
        $this->actingAs($this->adminUser, 'sanctum')
            ->postJson("/api/torch/{$tag}/cancel")
            ->assertStatus(200);
    }

    public function test_refresh_heartbeat_does_not_resurrect_expired_lock(): void
    {
        $tag = 'torch-expired-lock';
        TorchSession::create([
            'router_id' => $this->router->id,
            'username' => 'cust02',
            'dynamic_interface' => '<pppoe-cust02>',
            'initiated_by' => $this->tier2User->id,
            'tag' => $tag,
            'status' => 'RUNNING',
            'started_at' => now(),
        ]);

        // Lock tidak ada di cache (sudah expired / dibersihkan watchdog)
        $response = $this->actingAs($this->tier2User, 'sanctum')
            ->postJson("/api/torch/{$tag}/heartbeat");

        $response->assertStatus(410);
        $this->assertFalse(app(TorchGuardrailService::class)->isHeartbeatAlive($tag));
    }

    public function test_history_search_works_on_sqlite(): void
    {
        TorchSession::create([
            'router_id' => $this->router->id,
            'username' => 'budi@isp.net',
            'dynamic_interface' => '<pppoe-budi@isp.net>',
            'initiated_by' => $this->tier2User->id,
            'tag' => 'torch-hist-1',
            'status' => 'COMPLETED',
            'started_at' => now()->subMinutes(10),
            'ended_at' => now()->subMinutes(8),
            'peak_tx_bps' => 12000000,
            'peak_rx_bps' => 3000000,
        ]);

        $response = $this->actingAs($this->tier2User, 'sanctum')
            ->getJson('/api/torch/history?username=budi');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.username', 'budi@isp.net');
    }

    public function test_ping_ont_normalizes_zero_loss_and_handles_empty_error(): void
    {
        $tag = 'torch-ping-ont-1';
        TorchSession::create([
            'router_id' => $this->router->id,
            'username' => 'cust03',
            'dynamic_interface' => '<pppoe-cust03>',
            'initiated_by' => $this->tier2User->id,
            'tag' => $tag,
            'status' => 'RUNNING',
            'started_at' => now(),
        ]);

        $this->mock(MikrotikApiService::class, function ($mock) {
            $mock->shouldReceive('getActivePppoeSession')->twice()->andReturn([
                ['name' => 'cust03', 'address' => '10.120.2.20'],
            ]);
            // RouterOS mengembalikan packet-loss "0" tanpa '%'
            $mock->shouldReceive('pingUser')->once()->andReturn([
                [
                    'sent' => '5',
                    'received' => '5',
                    'packet-loss' => '0',
                    'min-rtt' => '11ms',
                    'avg-rtt' => '14ms',
                    'max-rtt' => '19ms',
                ],
            ]);
            // Panggilan kedua: router gagal / hasil kosong
            $mock->shouldReceive('pingUser')->once()->andReturn([]);
        });

        $okRes = $this->actingAs($this->tier2User, 'sanctum')
            ->postJson("/api/torch/{$tag}/ping-ont");

        $okRes->assertStatus(200);
        $okRes->assertJsonPath('data.packet_loss', '0%');
        $okRes->assertJsonPath('data.packet_loss_pct', 0);

        $errRes = $this->actingAs($this->tier2User, 'sanctum')
            ->postJson("/api/torch/{$tag}/ping-ont");

        $errRes->assertStatus(502);
    }

    public function test_user_logs_prevents_substring_false_positives(): void
    {
        $tag = 'torch-logs-ani';
        TorchSession::create([
            'router_id' => $this->router->id,
            'username' => 'ani',
            'dynamic_interface' => '<pppoe-ani>',
            'initiated_by' => $this->tier2User->id,
            'tag' => $tag,
            'status' => 'RUNNING',
            'started_at' => now(),
        ]);

        $this->mock(MikrotikApiService::class, function ($mock) {
            $mock->shouldReceive('getSystemLogs')->once()->andReturn([
                ['time' => '10:00:01', 'message' => 'anisa: disconnected (user request)'],
                ['time' => '10:00:02', 'message' => '<pppoe-dani> connected'],
                ['time' => '10:00:03', 'message' => '<pppoe-ani> connected'],
                ['time' => '10:00:04', 'message' => 'ani: disconnected (LINK FAILURE)'],
            ]);
        });

        $response = $this->actingAs($this->tier2User, 'sanctum')
            ->getJson("/api/torch/{$tag}/user-logs");

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.message', '<pppoe-ani> connected');
        $response->assertJsonPath('data.1.message', 'ani: disconnected (LINK FAILURE)');
        $this->assertStringContainsString('Kabel Optik', $response->json('data.1.category'));
    }

    public function test_snmp_debug_endpoint_requires_admin_role(): void
    {
        $this->actingAs($this->tier1User, 'sanctum')
            ->getJson("/api/routers/{$this->router->id}/test-snmp")
            ->assertStatus(403);

        $this->actingAs($this->tier2User, 'sanctum')
            ->getJson("/api/routers/{$this->router->id}/test-snmp")
            ->assertStatus(403);
    }
}
