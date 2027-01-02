<?php

namespace Database\Seeders;

use Vandiza\NetsightCore\Models\StaffNoc;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class TenantInitialSeeder extends Seeder
{
    /**
     * Buat admin awal hanya bila belum ada.
     *
     * Password awal wajib datang dari env NETSIGHT_ADMIN_PASSWORD yang
     * di-generate acak oleh netsight-ctl saat fresh install dan diteruskan
     * sementara ke proses seeder (tidak disimpan plaintext di .env).
     * Install ulang tidak menyentuh password, TOTP, atau status admin lama.
     */
    public function run(): void
    {
        $exists = StaffNoc::query()
            ->where('email', 'admin@netsight.xyz')
            ->exists();

        if ($exists) {
            $this->command?->info('NETSIGHT_ADMIN_EXISTS');

            return;
        }

        $password = (string) (getenv('NETSIGHT_ADMIN_PASSWORD') ?: env('NETSIGHT_ADMIN_PASSWORD', ''));
        if (strlen($password) < 12) {
            throw new RuntimeException(
                'NETSIGHT_ADMIN_PASSWORD wajib diisi minimal 12 karakter untuk membuat admin awal.'
            );
        }

        StaffNoc::create([
            'name' => 'Tenant Admin',
            'email' => 'admin@netsight.xyz',
            'password_hash' => Hash::make($password),
            'totp_secret' => null,
            'role' => 'ADMIN',
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $this->command?->info('NETSIGHT_ADMIN_CREATED');
    }
}
