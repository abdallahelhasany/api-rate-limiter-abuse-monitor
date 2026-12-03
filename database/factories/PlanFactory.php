<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Test plan '.fake()->unique()->numberBetween(1, 9999),
            'slug' => 'test-plan-'.fake()->unique()->numberBetween(1, 99999),
            'description' => 'Plan used by the test suite.',
            'limits' => [
                'default' => ['limit' => 30, 'window' => 60],
                'search' => ['limit' => 10, 'window' => 60],
                'write' => ['limit' => 15, 'window' => 60],
                'export' => ['limit' => 2, 'window' => 60],
            ],
            'is_default' => false,
        ];
    }
}
