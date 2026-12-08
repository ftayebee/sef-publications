<?php

namespace Tests\Concerns;

use App\Models\Chapter;
use App\Models\User;

trait BuildsQuestions
{
    protected function admin(): User
    {
        return User::factory()->admin()->create();
    }

    protected function teacher(): User
    {
        return User::factory()->teacher()->create();
    }

    protected function student(): User
    {
        return User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function basePayload(Chapter $chapter, array $overrides = []): array
    {
        return array_merge([
            'action' => 'draft',
            'education_category_id' => $chapter->subject->education_category_id,
            'subject_id' => $chapter->subject_id,
            'chapter_id' => $chapter->id,
            'difficulty' => 'medium',
            'language' => 'en',
            'tags' => ['kinematics'],
            'attachment_ids' => [],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function mcqPayload(Chapter $chapter, array $overrides = []): array
    {
        return $this->basePayload($chapter, array_merge([
            'type' => 'mcq',
            'body' => '<p>What is the SI unit of force?</p>',
            'options' => [
                ['body' => 'Joule'],
                ['body' => 'Newton'],
                ['body' => 'Watt'],
                ['body' => 'Pascal'],
            ],
            'correct_option' => 1,
            'explanation' => '<p>Force is measured in newtons.</p>',
            'marks' => 1,
            'negative_marks' => 0.25,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function cqPayload(Chapter $chapter, array $overrides = []): array
    {
        return $this->basePayload($chapter, array_merge([
            'type' => 'cq',
            'title' => 'Trolley on a smooth floor',
            'body' => '<p>A trolley of mass 20 kg is pushed with a force of 50 N.</p>',
            'parts' => [
                ['body' => 'What is inertia?', 'marks' => 1],
                ['body' => 'Explain the second law of motion.', 'marks' => 2],
                ['body' => 'Calculate the acceleration.', 'marks' => 3],
                ['body' => 'Analyse the distance travelled.', 'marks' => 4],
            ],
            'marks' => 10,
        ], $overrides));
    }
}
