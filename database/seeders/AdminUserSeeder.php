<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Administrator',
                'email' => 'admin@sosmedcenter.local',
                'password' => 'admin123',
                'email_verified_at' => now(),
            ]
        );

        $workspace = Workspace::firstOrCreate(
            ['slug' => 'sosmedcenter-admin'],
            ['name' => 'SosmedCenter Admin', 'owner_id' => $user->id, 'settings' => []]
        );

        if (!$workspace->members()->where('users.id', $user->id)->exists()) {
            $workspace->members()->attach($user->id, ['role' => 'owner']);
        }
    }
}
