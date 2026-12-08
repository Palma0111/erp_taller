<?php

namespace Database\Seeders;

use App\Modules\Clients\Models\Client;
use Illuminate\Database\Seeder;

class ClientSeeder extends Seeder
{
    public const TOTAL = 10;

    public function run(): void
    {
        Client::factory()->count(self::TOTAL)->create();
    }
}
