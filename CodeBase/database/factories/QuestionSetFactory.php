<?php

namespace Database\Factories;

use App\Enums\ContentStatus;
use App\Models\QuestionSet;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionSet>
 */
class QuestionSetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => 'Set '.fake()->unique()->numerify('####'),
            'subject_id' => Subject::factory(),
            'education_category_id' => fn (array $attributes) => Subject::find($attributes['subject_id'])->education_category_id,
            'status' => ContentStatus::Draft,
            'created_by' => User::factory()->teacher(),
        ];
    }
}
