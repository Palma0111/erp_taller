<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            // La flota y los conductores llegan por la sincronización, como siempre.
            FleetSeeder::class,
            // Estos dos necesitan un usuario (php artisan users:create); sin él, avisan y no hacen nada.
            ProductSeeder::class,
            WorkOrderSeeder::class,
        ]);
    }
}
