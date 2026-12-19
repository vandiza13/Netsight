<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;
use Vandiza\NetsightCore\Jobs\EvaluateAcsAlertsJob;
use Vandiza\NetsightCore\Jobs\SyncAcsTasksJob;
use Vandiza\NetsightCore\Jobs\SyncGenieAcsDevicesJob;
use Vandiza\NetsightCore\Models\AcsAlert;
use Vandiza\NetsightCore\Models\AcsAlertRule;
use Vandiza\NetsightCore\Models\AcsDevice;
use Vandiza\NetsightCore\Models\AcsProfile;
use Vandiza\NetsightCore\Models\AcsTask;
use Vandiza\NetsightCore\Models\NetworkNode;
use Vandiza\NetsightCore\Models\Olt;
use Vandiza\NetsightCore\Models\OltOnu;
use Vandiza\NetsightCore\Models\StaffNoc;
use Vandiza\NetsightCore\Services\AcsNotificationService;
use Vandiza\NetsightCore\Services\GenieAcsService;

class AcsBugfixVerificationTest extends TestCase
{
    use RefreshDatabase;

    private StaffNoc $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('netsight.license.key', 'test-license-key');
        Cache::put('netsight_license_status', 'valid', 3600);
        Cache::put('acs_last_sync_dispatched_' . md5('public'), true, 3600);

        $this->admin = StaffNoc::create([
            'name' => 'Admin Test',
            'email' => 'admin-bugfix@netsight.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'ADMIN',
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    public function test_rx_power_thresholds_are_unified_with_zero_gap_and_zero_overlap(): void
    {
        $samples = [
            ['sn' => 'RX_EXCELLENT', 'rx' => -18.0, 'area' => 'AREA-A'],
            ['sn' => 'RX_GOOD_LOW', 'rx' => -25.0, 'area' => 'AREA-A'],
            ['sn' => 'RX_GOOD_HIGH', 'rx' => -8.0, 'area' => 'AREA-A'],
            ['sn' => 'RX_WARN_LOW', 'rx' => -26.0, 'area' => 'AREA-B'],
            ['sn' => 'RX_WARN_BOUND', 'rx' => -27.0, 'area' => 'AREA-B'],
            ['sn' => 'RX_WARN_HIGH', 'rx' => -5.0, 'area' => 'AREA-B'],
            ['sn' => 'RX_CRIT_LOW', 'rx' => -28.5, 'area' => 'AREA-C'],
            ['sn' => 'RX_CRIT_HIGH', 'rx' => -3.0, 'area' => 'AREA-C'],
        ];

        foreach ($samples as $i => $s) {
            AcsDevice::create([
                'genieacs_id' => 'DEV-' . $s['sn'],
                'serial_number' => $s['sn'],
                'status' => 'online',
                'rx_power_dbm' => $s['rx'],
                'area_tag' => $s['area'],
                'last_inform_at' => now(),
            ]);
        }

        $stats = $this->actingAs($this->admin)->getJson('/api/acs/stats')->assertStatus(200);
        $this->assertEquals(2, $stats->json('data.critical_rx')); // -28.5, -3.0
        $this->assertEquals(3, $stats->json('data.warning_rx'));  // -26.0, -27.0, -5.0
        $this->assertCount(3, $stats->json('data.areas'));

        $goodList = $this->actingAs($this->admin)->getJson('/api/acs/devices?status=good_rx')->assertStatus(200);
        $warnList = $this->actingAs($this->admin)->getJson('/api/acs/devices?status=warning_rx')->assertStatus(200);
        $critList = $this->actingAs($this->admin)->getJson('/api/acs/devices?status=critical_rx')->assertStatus(200);

        $this->assertEquals(3, $goodList->json('data.total'));
        $this->assertEquals(3, $warnList->json('data.total'));
        $this->assertEquals(2, $critList->json('data.total'));

        // Area __none__ filter works too
        AcsDevice::create([
            'genieacs_id' => 'DEV-NO-AREA',
            'serial_number' => 'NO_AREA',
            'status' => 'offline',
            'area_tag' => null,
        ]);
        $noAreaList = $this->actingAs($this->admin)->getJson('/api/acs/devices?area=__none__')->assertStatus(200);
        $this->assertEquals(1, $noAreaList->json('data.total'));

        // Health analytics spectrum sums exactly to total non-null devices (8)
        $health = $this->actingAs($this->admin)->getJson('/api/acs/analytics/health')->assertStatus(200);
        $sp = $health->json('data.rx_spectrum');
        $this->assertEquals(1, $sp['excellent']); // -18.0
        $this->assertEquals(2, $sp['good']);      // -25.0, -8.0
        $this->assertEquals(3, $sp['warning']);   // -26.0, -27.0, -5.0
        $this->assertEquals(2, $sp['critical']);  // -28.5, -3.0
        $this->assertEquals(8, $sp['excellent'] + $sp['good'] + $sp['warning'] + $sp['critical']);

        // AREA-C has RX -3.0 (> -4) counted as critical_rx
        $areaC = collect($health->json('data.areas'))->firstWhere('area', 'AREA-C');
        $this->assertEquals(2, $areaC['critical_rx']);
    }

    public function test_update_profile_returns_fresh_record_with_visible_wifi_password_template(): void
    {
        $profile = AcsProfile::create([
            'name' => 'Initial Profile',
            'wifi_password_template' => 'OldPass123',
        ]);

        $res = $this->actingAs($this->admin)
            ->putJson("/api/acs/profiles/{$profile->id}", [
                'name' => 'Updated Profile',
                'wifi_password_template' => 'NewWifiPass123',
            ])
            ->assertStatus(200);

        $this->assertEquals('Updated Profile', $res->json('data.name'));
        $this->assertEquals('NewWifiPass123', $res->json('data.wifi_password_template'));
    }

    public function test_device_correlation_prefers_acs_device_id_and_uses_latitude_longitude(): void
    {
        $device = AcsDevice::create([
            'genieacs_id' => 'DEV-CORR-01',
            'serial_number' => 'SN-CORR-01',
            'mac_address' => 'aa:bb:cc:11:22:33',
            'area_tag' => 'ODP-TEST',
            'status' => 'online',
            'rx_power_dbm' => -19.0,
        ]);

        $olt = Olt::create([
            'name' => 'OLT-PUSAT',
            'ip_address' => '10.0.0.10',
            'vendor' => 'ZTE',
            'model' => 'C320',
            'status' => 'online',
        ]);

        OltOnu::create([
            'olt_id' => $olt->id,
            'pon_port' => '1/1/1',
            'onu_index' => 5,
            'serial_number' => 'DIFFERENT-SN',
            'mac_address' => 'AABB.CC11.2233',
            'rx_power_dbm' => -20.5,
            'status' => 'online',
        ]);

        // Direct acs_device_id match must win even when name does not match area_tag
        NetworkNode::create([
            'name' => 'ONT-PELANGGAN-LINKED',
            'type' => 'ont',
            'latitude' => -6.2001,
            'longitude' => 106.8166,
            'status' => 'active',
            'acs_device_id' => $device->id,
        ]);

        NetworkNode::create([
            'name' => 'ODP-TEST-FALLBACK',
            'type' => 'odp',
            'latitude' => -6.3000,
            'longitude' => 106.9000,
            'status' => 'active',
        ]);

        // Verify normalized SQL MAC lookup on AcsDevice model
        $matchedOnu = $device->findCorrelatedOltOnu();
        $this->assertNotNull($matchedOnu);
        $this->assertEquals('OLT-PUSAT', $matchedOnu->olt->name);

        $res = $this->actingAs($this->admin)
            ->getJson("/api/acs/devices/{$device->id}/correlation")
            ->assertStatus(200);

        $this->assertEquals('ONT-PELANGGAN-LINKED', $res->json('data.topology_node.name'));
        $this->assertEquals(-6.2001, $res->json('data.topology_node.lat'));
        $this->assertEquals(106.8166, $res->json('data.topology_node.lng'));
        $this->assertEquals(1.5, $res->json('data.olt_onu.optical_discrepancy_db'));
    }

    public function test_evaluate_alerts_job_deduplicates_and_supports_unlinked_ont(): void
    {
        // Isolate from migration-seeded default alert rules
        AcsAlertRule::query()->update(['is_active' => false]);

        $device = AcsDevice::create([
            'genieacs_id' => 'DEV-ALERT-01',
            'serial_number' => 'SN-ALERT-01',
            'status' => 'online',
            'rx_power_dbm' => -29.0,
            'pppoe_username' => null,
            'last_inform_at' => now(),
        ]);

        AcsAlertRule::create([
            'name' => 'Critical RX',
            'rule_type' => 'rx_threshold',
            'condition' => '<',
            'threshold_value' => -27.0,
            'severity' => 'critical',
            'is_active' => true,
            'cooldown_minutes' => 5,
            'channel' => 'none',
        ]);

        AcsAlertRule::create([
            'name' => 'Unlinked ONT',
            'rule_type' => 'unlinked_ont',
            'condition' => '>',
            'threshold_value' => 0,
            'severity' => 'info',
            'is_active' => true,
            'cooldown_minutes' => 5,
            'channel' => 'none',
        ]);

        $job = new EvaluateAcsAlertsJob();
        $notifier = app(AcsNotificationService::class);

        $job->handle($notifier);
        $this->assertEquals(2, AcsAlert::where('acs_device_id', $device->id)->count());

        // Second run while unresolved must NOT create duplicate alerts
        $job->handle($notifier);
        $this->assertEquals(2, AcsAlert::where('acs_device_id', $device->id)->count());
    }

    public function test_notification_html_formatter_escapes_special_characters(): void
    {
        $device = new AcsDevice([
            'serial_number' => 'SN<123>&"TEST"',
            'vendor' => 'ZTE<X>',
            'model' => 'F609',
            'pppoe_username' => 'user<script>@isp',
            'area_tag' => 'ODP & BARAT',
            'ip_address' => '10.0.0.1',
        ]);
        $alert = new AcsAlert([
            'severity' => 'critical',
            'title' => 'RX < -27 & drop',
            'message' => 'Nilai <bad> & "quote"',
        ]);
        $alert->setRelation('device', $device);

        $service = new AcsNotificationService();
        $html = $service->formatAlertHtml($alert);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('ODP &amp; BARAT', $html);
        $this->assertStringContainsString('RX &lt; -27 &amp; drop', $html);
    }

    public function test_genieacs_service_boolean_serialization_and_ping_and_traceroute_parsing(): void
    {
        Config::set('services.genieacs.url', 'http://genieacs.test:7557');
        $capturedPayload = null;

        Http::fake([
            'http://genieacs.test:7557/devices/DEV1/tasks*' => function ($request) use (&$capturedPayload) {
                $capturedPayload = $request->data();
                return Http::response(['_id' => 'task_bool_1'], 200);
            },
            'http://genieacs.test:7557/devices?query=*' => Http::response([
                [
                    '_id' => 'DEV1',
                    'InternetGatewayDevice' => [
                        'IPPingDiagnostics' => [
                            'DiagnosticsState' => ['_value' => 'Complete'],
                            'Host' => ['_value' => '8.8.8.8'],
                            'SuccessCount' => ['_value' => '4'],
                            'FailureCount' => ['_value' => '0'],
                            'MinimumResponseTime' => ['_value' => '5'],
                            'AverageResponseTime' => ['_value' => '8'],
                            'MaximumResponseTime' => ['_value' => '12'],
                        ],
                        'TraceRouteDiagnostics' => [
                            'DiagnosticsState' => ['_value' => 'Complete'],
                            'RouteHops' => [
                                '_object' => true,
                                '1' => [
                                    'HopHost' => ['_value' => '10.0.0.1'],
                                    'HopHostAddress' => ['_value' => '10.0.0.1'],
                                    'HopRTTimes' => ['_value' => '2,3,4'],
                                ],
                            ],
                        ],
                    ],
                ]
            ], 200),
        ]);

        $svc = new GenieAcsService();
        $svc->setParameterValues('DEV1', [
            ['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.Enable', false, 'xsd:boolean'],
            ['InternetGatewayDevice.LANDevice.1.WLANConfiguration.2.Enable', true, 'xsd:boolean'],
        ]);

        $this->assertEquals('false', $capturedPayload['parameterValues'][0][1]);
        $this->assertEquals('true', $capturedPayload['parameterValues'][1][1]);

        $ping = $svc->getPingResult('DEV1');
        $this->assertEquals('8.8.8.8', $ping['host']);
        $this->assertSame(4, $ping['success_count']);
        $this->assertSame(5, $ping['min_response_time']);
        $this->assertSame(12, $ping['max_response_time']);

        $trace = $svc->getTracerouteResult('DEV1');
        $this->assertCount(1, $trace['hops']);
        $this->assertEquals('10.0.0.1', $trace['hops'][0]['host_address']);
        $this->assertEquals(['2', '3', '4'], $trace['hops'][0]['rtt']);
    }

    public function test_sync_genieacs_devices_zero_touch_provisioning_records_task(): void
    {
        Cache::put('genieacs_provisions_ensured', true, 3600);

        AcsProfile::create([
            'name' => 'Auto ZTE',
            'vendor' => 'ZTE',
            'periodic_inform_interval' => 300,
            'is_auto_apply' => true,
            'is_active' => true,
        ]);

        $mockAcs = Mockery::mock(GenieAcsService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getDevices')->once()->andReturn([
                [
                    '_id' => 'ZTE-ZERO-001',
                    '_lastInform' => now()->toIso8601String(),
                    '_deviceId' => [
                        '_Manufacturer' => 'ZTE',
                        '_ProductClass' => 'F609',
                        '_SerialNumber' => 'ZTEGC0001',
                    ],
                ],
            ]);
            $mock->shouldReceive('applyProvisioningProfile')
                ->once()
                ->andReturn(['task_id' => 'zt_task_1', 'execution_type' => 'instant']);
        });

        $job = new SyncGenieAcsDevicesJob();
        $job->handle($mockAcs);

        $device = AcsDevice::where('genieacs_id', 'ZTE-ZERO-001')->first();
        $this->assertNotNull($device);
        $this->assertNotNull($device->provisioned_at);

        $task = AcsTask::where('task_id', 'zt_task_1')->first();
        $this->assertNotNull($task);
        $this->assertEquals('zero_touch_provision', $task->action);
        $this->assertEquals('success', $task->status);
    }

    public function test_sync_acs_tasks_job_ignores_empty_task_ids(): void
    {
        Config::set('services.genieacs.url', 'http://genieacs.test:7557');
        Http::fake([
            'http://genieacs.test:7557/tasks*' => Http::response([], 200),
            'http://genieacs.test:7557/faults*' => Http::response([], 200),
        ]);

        $device = AcsDevice::create([
            'genieacs_id' => 'DEV-EMPTY-TASK',
            'serial_number' => 'SN-EMPTY-TASK',
            'status' => 'online',
        ]);

        $emptyTask = AcsTask::create([
            'genieacs_id' => $device->genieacs_id,
            'task_id' => '',
            'acs_device_id' => $device->id,
            'action' => 'refresh',
            'execution_type' => 'queued',
            'status' => 'pending',
        ]);

        (new SyncAcsTasksJob())->handle();
        $this->assertEquals('pending', $emptyTask->fresh()->status);
    }

    public function test_deduplicate_alerts_keeps_latest_unresolved_per_rule_and_device(): void
    {
        $device = AcsDevice::create([
            'genieacs_id' => 'DEV-DEDUP-01',
            'serial_number' => 'SN-DEDUP-01',
            'status' => 'online',
        ]);

        $ruleA = AcsAlertRule::create([
            'name' => 'Rule A',
            'rule_type' => 'rx_threshold',
            'condition' => '<',
            'threshold_value' => -27.0,
            'severity' => 'critical',
            'is_active' => true,
            'cooldown_minutes' => 5,
            'channel' => 'none',
        ]);

        $ruleB = AcsAlertRule::create([
            'name' => 'Rule B',
            'rule_type' => 'stale_inform',
            'condition' => '>',
            'threshold_value' => 24,
            'severity' => 'warning',
            'is_active' => true,
            'cooldown_minutes' => 5,
            'channel' => 'none',
        ]);

        AcsAlert::create(['acs_alert_rule_id' => $ruleA->id, 'acs_device_id' => $device->id, 'severity' => 'critical', 'title' => 'Old 1', 'message' => 'dup', 'is_resolved' => false]);
        AcsAlert::create(['acs_alert_rule_id' => $ruleA->id, 'acs_device_id' => $device->id, 'severity' => 'critical', 'title' => 'Old 2', 'message' => 'dup', 'is_resolved' => false]);
        $latestA = AcsAlert::create(['acs_alert_rule_id' => $ruleA->id, 'acs_device_id' => $device->id, 'severity' => 'critical', 'title' => 'Latest A', 'message' => 'keep', 'is_resolved' => false]);
        $latestB = AcsAlert::create(['acs_alert_rule_id' => $ruleB->id, 'acs_device_id' => $device->id, 'severity' => 'warning', 'title' => 'Latest B', 'message' => 'keep', 'is_resolved' => false]);

        $tier1 = StaffNoc::create([
            'name' => 'T1',
            'email' => 't1-dedup@netsight.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'TIER_1',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($tier1)
            ->postJson('/api/acs/alerts/deduplicate')
            ->assertStatus(403);

        $res = $this->actingAs($this->admin)
            ->postJson('/api/acs/alerts/deduplicate')
            ->assertStatus(200);

        $this->assertEquals(2, $res->json('resolved_duplicates'));
        $this->assertEquals(2, $res->json('remaining_unique'));
        $this->assertEquals(2, AcsAlert::where('is_resolved', false)->count());
        $this->assertFalse($latestA->fresh()->is_resolved);
        $this->assertFalse($latestB->fresh()->is_resolved);
    }

    public function test_mark_alert_read_hides_from_unread_and_prevents_job_recreation(): void
    {
        AcsAlertRule::query()->update(['is_active' => false]);

        $device = AcsDevice::create([
            'genieacs_id' => 'DEV-READ-01',
            'serial_number' => 'SN-READ-01',
            'status' => 'online',
            'rx_power_dbm' => -29.5,
        ]);

        $rule = AcsAlertRule::create([
            'name' => 'RX Crit Read Test',
            'rule_type' => 'rx_threshold',
            'condition' => '<',
            'threshold_value' => -27.0,
            'severity' => 'critical',
            'is_active' => true,
            'cooldown_minutes' => 5,
            'channel' => 'none',
        ]);

        $alert1 = AcsAlert::create([
            'acs_alert_rule_id' => $rule->id,
            'acs_device_id' => $device->id,
            'severity' => 'critical',
            'title' => 'RX -29.5 dBm',
            'message' => 'Test read 1',
            'is_resolved' => false,
        ]);

        $alert2 = AcsAlert::create([
            'acs_alert_rule_id' => $rule->id,
            'acs_device_id' => $device->id,
            'severity' => 'warning',
            'title' => 'Second Alert',
            'message' => 'Test read 2',
            'is_resolved' => false,
        ]);

        $tier1 = StaffNoc::create([
            'name' => 'Teknisi Read',
            'email' => 't1-read@netsight.test',
            'password_hash' => Hash::make('Password123!A'),
            'role' => 'TIER_1',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->assertEquals(2, $this->actingAs($tier1)->getJson('/api/acs/stats')->json('data.unread_alerts'));

        // Mark single alert as read (TIER_1 allowed)
        $this->actingAs($tier1)->postJson("/api/acs/alerts/{$alert1->id}/read")->assertStatus(200);

        $alert1->refresh();
        $this->assertTrue($alert1->is_read);
        $this->assertFalse($alert1->is_resolved);
        $this->assertEquals($tier1->id, $alert1->read_by);

        $unreadList = $this->actingAs($tier1)->getJson('/api/acs/alerts?resolved=false&read=false')->assertStatus(200);
        $this->assertEquals(1, $unreadList->json('data.total'));

        // Mark all remaining unread alerts as read
        $this->actingAs($tier1)->postJson('/api/acs/alerts/read-all')->assertStatus(200);
        $this->assertTrue($alert2->fresh()->is_read);
        $this->assertFalse($alert2->fresh()->is_resolved);

        $stats = $this->actingAs($tier1)->getJson('/api/acs/stats')->assertStatus(200);
        $this->assertEquals(0, $stats->json('data.unread_alerts'));
        $this->assertEquals(2, $stats->json('data.unresolved_alerts'));

        // Running EvaluateAcsAlertsJob must NOT recreate the alert because it is still unresolved
        (new EvaluateAcsAlertsJob())->handle(app(AcsNotificationService::class));
        $this->assertEquals(2, AcsAlert::where('acs_device_id', $device->id)->count());
    }
}
