<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Demo data around central Tel Aviv. */
    public function run(): void
    {
        User::factory()->admin()->create([
            'name' => 'מנהל',
            'phone' => '+972500000000',
            'email' => 'admin@example.com',
        ]);

        User::factory()->create(['name' => 'נוסע לדוגמה', 'phone' => '+972500000001']);

        $spots = [[32.0853, 34.7818], [32.0809, 34.7806], [32.0731, 34.7925], [32.0663, 34.7778]];
        foreach ($spots as $i => [$lat, $lng]) {
            Driver::factory()->onlineAt($lat, $lng)->create();
        }
    }
}
