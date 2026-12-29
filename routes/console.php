<?php

use Vandiza\NetsightCore\Jobs\SyncRouterUsersJob;
use Vandiza\NetsightCore\Jobs\WatchdogOrphanedSessionJob;
use Vandiza\NetsightCore\Models\Router;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes & Scheduling
|--------------------------------------------------------------------------
*/

// Demo Sandbox Commands (Non-Production Only)
if (app()->environment('local', 'demo')) {
    Schedule::command('app:cleanup-demo-sandboxes')->hourly();
    Schedule::command('app:warm-demo-sandboxes')->everyMinute()->withoutOverlapping();
}

// Staggered Background Sync
// Berjalan setiap menit, mendistribusikan beban query ke Mikrotik.
Schedule::call(function () {
    $currentMinute = now()->minute;

    // Ambil router yang offset-nya cocok dengan menit saat ini
    $routers = Router::where('sync_offset_minutes', $currentMinute)
        ->get();

    if ($routers->isEmpty()) {
        return;
    }

    Log::debug("Dispatching sync jobs for {$routers->count()} routers at minute {$currentMinute}");

    foreach ($routers as $router) {
        dispatch(new SyncRouterUsersJob($router));
    }
})->everyMinute()->name('staggered-sync')->withoutOverlapping();


// Torch Orphaned Session Watchdog
Schedule::call(function () {
    $interval = (int) config('netsight.watchdog.interval_seconds', 15);
    $runs = max(1, (int) floor(60 / max(1, $interval)));

    for ($i = 0; $i < $runs; $i++) {
        dispatch(new WatchdogOrphanedSessionJob())
            ->delay(now()->addSeconds($i * $interval));
    }
})->everyMinute()->name('torch-watchdog');
// SNMP poller: traffic 10 detik, health 60 detik, stagger antar router.
// Job unique per bucket waktu dan basi dibuang di job, jadi antrean
// tidak menumpuk saat target mati.
Schedule::call(function () {
    $base = now()->startOfMinute()->timestamp;
    $routers = Router::whereNotNull('snmp_community')->get();
    foreach ($routers as $router) {
        if (trim((string) $router->snmp_community) === '') {
            continue;
        }
        $stagger = $router->id % 5;
        if (!empty($router->monitored_interface)) {
            for ($i = 0; $i < 6; $i++) {
                $at = $base + ($i * 10) + $stagger;
                dispatch(new \Vandiza\NetsightCore\Jobs\PollRouterSnmpJob($router, 'traffic', $at))
                    ->delay(now()->setTimestamp($at));
            }
        }
        $healthAt = $base + ($router->id % 50);
        dispatch(new \Vandiza\NetsightCore\Jobs\PollRouterSnmpJob($router, 'health', $healthAt))
            ->delay(now()->setTimestamp($healthAt));
    }
})->everyMinute()->name('snmp-poller')->withoutOverlapping();

// OLT ONU Status & Power Poller
Schedule::command('netsight:poll-olts')
    ->everyFiveMinutes()
    ->name('olt-poller')
    ->withoutOverlapping();

// Traffic History Aggregator
Schedule::command('netsight:aggregate-traffic')
    ->everyFiveMinutes()
    ->name('traffic-aggregator')
    ->withoutOverlapping();

// ACS Device Inventory & Telemetry Poller
Schedule::job(new \Vandiza\NetsightCore\Jobs\SyncGenieAcsDevicesJob())
    ->everyTwoMinutes()
    ->name('acs-device-sync')
    ->withoutOverlapping();

// ACS Task Poller (Check status of pending tasks in GenieACS)
Schedule::job(new \Vandiza\NetsightCore\Jobs\SyncAcsTasksJob())
    ->everyMinute()
    ->name('acs-task-poller')
    ->withoutOverlapping();
