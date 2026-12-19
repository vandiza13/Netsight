<?php

namespace Tests\Unit;

use Mockery;
use RouterOS\Client;
use RouterOS\Query;
use Tests\TestCase;
use Vandiza\NetsightCore\Http\Controllers\Api\TorchStreamController;
use Vandiza\NetsightCore\Models\Router;
use Vandiza\NetsightCore\Services\MikrotikApiService;
use Vandiza\NetsightCore\Services\SnmpTrafficService;
use Vandiza\NetsightCore\Services\SyncService;

class TrafficAccuracyTest extends TestCase
{
    public function test_extract_rate_limit_parses_download_direction_and_raw_bps(): void
    {
        $sync = new SyncService(Mockery::mock(MikrotikApiService::class));

        // Format MikroTik adalah upload/download
        $this->assertEquals(20, $sync->extractRateLimit('5M/20M'));
        $this->assertEquals(12, $sync->extractRateLimit('12M/12M'));
        $this->assertEquals(12, $sync->extractRateLimit('5000000/12000000'));
        $this->assertEquals(20, $sync->extractRateLimit('5M/20M 10M/40M 4M/15M 10/10'));
        $this->assertEquals(1000, $sync->extractRateLimit('1G/1G'));
        $this->assertEquals(2, $sync->extractRateLimit('512k/2048k'));
        $this->assertEquals(10, $sync->extractRateLimit('10M'));
        $this->assertNull($sync->extractRateLimit('0/0'));
        $this->assertNull($sync->extractRateLimit(''));
    }

    public function test_aggregate_torch_flows_deduplicates_5tuple_averages_and_keeps_icmp(): void
    {
        $rawBatch = [
            // Flow A muncul 2 tick (simulasi multi-tick dalam 2 detik): 10M dan 6M -> avg 8M
            [
                'src-address' => '10.120.1.10',
                'src-port' => '51001',
                'dst-address' => '142.250.196.14',
                'dst-port' => '443',
                'ip-protocol' => 'tcp',
                'tx' => '10000000',
                'rx' => '1000000',
            ],
            [
                'src-address' => '10.120.1.10',
                'src-port' => '51001',
                'dst-address' => '142.250.196.14',
                'dst-port' => '443',
                'ip-protocol' => 'tcp',
                'tx' => '6000000',
                'rx' => '600000',
            ],
            // Flow B: koneksi paralel ke IP/port 443 yang sama dengan src-port berbeda -> TIDAK boleh menimpa Flow A
            [
                'src-address' => '10.120.1.10',
                'src-port' => '51002',
                'dst-address' => '142.250.196.14',
                'dst-port' => '443',
                'ip-protocol' => 'tcp',
                'tx' => '4000000',
                'rx' => '400000',
            ],
            // Flow C: ICMP tanpa dst-port -> harus tetap tercatat
            [
                'src-address' => '10.120.1.10',
                'dst-address' => '8.8.8.8',
                'ip-protocol' => 'icmp',
                'tx' => '1200',
                'rx' => '1200',
            ],
        ];

        $flows = TorchStreamController::aggregateTorchFlows($rawBatch);

        $this->assertCount(3, $flows);
        $this->assertEquals(8000000, $flows[0]['tx']);
        $this->assertEquals(800000, $flows[0]['rx']);
        $this->assertEquals(4000000, $flows[1]['tx']);
        $this->assertEquals('icmp', $flows[2]['ip-protocol']);
        $this->assertEquals(1200, $flows[2]['tx']);
    }

    public function test_parse_mikrotik_duration_ms(): void
    {
        $this->assertEquals(12.0, TorchStreamController::parseMikrotikDurationMs('12ms'));
        $this->assertEquals(12.5, TorchStreamController::parseMikrotikDurationMs('12.5ms'));
        $this->assertEqualsWithDelta(2.345, TorchStreamController::parseMikrotikDurationMs('2ms345us'), 0.001);
        $this->assertEquals(1200.0, TorchStreamController::parseMikrotikDurationMs('1s200ms'));
        $this->assertEqualsWithDelta(0.5, TorchStreamController::parseMikrotikDurationMs('500us'), 0.001);
        $this->assertEquals(15.0, TorchStreamController::parseMikrotikDurationMs('00:00:00.015'));
        $this->assertNull(TorchStreamController::parseMikrotikDurationMs('timeout'));
    }

    public function test_diagnostic_conclusion_respects_package_limit_and_ping_metrics(): void
    {
        // Paket 100 Mbps memakai 25 Mbps -> HARUS Normal (bukan hardcode > 20 Mbps jenuh)
        $normal100M = TorchStreamController::buildDiagnosticConclusion(
            peakTxBps: 30_000_000,
            peakRxBps: 4_000_000,
            avgTxBps: 25_000_000,
            avgRxBps: 3_000_000,
            rxLimitBps: 100_000_000,
            txLimitBps: 50_000_000,
            appDistribution: [['name' => 'YouTube', 'percentage' => 60]],
            pingSummary: ['sent' => 6, 'timeout' => 0, 'loss_pct' => 0.0, 'avg_rtt_ms' => 18.0]
        );
        $this->assertStringContainsString('normal', strtolower($normal100M));
        $this->assertStringContainsString('25%', $normal100M);

        // Paket 12 Mbps memakai 11.8 Mbps -> HARUS Jenuh pada Download
        $saturated12M = TorchStreamController::buildDiagnosticConclusion(
            peakTxBps: 12_000_000,
            peakRxBps: 1_000_000,
            avgTxBps: 11_500_000,
            avgRxBps: 800_000,
            rxLimitBps: 12_000_000,
            txLimitBps: 6_000_000,
            appDistribution: [['name' => 'TikTok', 'percentage' => 75]],
            pingSummary: ['sent' => 6, 'timeout' => 0, 'loss_pct' => 0.0, 'avg_rtt_ms' => 22.0]
        );
        $this->assertStringContainsString('jenuh', strtolower($saturated12M));
        $this->assertStringContainsString('Download', $saturated12M);
        $this->assertStringContainsString('TikTok', $saturated12M);

        // 100% RTO
        $rto = TorchStreamController::buildDiagnosticConclusion(
            peakTxBps: 0,
            peakRxBps: 0,
            avgTxBps: 0,
            avgRxBps: 0,
            rxLimitBps: 12_000_000,
            txLimitBps: 6_000_000,
            appDistribution: [],
            pingSummary: ['sent' => 6, 'timeout' => 6, 'loss_pct' => 100.0, 'avg_rtt_ms' => null]
        );
        $this->assertStringContainsString('RTO', $rto);
    }

    public function test_snmp_counter_validation_and_exact_ifindex_match(): void
    {
        $this->assertEquals('9876543210', SnmpTrafficService::parseSnmpCounter('Counter64: 9876543210'));
        $this->assertEquals('12345', SnmpTrafficService::parseSnmpCounter('12345'));
        $this->assertNull(SnmpTrafficService::parseSnmpCounter('No Such Instance currently exists at this OID'));
        $this->assertNull(SnmpTrafficService::parseSnmpCounter('Error in packet: code 123'));
        $this->assertNull(SnmpTrafficService::parseSnmpCounter('Wrong Type (should be INTEGER): 0'));
        $this->assertNull(SnmpTrafficService::parseSnmpCounter(false));

        // ether10 muncul lebih dulu daripada ether1 -> harus tetap memilih index ether1 (5), bukan ether10 (1)
        $walk = [
            'IF-MIB::ifDescr.1' => '"ether10"',
            'IF-MIB::ifDescr.2' => '"ether1-WAN"',
            'IF-MIB::ifDescr.5' => '"ether1"',
        ];
        $this->assertEquals(5, SnmpTrafficService::matchInterfaceIndex($walk, 'ether1'));
        $this->assertEquals(1, SnmpTrafficService::matchInterfaceIndex($walk, 'ether10'));
    }

    public function test_kick_pppoe_uses_equal_id_parameter_not_where_filter(): void
    {
        $capturedQuery = null;
        $mockClient = Mockery::mock(Client::class);
        $mockClient->shouldReceive('query')
            ->once()
            ->with(Mockery::on(function ($q) use (&$capturedQuery) {
                if ($q instanceof Query) {
                    $capturedQuery = $q->getQuery();
                    return true;
                }
                return false;
            }))
            ->andReturnSelf();
        $mockClient->shouldReceive('read')->once()->andReturn([]);

        $service = Mockery::mock(MikrotikApiService::class)->makePartial();
        $service->shouldReceive('connect')->once()->andReturn($mockClient);
        $service->shouldReceive('getActivePppoeSession')->once()->andReturn([
            ['.id' => '*F9', 'name' => 'user01'],
        ]);

        $router = new Router(['name' => 'R1', 'host' => '10.99.99.2']);
        $removed = $service->removeActivePppoeSession($router, 'user01');

        $this->assertTrue($removed);
        $this->assertEquals(['/ppp/active/remove', '=.id=*F9'], $capturedQuery);
    }
}
