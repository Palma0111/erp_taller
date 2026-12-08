<?php

namespace Database\Factories;

use App\Modules\Clients\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            // Formato de El Salvador: +503 seguido de 8 dígitos.
            'phone' => '+503'.fake()->numerify('7#######'),
            'email' => fake()->optional(0.7)->safeEmail(),
            'address' => fake()->optional(0.6)->streetAddress(),
            'notes' => fake()->optional(0.3)->sentence(),
        ];
    }
}
