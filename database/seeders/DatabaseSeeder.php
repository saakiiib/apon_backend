<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Creates/updates the Super Admin account used for /admin/login.
     * Idempotent: re-running `php artisan db:seed` resets this account's
     * password to the value below and ensures is_admin=true.
     *
     * SECURITY: after first login on a live deployment, change this
     * password (tinker/CLI) — it is visible to anyone with repo access.
     */
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@mentosoftware.com'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('AponAdmin2026!'),
            ]
        );

        $admin->forceFill([
            'is_admin' => true,
            'is_partner' => false,
            'premium_until' => null,
        ])->save();
    }
}
