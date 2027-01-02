<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Vandiza\NetsightCore\Models\StaffNoc;

uses(RefreshDatabase::class);

it('resets admin password explicitly without changing TOTP and revokes tokens', function () {
    $totp = Crypt::encryptString('JBSWY3DPEHPK3PXP');
    $admin = StaffNoc::create([
        'name' => 'Tenant Admin',
        'email' => 'admin@netsight.xyz',
        'password_hash' => Hash::make('OldPassword123'),
        'totp_secret_encrypted' => $totp,
        'role' => 'ADMIN',
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $admin->createToken('session');

    $this->artisan('netsight:reset-admin-password', [
        'email' => 'admin@netsight.xyz',
        '--password' => 'NewPassword456',
    ])->expectsOutputToContain('NETSIGHT_ADMIN_PASSWORD_RESET')
        ->assertExitCode(0);

    $admin->refresh();
    expect(Hash::check('NewPassword456', $admin->password_hash))->toBeTrue()
        ->and($admin->must_change_password)->toBeTrue()
        ->and($admin->totp_secret_encrypted)->toBe($totp)
        ->and($admin->tokens()->count())->toBe(0);
});

it('reports initial admin password state for installer recovery', function () {
    StaffNoc::create([
        'name' => 'Tenant Admin',
        'email' => 'admin@netsight.xyz',
        'password_hash' => Hash::make('InitialPassword123'),
        'role' => 'ADMIN',
        'is_active' => true,
        'must_change_password' => true,
    ]);

    $this->artisan('netsight:admin-password-state')
        ->expectsOutputToContain('NETSIGHT_ADMIN_MUST_CHANGE')
        ->assertExitCode(0);
});
