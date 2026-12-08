<?php

namespace Database\Factories;

use App\Enums\ContentStatus;
use App\Models\Chapter;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds a complete, valid MCQ draft by default.
 *
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    public function definition(): array
    {
        $text = rtrim(fake()->unique()->sentence(8), '.').'?';

        return [
            'type' => 'mcq',
            'chapter_id' => Chapter::factory(),
            'subject_id' => fn (array $attributes) => Chapter::find($attributes['chapter_id'])->subject_id,
            'education_category_id' => fn (array $attributes) => Chapter::find($attributes['chapter_id'])->subject->education_category_id,
            'body' => '<p>'.$text.'</p>',
            'body_text' => $text,
            'difficulty' => 'medium',
            'marks' => 1,
            'language' => 'en',
            'status' => ContentStatus::Draft,
            'created_by' => User::factory()->teacher(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Question $question) {
            if ($question->type->value === 'mcq' && $question->options()->doesntExist()) {
                foreach (['Alpha', 'Beta', 'Gamma', 'Delta'] as $position => $body) {
                    $question->options()->create(['position' => $position, 'body' => $body, 'is_correct' => $position === 2]);
                }
            }

            if ($question->type->value === 'cq' && $question->parts()->doesntExist()) {
                foreach ([1, 2, 3, 4] as $position => $marks) {
                    $question->parts()->create(['position' => $position, 'body' => 'Part '.($position + 1), 'marks' => $marks]);
                }
            }
        });
    }

    public function cq(): static
    {
        return $this->state(['type' => 'cq', 'marks' => 10]);
    }

    public function by(User $user): static
    {
        return $this->state(['created_by' => $user->id]);
    }

    public function in(Chapter $chapter): static
    {
        return $this->state(['chapter_id' => $chapter->id]);
    }

    public function pending(): static
    {
        return $this->state(['status' => ContentStatus::Pending, 'submitted_at' => now()]);
    }

    public function approved(): static
    {
        return $this->state(['status' => ContentStatus::Approved, 'submitted_at' => now(), 'reviewed_at' => now()]);
    }

    public function rejected(): static
    {
        return $this->state(['status' => ContentStatus::Rejected, 'submitted_at' => now(), 'reviewed_at' => now(), 'review_feedback' => 'Needs work.']);
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
