<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Models\QuestionSet;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class QuestionSetService
{
    /**
     * @param  array<string, mixed>  $data  validated builder payload
     */
    public function save(User $actor, ?QuestionSet $set, array $data, bool $submit): QuestionSet
    {
        return DB::transaction(function () use ($actor, $set, $data, $submit) {
            $isNew = $set === null;
            $set ??= new QuestionSet;

            $set->fill([
                'title' => trim($data['title']),
                'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                'education_category_id' => $data['education_category_id'],
                'subject_id' => $data['subject_id'],
                'chapter_id' => $data['chapter_id'] ?? null,
            ]);

            if ($isNew) {
                $set->created_by = $actor->id;
                $set->status = ContentStatus::Draft;
            }

            $set->save();

            $this->syncItems($set, array_values($data['items'] ?? []));

            if ($submit && $set->status->isSubmittable()) {
                $this->submit($set, $actor);
            }

            return $set;
        });
    }

    /**
     * Teachers send the set to review; an administrator publishes directly.
     */
    public function submit(QuestionSet $set, User $actor): QuestionSet
    {
        $set->submitted_at = now();

        if ($actor->isAdmin()) {
            $set->status = ContentStatus::Approved;
            $set->reviewed_by = $actor->id;
            $set->reviewed_at = now();
            $set->review_feedback = null;
        } else {
            $set->status = ContentStatus::Pending;
        }

        $set->save();

        return $set;
    }

    public function approve(QuestionSet $set, User $reviewer): QuestionSet
    {
        $set->status = ContentStatus::Approved;
        $set->reviewed_by = $reviewer->id;
        $set->reviewed_at = now();
        $set->review_feedback = null;
        $set->save();

        return $set;
    }

    public function reject(QuestionSet $set, User $reviewer, string $feedback): QuestionSet
    {
        $set->status = ContentStatus::Rejected;
        $set->reviewed_by = $reviewer->id;
        $set->reviewed_at = now();
        $set->review_feedback = $feedback;
        $set->save();

        return $set;
    }

    /**
     * The array order is the display order. Rows are matched by question so
     * existing items keep their ids; positions are rewritten from scratch.
     *
     * @param  array<int, array{question_id: int|string, marks?: mixed}>  $items
     */
    private function syncItems(QuestionSet $set, array $items): void
    {
        $keep = array_map(fn ($item) => (int) $item['question_id'], $items);

        $set->items()->whereNotIn('question_id', $keep)->delete();

        $existing = $set->items()->get()->keyBy('question_id');

        foreach ($items as $position => $item) {
            $attributes = [
                'position' => $position,
                'marks' => filled($item['marks'] ?? null) ? (float) $item['marks'] : null,
            ];

            $questionId = (int) $item['question_id'];

            if ($existing->has($questionId)) {
                $existing[$questionId]->update($attributes);
            } else {
                $set->items()->create(['question_id' => $questionId] + $attributes);
            }
        }
    }
}
