<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return ['kind' => 'organization', 'name' => fake()->unique()->company()];
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }

    public function mergedInto(Customer $customer): static
    {
        return $this->state(['merged_into_id' => $customer->id, 'merged_at' => now()]);
    }

    public function contact(string $name, ?string $email = null, ?string $phone = null): static
    {
        return $this->afterCreating(fn (Customer $customer) => $customer->contacts()->create(['name' => $name, 'email' => $email, 'phone' => $phone, 'is_primary' => true]));
    }
}
