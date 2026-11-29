<?php

namespace Database\Seeders;

use App\Models\Person;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database: one person who may log in with the address. Installations use the installer
     * and the demo data instead (php artisan kasmin:demo).
     */
    public function run(): void
    {
        $person = Person::factory()->create(['first_name' => 'Test', 'last_name' => 'Person']);
        $person->contactPoints()->create(['type' => 'email', 'value' => 'test@example.com', 'purposes' => ['login', 'information'], 'is_primary' => true]);
    }
}
