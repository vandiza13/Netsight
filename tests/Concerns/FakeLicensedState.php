<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Vandiza\NetsightCore\Http\Middleware\LicenseGuardMiddleware;

/**
 * Pasang lisensi berbayar sah bertanda tangan untuk test fitur.
 *
 * Sejak v1.10.18 cache valid saja tidak cukup, LicenseGuard dan gerbang
 * pekerjaan latar mewajibkan signed state yang cocok dengan kunci.
 */
trait FakeLicensedState
{
    private array $fakeLicensePreservedFiles = [];

    protected function setUpFakeLicensedState(string $key = 'test-license-key'): void
    {
        foreach (['license.key', 'installation.id', 'license-state.json'] as $name) {
            $path = storage_path('app/'.$name);
            $this->fakeLicensePreservedFiles[$path] = File::exists($path) ? File::get($path) : null;
        }

        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($resource, $privateKey);

        Config::set('netsight.license.central_url', 'https://central.test');
        Config::set('netsight.license.public_key', openssl_pkey_get_details($resource)['key']);
        Config::set('netsight.license.key', $key);

        $payload = [
            'status' => 'valid',
            'plan' => 'paid',
            'max_routers' => 100,
            'expires_at' => now()->addYear()->toIso8601String(),
            'first_activated_at' => null,
            'installation_id' => LicenseGuardMiddleware::installationId(),
            'license_key_hash' => hash('sha256', $key),
            'timestamp' => now()->timestamp,
        ];
        openssl_sign(
            json_encode($payload, JSON_UNESCAPED_SLASHES),
            $signature,
            $privateKey,
            OPENSSL_ALGO_SHA256
        );
        $payload['signature_v2'] = base64_encode($signature);

        File::put(storage_path('app/license.key'), $key);
        LicenseGuardMiddleware::saveSignedState($payload, now()->timestamp, 'localhost');
        Cache::put(LicenseGuardMiddleware::CACHE_KEY, 'valid', 3600);

        $this->beforeApplicationDestroyed(fn () => $this->restoreFakeLicenseFiles());
    }

    protected function restoreFakeLicenseFiles(): void
    {
        foreach ($this->fakeLicensePreservedFiles as $path => $content) {
            if ($content === null) {
                if (File::exists($path)) {
                    File::delete($path);
                }
            } else {
                File::put($path, $content);
            }
        }

    }
}
