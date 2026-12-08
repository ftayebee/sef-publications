<?php

namespace Database\Factories;

use App\Models\EducationCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EducationCategory>
 */
class EducationCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Category '.fake()->unique()->numerify('####'),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
