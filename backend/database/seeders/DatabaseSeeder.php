<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CategorySeeder::class,
            ServiceSeeder::class,
        ]);

        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            return;
        }

        $admin = User::query()->firstOrNew(['email' => $email]);
        $admin->fill([
            'name' => env('ADMIN_NAME', 'RebbaStudio Admin'),
            'account_type' => AccountType::Admin,
            'can_hire' => false,
            'can_provide_services' => false,
            'status' => UserStatus::Active,
        ]);
        $admin->forceFill([
            'email_verified_at' => $admin->email_verified_at ?? now(),
        ]);

        if (! $admin->exists) {
            $admin->password = $password;
        }

        $admin->save();
    }
}
