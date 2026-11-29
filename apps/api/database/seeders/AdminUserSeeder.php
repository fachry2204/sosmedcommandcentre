<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'admin@sosmedcenter.local'],
            [
                'name' => 'Administrator',
                'username' => 'admin',
                'password' => 'admin123',
                'email_verified_at' => now(),
            ]
        );

        $user->username = 'admin';
        $user->save();

        $workspace = Workspace::firstOrCreate(
            ['slug' => 'sosmedcenter-admin'],
            [
                'name' => 'SosmedCenter Admin',
                'owner_id' => $user->id,
                'settings' => [],
            ]
        );

        if (!$workspace->members()->where('users.id', $user->id)->exists()) {
            $workspace->members()->attach($user->id, ['role' => 'owner']);
        }
    }
}
