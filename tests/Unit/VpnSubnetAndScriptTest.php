<?php

namespace Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;
use Vandiza\NetsightCore\Models\VpnPeer;
use Vandiza\NetsightCore\Services\VpnManagerService;

class VpnSubnetAndScriptTest extends TestCase
{
    use RefreshDatabase;

    private VpnManagerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('netsight.vpn.socket_path', '/nonexistent/netsight-test.sock');
        Config::set('netsight.vpn.wg_subnet', '10.10.70.0/24');
        Config::set('netsight.vpn.wg_server_ip', null);
        Config::set('netsight.vpn.wg_port', 51820);
        Config::set('netsight.vpn.ovpn_subnet', '10.10.60.0/24');
        Config::set('netsight.vpn.ovpn_server_ip', null);
        Config::set('netsight.vpn.ovpn_port', 1194);
        Config::set('netsight.vpn.public_host', '203.0.113.55');
        $this->service = new VpnManagerService();
    }

    public function test_default_network_config_uses_10_10_70_and_10_10_60(): void
    {
        $cfg = $this->service->getNetworkConfig();

        $this->assertSame('10.10.70.0/24', $cfg['wg_subnet']);
        $this->assertSame('10.10.70.1', $cfg['wg_server_ip']);
        $this->assertSame(24, $cfg['wg_prefix']);
        $this->assertSame(51820, $cfg['wg_port']);

        $this->assertSame('10.10.60.0/24', $cfg['ovpn_subnet']);
        $this->assertSame('10.10.60.1', $cfg['ovpn_server_ip']);
        $this->assertSame(24, $cfg['ovpn_prefix']);
        $this->assertSame(1194, $cfg['ovpn_port']);
    }

    public function test_custom_env_subnets_and_server_ip_override_are_respected(): void
    {
        Config::set('netsight.vpn.wg_subnet', '10.99.99.0/23');
        Config::set('netsight.vpn.wg_server_ip', '10.99.99.254');
        Config::set('netsight.vpn.wg_port', 51821);
        Config::set('netsight.vpn.ovpn_subnet', '172.30.0.0/22');
        Config::set('netsight.vpn.ovpn_server_ip', '172.30.0.1');
        Config::set('netsight.vpn.ovpn_port', 1195);

        $cfg = $this->service->getNetworkConfig();

        $this->assertSame('10.99.98.0/23', $cfg['wg_subnet']);
        $this->assertSame('10.99.99.254', $cfg['wg_server_ip']);
        $this->assertSame(23, $cfg['wg_prefix']);
        $this->assertSame(51821, $cfg['wg_port']);

        $this->assertSame('172.30.0.0/22', $cfg['ovpn_subnet']);
        $this->assertSame('172.30.0.1', $cfg['ovpn_server_ip']);
        $this->assertSame(22, $cfg['ovpn_prefix']);
        $this->assertSame(1195, $cfg['ovpn_port']);
    }

    public function test_wireguard_ip_allocation_skips_server_and_existing_peers(): void
    {
        $first = $this->service->allocateNextWireguardIp();
        $this->assertSame('10.10.70.2', $first);

        VpnPeer::create([
            'name' => 'POP-1',
            'protocol' => 'wireguard',
            'assigned_ip' => '10.10.70.2',
            'wg_public_key' => 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
        ]);

        $second = $this->service->allocateNextWireguardIp();
        $this->assertSame('10.10.70.3', $second);

        // Switch subnet dynamically via config
        Config::set('netsight.vpn.wg_subnet', '10.88.0.0/24');
        $customFirst = $this->service->allocateNextWireguardIp();
        $this->assertSame('10.88.0.2', $customFirst);
    }

    public function test_openvpn_net30_allocation_produces_valid_ros6_pairs(): void
    {
        $pair1 = $this->service->allocateNextOpenvpnNet30Pair();
        $this->assertSame(['client_ip' => '10.10.60.6', 'peer_ip' => '10.10.60.5'], $pair1);

        VpnPeer::create([
            'name' => 'ROS6-A',
            'protocol' => 'openvpn',
            'assigned_ip' => $pair1['client_ip'],
            'ovpn_peer_ip' => $pair1['peer_ip'],
            'ovpn_username' => 'ns-ros6-a',
        ]);

        $pair2 = $this->service->allocateNextOpenvpnNet30Pair();
        $this->assertSame(['client_ip' => '10.10.60.10', 'peer_ip' => '10.10.60.9'], $pair2);

        // Dynamic custom OpenVPN subnet
        Config::set('netsight.vpn.ovpn_subnet', '172.24.0.0/23');
        $customPair = $this->service->allocateNextOpenvpnNet30Pair();
        $this->assertSame(['client_ip' => '172.24.0.6', 'peer_ip' => '172.24.0.5'], $customPair);
    }

    public function test_remote_subnet_validation_normalizes_and_rejects_conflicts(): void
    {
        // Normalizes host bits cleanly
        $clean = $this->service->validateRemoteSubnets(['192.168.100.55/24', '10.200.0.1/16']);
        $this->assertSame(['192.168.100.0/24', '10.200.0.0/16'], $clean);

        // Seed existing peer owning 192.168.100.0/24
        $existing = VpnPeer::create([
            'name' => 'POP-Existing',
            'protocol' => 'wireguard',
            'assigned_ip' => '10.10.70.2',
            'remote_subnets' => ['192.168.100.0/24'],
            'wg_public_key' => 'k75Uc7k/4XlWTrU8m+QGU2vfJGlgIfUM4qxLe6BJtIw=',
        ]);

        // Rejects overlap with another peer's remote subnet
        try {
            $this->service->validateRemoteSubnets(['192.168.100.128/25']);
            $this->fail('Expected overlap with existing peer to throw InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('POP-Existing', $e->getMessage());
        }

        // Allows same subnet when excluding the peer itself (for edits)
        $selfEdit = $this->service->validateRemoteSubnets(['192.168.100.0/24'], $existing->id);
        $this->assertSame(['192.168.100.0/24'], $selfEdit);

        // Rejects overlap with WG subnet
        $this->expectException(\InvalidArgumentException::class);
        $this->service->validateRemoteSubnets(['10.10.70.128/25']);
    }

    public function test_remote_subnet_validation_rejects_default_route_and_reserved_ranges(): void
    {
        foreach (['0.0.0.0/0', '10.0.0.0/7', '127.0.0.0/8', '169.254.1.0/24', '224.0.0.0/4', '10.10.60.0/24'] as $bad) {
            try {
                $this->service->validateRemoteSubnets([$bad]);
                $this->fail("Expected '{$bad}' to be rejected.");
            } catch (\InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_curve25519_fallback_matches_rfc7748_test_vectors(): void
    {
        $alicePriv = hex2bin('77076d0a7318a57d3c16c17251b26645df4c2f87ebc0992ab177fba51db92c2a');
        $alicePub = bin2hex(VpnManagerService::curve25519ScalarMultBase($alicePriv));
        $this->assertSame('8520f0098930a754748b7ddcb43ef75a0dbf3a0d26381af4eba4a98eaa9b4e6a', $alicePub);

        $bobPriv = hex2bin('5dab087e624a8a4b79e17f8b83800ee66f3bb1292618b6fd1c2f8b27ff88e0eb');
        $bobPub = bin2hex(VpnManagerService::curve25519ScalarMultBase($bobPriv));
        $this->assertSame('de9edb7d7b7dc1b4d35b61c2ece435373f8343c85b78674dadfc7e146f882b4f', $bobPub);
    }

    public function test_wireguard_routeros_v7_script_generation(): void
    {
        $keys = $this->service->generateWireguardKeypair();
        $peer = VpnPeer::create([
            'name' => 'POP-Pusat CCR2116',
            'protocol' => 'wireguard',
            'assigned_ip' => '10.10.70.2',
            'remote_subnets' => ['192.168.100.0/24'],
            'wg_public_key' => $keys['public_key'],
            'wg_private_key' => $keys['private_key'],
            'wg_preshared_key' => $keys['preshared_key'],
            'mtu' => 1420,
        ]);

        $serverKeys = $this->service->generateWireguardKeypair();
        $res = $this->service->generateRouterOsScript($peer, [
            'wg_server_public_key' => $serverKeys['public_key'],
            'wg_server_ip' => '10.10.70.1',
            'wg_prefix' => 24,
            'wg_port' => 51820,
        ]);

        $this->assertSame('wireguard', $res['protocol']);
        $this->assertSame('RouterOS v7+', $res['target_ros']);
        $this->assertEmpty($res['warnings']);
        $this->assertSame(13231, $res['listen_port']);
        $this->assertStringContainsString('/interface/wireguard/add name=wg-netsight listen-port=13231 mtu=1420 private-key="' . $keys['private_key'] . '"', $res['script']);
        $this->assertTrue($res['valid']);
        $this->assertStringContainsString('/interface/wireguard/peers/add interface=wg-netsight public-key="' . $serverKeys['public_key'] . '"', $res['script']);
        $this->assertStringContainsString('preshared-key="' . $keys['preshared_key'] . '"', $res['script']);
        $this->assertStringContainsString('endpoint-address=203.0.113.55 endpoint-port=51820 allowed-address=10.10.70.1/32 persistent-keepalive=25s', $res['script']);
        $this->assertStringContainsString('/ip/address/add address=10.10.70.2/24 interface=wg-netsight', $res['script']);
        $this->assertStringContainsString('chain=input in-interface=wg-netsight src-address=10.10.70.1', $res['script']);
        $this->assertStringContainsString('chain=forward in-interface=wg-netsight src-address=10.10.70.1', $res['script']);
    }

    public function test_openvpn_routeros_v6_script_generation_enforces_ros6_constraints(): void
    {
        $peer = VpnPeer::create([
            'name' => 'POP-Barat RB1100',
            'protocol' => 'openvpn',
            'assigned_ip' => '10.10.60.6',
            'ovpn_peer_ip' => '10.10.60.5',
            'remote_subnets' => ['10.200.10.0/24'],
            'ovpn_username' => 'ns-pop-barat-abc123',
            'ovpn_password' => 'SafeAlnumPass12345678901',
            'mtu' => 1420,
        ]);

        $fakeCa = "-----BEGIN CERTIFICATE-----\nMIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAtestcert\n-----END CERTIFICATE-----";
        $res = $this->service->generateRouterOsScript($peer, [
            'ovpn_server_ip' => '10.10.60.1',
            'ovpn_port' => 1194,
            'ovpn_ca_cert' => $fakeCa,
            'ovpn_cert_host' => '203.0.113.55',
        ]);

        $this->assertSame('openvpn', $res['protocol']);
        $this->assertSame('RouterOS v6.43+', $res['target_ros']);
        $this->assertEmpty($res['warnings']);
        $this->assertStringContainsString('/file print file=netsight-ca', $res['script']);
        $this->assertStringContainsString('/file set netsight-ca.txt contents="', $res['script']);
        $this->assertStringContainsString('/certificate import file-name=netsight-ca.txt passphrase=""', $res['script']);
        $this->assertStringContainsString('cipher=aes256 auth=sha1 certificate=none verify-server-certificate=yes', $res['script']);
        $this->assertStringContainsString('connect-to=203.0.113.55 port=1194', $res['script']);
        $this->assertStringContainsString('chain=forward in-interface=ovpn-netsight src-address=10.10.60.1', $res['script']);
        $this->assertStringNotContainsString('tls-auth', $res['script']);
        $this->assertStringNotContainsString('comp-lzo', $res['script']);
        $this->assertStringNotContainsString('protocol=tcp', $res['script']);
        $this->assertLessThan(4096, strlen($res['script']));
    }

    public function test_wireguard_key_validation_requires_canonical_44_char_base64(): void
    {
        $keys = $this->service->generateWireguardKeypair();
        $this->assertTrue(VpnManagerService::isValidWireguardKey($keys['private_key']));
        $this->assertTrue(VpnManagerService::isValidWireguardKey($keys['public_key']));
        $this->assertTrue(VpnManagerService::isValidWireguardKey($keys['preshared_key']));
        $this->assertTrue(VpnManagerService::isValidWireguardKey('  ' . $keys['public_key'] . '  '));

        $valid = $keys['public_key'];
        $this->assertFalse(VpnManagerService::isValidWireguardKey(null));
        $this->assertFalse(VpnManagerService::isValidWireguardKey(''));
        $this->assertFalse(VpnManagerService::isValidWireguardKey('<SERVER_WG_PUBLIC_KEY>'));
        $this->assertFalse(VpnManagerService::isValidWireguardKey(substr($valid, 0, 43))); // 43 karakter
        $this->assertFalse(VpnManagerService::isValidWireguardKey($valid . 'A')); // 45 karakter
        $this->assertFalse(VpnManagerService::isValidWireguardKey(substr($valid, 0, 43) . 'A')); // tanpa padding
        // Non-canonical: 44 karakter tetapi re-encode tidak sama (kasus fake key lama)
        $this->assertFalse(VpnManagerService::isValidWireguardKey('ServerPubKey1234567890123456789012345678901='));
        $this->assertFalse(VpnManagerService::isValidWireguardKey('DEMOServerPublicKeyWireGuard2026NetsightVpn='));
    }

    public function test_wireguard_script_fails_closed_on_invalid_keys(): void
    {
        $keys = $this->service->generateWireguardKeypair();
        $peer = VpnPeer::create([
            'name' => 'POP-FailClosed',
            'protocol' => 'wireguard',
            'assigned_ip' => '10.10.70.2',
            'wg_public_key' => $keys['public_key'],
            'wg_private_key' => $keys['private_key'],
            'wg_preshared_key' => $keys['preshared_key'],
            'mtu' => 1420,
        ]);

        foreach (['<SERVER_WG_PUBLIC_KEY>', '', 'ServerPubKey1234567890123456789012345678901='] as $badServerKey) {
            try {
                $this->service->generateRouterOsScript($peer, ['wg_server_public_key' => $badServerKey]);
                $this->fail("Script seharusnya ditolak untuk server key: {$badServerKey}");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('tidak valid', $e->getMessage());
            }
        }

        // Tanpa health sama sekali (agent mati) juga ditolak, bukan placeholder.
        $this->expectException(\InvalidArgumentException::class);
        $this->service->generateRouterOsScript($peer, []);
    }

    public function test_wireguard_script_fails_closed_on_invalid_peer_keys(): void
    {
        $keys = $this->service->generateWireguardKeypair();
        $peer = VpnPeer::create([
            'name' => 'POP-BadPeerKey',
            'protocol' => 'wireguard',
            'assigned_ip' => '10.10.70.3',
            'wg_public_key' => $keys['public_key'],
            'wg_private_key' => 'bukan-key',
            'wg_preshared_key' => $keys['preshared_key'],
            'mtu' => 1420,
        ]);

        try {
            $this->service->generateRouterOsScript($peer, ['wg_server_public_key' => $keys['public_key']]);
            $this->fail('Script seharusnya ditolak untuk private key invalid');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Private key', $e->getMessage());
        }

        $peer->wg_private_key = $keys['private_key'];
        $peer->wg_preshared_key = '';
        $this->expectException(\InvalidArgumentException::class);
        $this->service->generateRouterOsScript($peer, ['wg_server_public_key' => $keys['public_key']]);
    }

    public function test_wireguard_script_custom_listen_port_and_validation(): void
    {
        $keys = $this->service->generateWireguardKeypair();
        $serverKeys = $this->service->generateWireguardKeypair();
        $peer = VpnPeer::create([
            'name' => 'POP-CustomPort',
            'protocol' => 'wireguard',
            'assigned_ip' => '10.10.70.2',
            'wg_public_key' => $keys['public_key'],
            'wg_private_key' => $keys['private_key'],
            'wg_preshared_key' => $keys['preshared_key'],
            'wg_listen_port' => 51821,
            'mtu' => 1420,
        ]);

        $res = $this->service->generateRouterOsScript($peer, [
            'wg_server_public_key' => $serverKeys['public_key'],
            'wg_port' => 51820,
        ]);
        $this->assertSame(51821, $res['listen_port']);
        $this->assertStringContainsString('listen-port=51821', $res['script']);
        // Endpoint port server tetap terpisah dari listen port client.
        $this->assertStringContainsString('endpoint-port=51820', $res['script']);

        foreach ([0, 65536] as $badPort) {
            $peer->wg_listen_port = $badPort;
            try {
                $this->service->generateRouterOsScript($peer, ['wg_server_public_key' => $serverKeys['public_key']]);
                $this->fail("Listen port {$badPort} seharusnya ditolak");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('1 sampai 65535', $e->getMessage());
            }
        }
    }
}
