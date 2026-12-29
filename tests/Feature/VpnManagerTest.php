<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Vandiza\NetsightCore\Models\AuditLog;
use Vandiza\NetsightCore\Models\Router;
use Vandiza\NetsightCore\Models\StaffNoc;
use Vandiza\NetsightCore\Models\VpnPeer;
use Vandiza\NetsightCore\Services\VpnManagerService;

class VpnManagerTest extends TestCase
{
    use RefreshDatabase;

    private StaffNoc $tier1;
    private StaffNoc $tier2;
    private StaffNoc $admin;
    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('netsight.license.key', 'test-license-key');
        Cache::put('netsight_license_status', 'valid', 3600);

        // Simulate On-Premise / offline socket path so tests never touch host sockets
        Config::set('netsight.vpn.enabled', false);
        Config::set('netsight.vpn.socket_path', '/nonexistent/netsight-vpn-test.sock');
        Config::set('netsight.vpn.public_host', '203.0.113.99');
        Config::set('netsight.vpn.wg_subnet', '10.10.70.0/24');
        Config::set('netsight.vpn.ovpn_subnet', '10.10.60.0/24');

        $this->tier1 = StaffNoc::create([
            'name' => 'Teknisi Lapangan',
            'email' => 'tier1-vpn@netsight.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'TIER_1',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->tier2 = StaffNoc::create([
            'name' => 'Staf NOC',
            'email' => 'tier2-vpn@netsight.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'TIER_2',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->admin = StaffNoc::create([
            'name' => 'Super Admin',
            'email' => 'admin-vpn@netsight.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'ADMIN',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->router = Router::create([
            'name' => 'POP-Pusat CCR2116',
            'host' => '192.168.88.1',
            'api_user' => 'admin',
            'api_port' => 8728,
            'credential_encrypted' => Crypt::encryptString('secret-router-pass'),
            'sync_offset_minutes' => 15,
            'status' => 'HEALTHY',
        ]);
    }

    public function test_rbac_enforces_tier2_status_and_admin_only_peer_management(): void
    {
        // TIER_1 blocked from status & peer CRUD
        $this->actingAs($this->tier1)->getJson('/api/vpn/status')->assertStatus(403);
        $this->actingAs($this->tier1)->getJson('/api/vpn/peers')->assertStatus(403);
        $this->actingAs($this->tier1)->postJson('/api/vpn/peers', [
            'name' => 'Blocked Peer',
            'protocol' => 'wireguard',
        ])->assertStatus(403);

        // TIER_2 allowed read-only status, blocked from peer CRUD
        $this->actingAs($this->tier2)
            ->getJson('/api/vpn/status')
            ->assertStatus(200)
            ->assertJsonPath('data.agent_reachable', false)
            ->assertJsonPath('data.wg_subnet', '10.10.70.0/24')
            ->assertJsonPath('data.ovpn_subnet', '10.10.60.0/24');

        $this->actingAs($this->tier2)->getJson('/api/vpn/peers')->assertStatus(403);
        $this->actingAs($this->tier2)->postJson('/api/vpn/peers', [
            'name' => 'Blocked Peer',
            'protocol' => 'wireguard',
        ])->assertStatus(403);

        // ADMIN allowed everywhere
        $this->actingAs($this->admin)->getJson('/api/vpn/peers')->assertStatus(200);
    }

    private function mockHealthyVpnAgent(): void
    {
        $serverKeys = (new VpnManagerService())->generateWireguardKeypair();
        $mock = \Mockery::mock(VpnManagerService::class)->makePartial();
        $mock->shouldReceive('getAgentHealth')->andReturn([
            'ok' => true,
            'wg_up' => true,
            'ovpn_up' => true,
            'wg_server_public_key' => $serverKeys['public_key'],
            'wg_server_ip' => '10.10.70.1',
            'wg_prefix' => 24,
            'wg_port' => 51820,
            'ovpn_server_ip' => '10.10.60.1',
            'ovpn_port' => 1194,
        ]);
        $this->app->instance(VpnManagerService::class, $mock);
    }

    public function test_admin_full_lifecycle_wireguard_and_openvpn_peers_with_encrypted_storage_and_clean_audit(): void
    {
        $this->mockHealthyVpnAgent();

        // 1. Create WireGuard (ROS v7+) peer linked to router with auto_apply_router_host
        $wgRes = $this->actingAs($this->admin)->postJson('/api/vpn/peers', [
            'name' => 'POP-Pusat WG',
            'protocol' => 'wireguard',
            'router_id' => $this->router->id,
            'auto_apply_router_host' => true,
            'remote_subnets' => ['192.168.100.5/24'],
            'mtu' => 1420,
            'notes' => 'Link utama CCR2116',
        ]);

        $wgRes->assertStatus(201)
            ->assertJsonPath('data.protocol', 'wireguard')
            ->assertJsonPath('data.assigned_ip', '10.10.70.2')
            ->assertJsonPath('data.remote_subnets.0', '192.168.100.0/24')
            ->assertJsonPath('script.target_ros', 'RouterOS v7+')
            ->assertJsonMissingPath('data.wg_private_key_encrypted')
            ->assertJsonMissingPath('data.wg_preshared_key_encrypted');

        // Router host was auto-updated to assigned tunnel IP
        $this->router->refresh();
        $this->assertSame('10.10.70.2', $this->router->host);

        $wgPeerId = $wgRes->json('data.id');
        $wgPeer = VpnPeer::findOrFail($wgPeerId);
        $rawRow = DB::table('vpn_peers')->where('id', $wgPeerId)->first();

        // Private key & PSK are encrypted at rest and decrypt cleanly
        $this->assertNotEmpty($rawRow->wg_private_key_encrypted);
        $this->assertNotEquals($wgPeer->wg_private_key, $rawRow->wg_private_key_encrypted);
        $this->assertSame($wgPeer->wg_private_key, Crypt::decryptString($rawRow->wg_private_key_encrypted));
        $this->assertSame($wgPeer->wg_preshared_key, Crypt::decryptString($rawRow->wg_preshared_key_encrypted));

        // AuditLog must NEVER contain private keys or PSK
        $createAudit = AuditLog::where('action', 'CREATE_VPN_PEER')->first();
        $this->assertNotNull($createAudit);
        $auditJson = json_encode($createAudit->metadata);
        $this->assertStringNotContainsString($wgPeer->wg_private_key, $auditJson);
        $this->assertStringNotContainsString($wgPeer->wg_preshared_key, $auditJson);

        // 2. Reject overlapping remote_subnets on another peer
        $this->actingAs($this->admin)->postJson('/api/vpn/peers', [
            'name' => 'POP-Conflict',
            'protocol' => 'openvpn',
            'remote_subnets' => ['192.168.100.128/25'],
        ])->assertStatus(422);

        // 3. Create OpenVPN TCP (ROS v6) peer
        $ovpnRes = $this->actingAs($this->admin)->postJson('/api/vpn/peers', [
            'name' => 'POP-Barat ROS6',
            'protocol' => 'openvpn',
            'remote_subnets' => ['10.200.20.0/24'],
        ]);

        $ovpnRes->assertStatus(201)
            ->assertJsonPath('data.protocol', 'openvpn')
            ->assertJsonPath('data.assigned_ip', '10.10.60.6')
            ->assertJsonPath('data.ovpn_peer_ip', '10.10.60.5')
            ->assertJsonPath('script.target_ros', 'RouterOS v6.43+')
            ->assertJsonMissingPath('data.ovpn_password_encrypted');

        $ovpnPeerId = $ovpnRes->json('data.id');
        $ovpnPeer = VpnPeer::findOrFail($ovpnPeerId);
        $rawOvpn = DB::table('vpn_peers')->where('id', $ovpnPeerId)->first();
        $this->assertNotEquals($ovpnPeer->ovpn_password, $rawOvpn->ovpn_password_encrypted);
        $this->assertSame($ovpnPeer->ovpn_password, Crypt::decryptString($rawOvpn->ovpn_password_encrypted));

        // 4. Script endpoint with safe public_host override & injection rejection
        $this->actingAs($this->admin)
            ->getJson("/api/vpn/peers/{$wgPeerId}/script?public_host=vpn.ispanda.com")
            ->assertStatus(200)
            ->assertJsonPath('data.public_host', 'vpn.ispanda.com');

        $this->actingAs($this->admin)
            ->getJson("/api/vpn/peers/{$wgPeerId}/script?public_host=bad;host")
            ->assertStatus(422);

        // 5. Update peer (disable & update remote subnets)
        $this->actingAs($this->admin)
            ->putJson("/api/vpn/peers/{$wgPeerId}", [
                'is_enabled' => false,
                'remote_subnets' => ['192.168.100.0/24', '192.168.101.0/24'],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.is_enabled', false)
            ->assertJsonCount(2, 'data.remote_subnets');

        $this->assertNotNull(AuditLog::where('action', 'UPDATE_VPN_PEER')->first());

        // 6. Rotate WireGuard & OpenVPN credentials without changing tunnel IPs
        $oldWgPub = $wgPeer->wg_public_key;
        $oldOvpnPass = $ovpnPeer->ovpn_password;

        $rotWg = $this->actingAs($this->admin)
            ->postJson("/api/vpn/peers/{$wgPeerId}/rotate-credentials")
            ->assertStatus(200)
            ->assertJsonPath('data.assigned_ip', '10.10.70.2');
        $this->assertNotSame($oldWgPub, $rotWg->json('data.wg_public_key'));

        $this->actingAs($this->admin)
            ->postJson("/api/vpn/peers/{$ovpnPeerId}/rotate-credentials")
            ->assertStatus(200)
            ->assertJsonPath('data.assigned_ip', '10.10.60.6');
        $ovpnPeer->refresh();
        $this->assertNotSame($oldOvpnPass, $ovpnPeer->ovpn_password);

        $rotAudit = AuditLog::where('action', 'ROTATE_VPN_CREDENTIALS')->latest('id')->first();
        $this->assertNotNull($rotAudit);
        $this->assertStringNotContainsString($ovpnPeer->ovpn_password, json_encode($rotAudit->metadata));

        // 7. Revoke / delete peer
        $this->actingAs($this->admin)
            ->deleteJson("/api/vpn/peers/{$ovpnPeerId}")
            ->assertStatus(200);
        $this->assertDatabaseMissing('vpn_peers', ['id' => $ovpnPeerId]);
        $this->assertNotNull(AuditLog::where('action', 'REVOKE_VPN_PEER')->first());
    }

    public function test_wireguard_store_script_and_rotate_fail_closed_when_agent_offline(): void
    {
        // Agent mati (socket tidak ada): peer WireGuard tidak boleh dibuat,
        // karena scriptnya pasti ditolak MikroTik (invalid public key).
        $this->actingAs($this->admin)->postJson('/api/vpn/peers', [
            'name' => 'POP-Offline WG',
            'protocol' => 'wireguard',
        ])->assertStatus(422);
        $this->assertDatabaseCount('vpn_peers', 0);

        $keys = (new VpnManagerService())->generateWireguardKeypair();
        $peer = VpnPeer::create([
            'name' => 'POP-Existing WG',
            'protocol' => 'wireguard',
            'assigned_ip' => '10.10.70.2',
            'wg_public_key' => $keys['public_key'],
            'wg_private_key' => $keys['private_key'],
            'wg_preshared_key' => $keys['preshared_key'],
            'mtu' => 1420,
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/vpn/peers/{$peer->id}/script")
            ->assertStatus(422);

        $this->actingAs($this->admin)
            ->postJson("/api/vpn/peers/{$peer->id}/rotate-credentials")
            ->assertStatus(422);
        $this->assertSame($keys['public_key'], $peer->fresh()->wg_public_key);

        // Sandbox demo tidak boleh memberi script dengan key palsu.
        $this->actingAs($this->admin)
            ->withHeader('X-Demo-Schema', 'demo_test')
            ->getJson("/api/vpn/peers/{$peer->id}/script")
            ->assertStatus(422);
    }

    public function test_wireguard_listen_port_custom_saved_and_range_validated(): void
    {
        $this->mockHealthyVpnAgent();

        $res = $this->actingAs($this->admin)->postJson('/api/vpn/peers', [
            'name' => 'POP-Custom Listen',
            'protocol' => 'wireguard',
            'wg_listen_port' => 51821,
        ]);
        $res->assertStatus(201)
            ->assertJsonPath('data.wg_listen_port', 51821)
            ->assertJsonPath('script.listen_port', 51821);
        $this->assertStringContainsString('listen-port=51821', $res->json('script.script'));

        foreach ([0, 65536] as $badPort) {
            $this->actingAs($this->admin)->postJson('/api/vpn/peers', [
                'name' => 'POP-Bad Port',
                'protocol' => 'wireguard',
                'wg_listen_port' => $badPort,
            ])->assertStatus(422);
        }
        $this->assertDatabaseCount('vpn_peers', 1);
    }
}
