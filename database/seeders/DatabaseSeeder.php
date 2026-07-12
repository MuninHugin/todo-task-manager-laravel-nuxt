<?php

namespace Database\Seeders;

use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if(User::get()->isEmpty()) {
            $admin = User::factory()->admin()->create([
                'name' => 'Admin',
                'email' => 'admin@example.com',
                'password' => 'password',
            ]);

            $user1 = User::factory()->create([
                'name' => 'User 1',
                'email' => 'user@example.com',
                'password' => 'password',
            ]);
            $user2 = User::factory()->blocked()->create([
                'name' => 'User blocked',
                'email' => 'user2@example.com',
                'password' => 'password',
            ]);

            Task::factory()->count(5)->create(['user_id' => $admin->id]);
            Task::factory()->count(8)->create(['user_id' => $user1->id]);
            Task::factory()->count(5)->create(['user_id' => $user2->id]);
        }
    }
}
