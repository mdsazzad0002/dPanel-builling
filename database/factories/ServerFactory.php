<?php

namespace Database\Factories;

use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Server>
 */
class ServerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'url' => 'https://'.fake()->unique()->domainWord().'.panel.test',
            'client_id' => 'billing',
            'secret' => str_repeat('s', 64),
            'api_token' => 'dp-api-test',
        ];
    }
}
