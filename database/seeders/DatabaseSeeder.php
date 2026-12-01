<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Creates the UI admin from ADMIN_EMAIL / ADMIN_PASSWORD (used by the setup script).
     * For more users: php artisan sheets:admin someone@example.com
     */
    public function run(): void
    {
        if ($email = env('ADMIN_EMAIL')) {
            User::updateOrCreate(['email' => $email], [
                'name' => 'Admin',
                'password' => Hash::make(env('ADMIN_PASSWORD') ?: 'password'),
            ]);
        }
    }
}
