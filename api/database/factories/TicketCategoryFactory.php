<?php

namespace Database\Factories;

use App\Models\TicketCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketCategory>
 */
class TicketCategoryFactory extends Factory
{
    protected $model = TicketCategory::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['name' => ucfirst(fake()->word()).' '.fake()->word().' '.fake()->unique()->numberBetween(1, 99999)];
    }

    public function childOf(TicketCategory $parent): static
    {
        return $this->state(['parent_id' => $parent->id]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
