<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Mockery;
use Mockery\MockInterface;
use RouterOS\Client;
use Tests\TestCase;
use Vandiza\NetsightCore\Models\AuditLog;
use Vandiza\NetsightCore\Models\Router;
use Vandiza\NetsightCore\Models\StaffNoc;
use Vandiza\NetsightCore\Services\MikrotikApiService;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private StaffNoc $staff;
    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Config::set('netsight.license.key', 'test-license-key');
        Cache::put('netsight_license_status', 'valid', 3600);

        $this->staff = StaffNoc::factory()->create([
            'role' => 'TIER_2',
        ]);

        $this->router = Router::factory()->create([
            'name' => 'Core Router',
            'host' => '10.0.0.1',
        ]);

        $fakeClient = Mockery::mock(Client::class);

        $this->instance(
            MikrotikApiService::class,
            Mockery::mock(MikrotikApiService::class, function (MockInterface $mock) use ($fakeClient) {
                $mock->shouldReceive('connect')->andReturn($fakeClient);
                $mock->shouldReceive('getSystemResource')->andReturn([
                    'cpu_load' => 20,
                    'free_memory' => 1000000,
                    'total_memory' => 2000000,
                ]);
                $mock->shouldReceive('getActivePppoeSession')->andReturn([
                    [
                        '.id' => '*A1B2',
                        'name' => 'test-user',
                        'address' => '10.120.1.15',
                        'caller-id' => 'E4:C3:2A:11:22:33',
                    ],
                ]);
                $mock->shouldReceive('getUserQueueLimit')->andReturn([
                    'name' => '<pppoe-test-user>',
                    'tx_limit' => 5000000,
                    'rx_limit' => 10000000,
                    'burst_limit' => null,
                    'dynamic' => true,
                ]);
                $mock->shouldReceive('cancelTorch')->andReturn(true);
            })
        );
    }

    public function test_torch_inspect_creates_audit_log()
    {
        $response = $this->actingAs($this->staff, 'sanctum')->postJson('/api/torch/inspect', [
            'router_id' => $this->router->id,
            'username' => 'test-user',
        ]);

        $response->assertStatus(200);
        $tag = $response->json('session_tag');

        $this->assertDatabaseHas('audit_logs', [
            'staff_noc_id' => $this->staff->id,
            'action' => 'START_TORCH',
            'target_username' => 'test-user',
            'router_id' => $this->router->id,
        ]);

        $log = AuditLog::where('action', 'START_TORCH')->first();
        $this->assertEquals($tag, $log->metadata['session_tag']);
        $this->assertEquals('<pppoe-test-user>', $log->metadata['interface']);
        $this->assertEquals(20, $log->metadata['cpu_load']);
    }

    public function test_torch_cancel_creates_audit_log()
    {
        $inspectResponse = $this->actingAs($this->staff, 'sanctum')->postJson('/api/torch/inspect', [
            'router_id' => $this->router->id,
            'username' => 'test-user',
        ]);
        $inspectResponse->assertStatus(200);
        $tag = $inspectResponse->json('session_tag');

        $response = $this->actingAs($this->staff, 'sanctum')->postJson("/api/torch/{$tag}/cancel");
        $response->assertStatus(200);

        $this->assertDatabaseHas('audit_logs', [
            'staff_noc_id' => $this->staff->id,
            'action' => 'CANCEL_TORCH',
            'target_username' => 'test-user',
            'router_id' => $this->router->id,
        ]);

        $log = AuditLog::where('action', 'CANCEL_TORCH')->first();
        $this->assertEquals($tag, $log->metadata['session_tag']);
    }
}
