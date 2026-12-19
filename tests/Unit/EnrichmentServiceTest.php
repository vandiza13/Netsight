<?php

namespace Tests\Unit;

use Tests\TestCase;
use Vandiza\NetsightCore\Services\EnrichmentService;

class EnrichmentServiceTest extends TestCase
{
    private EnrichmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new EnrichmentService();
    }

    public function test_classify_port_identifies_known_ports(): void
    {
        $result = $this->service->classifyPort(443);
        $this->assertEquals('Web', $result['category']);
        $this->assertEquals('HTTPS', $result['service']);

        $result = $this->service->classifyPort(53);
        $this->assertEquals('DNS', $result['category']);

        $result = $this->service->classifyPort(27015);
        $this->assertEquals('Gaming', $result['category']);

        $result = $this->service->classifyPort(6881);
        $this->assertEquals('P2P', $result['category']);

        $result = $this->service->classifyPort(0);
        $this->assertEquals('Other', $result['category']);
        $this->assertEquals('N/A', $result['service']);
    }

    public function test_classify_port_defaults_to_unknown_for_unmapped_ports(): void
    {
        $result = $this->service->classifyPort(9999);
        $this->assertEquals('Other', $result['category']);
        $this->assertEquals('Unknown', $result['service']);
    }

    public function test_extract_ip_address_handles_ipv4_ipv6_ports_and_cidr(): void
    {
        $this->assertEquals('142.250.196.14', $this->service->extractIpAddress('142.250.196.14:443'));
        $this->assertEquals('10.120.1.5', $this->service->extractIpAddress('10.120.1.5/32'));
        $this->assertEquals('2001:4860:4860::8888', $this->service->extractIpAddress('2001:4860:4860::8888'));
        $this->assertEquals('2001:4860:4860::8888', $this->service->extractIpAddress('[2001:4860:4860::8888]:443'));
        $this->assertEquals('', $this->service->extractIpAddress('-'));
    }

    public function test_geoip_lookup_identifies_private_ips(): void
    {
        $result = $this->service->geoIpLookup('192.168.1.5');
        $this->assertEquals('Local Network', $result['country']);
        $this->assertEquals('Internal', $result['isp']);

        $result = $this->service->geoIpLookup('10.0.0.5');
        $this->assertEquals('Local Network', $result['country']);
    }

    public function test_geoip_lookup_handles_public_ip_safely(): void
    {
        $result = $this->service->geoIpLookup('8.8.8.8');
        $this->assertEquals('8.8.8.8', $result['ip']);
        $this->assertNotEmpty($result['country']);
    }

    public function test_identify_app_handles_case_insensitive_udp_icmp_and_non_game_exclusion(): void
    {
        // ICMP flow
        $icmp = $this->service->identifyApp('Google LLC', 15169, 0, 'ICMP');
        $this->assertEquals('ICMP (Ping)', $icmp['name']);

        // Uppercase UDP Mobile Legends pada non-Google ASN
        $ml = $this->service->identifyApp('Alibaba Cloud', 45102, 5001, 'UDP');
        $this->assertEquals('Mobile Legends', $ml['name']);

        // Google UDP port 30050 tidak boleh salah jadi Mobile Legends
        $google = $this->service->identifyApp('Google LLC', 15169, 30050, 'UDP');
        $this->assertEquals('Google Services', $google['name']);

        // QUIC UDP 443
        $quic = $this->service->identifyApp('Unknown', 0, 443, 'UDP');
        $this->assertEquals('QUIC (UDP Web)', $quic['name']);
    }
}
