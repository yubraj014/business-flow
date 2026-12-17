<?php

namespace Database\Factories;

use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Business> */
class BusinessFactory extends Factory
{
    protected $model = Business::class;

    public function definition(): array
    {
        $acronym = fake()->unique()->lexify('????????'); // 8 lowercase letters

        return [
            'name' => fake()->company(),
            'acronym' => $acronym,
            'domain' => "{$acronym}.localhost",
            'database' => "bf_{$acronym}",
            'owner_email' => fake()->safeEmail(),
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => 'active']);
    }
}
