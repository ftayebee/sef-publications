<?php

namespace Database\Factories;

use App\Models\EducationCategory;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'education_category_id' => EducationCategory::factory(),
            'name' => 'Subject '.fake()->unique()->numerify('####'),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
