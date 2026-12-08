<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Models\Question;
use App\Models\User;
use App\Support\QuestionRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Owns every status transition of a question:
 *
 *   Draft -> Pending review -> Approved / Rejected -> (corrected) -> Pending review ...
 *
 * Authorization is the caller's job (policies); this class enforces that the
 * transition itself is legal and writes the audit trail.
 */
class QuestionWorkflow
{
    /**
     * Submit a draft or rejected question. Teachers go to Pending review;
     * an administrator's own submission is published immediately.
     *
     * @throws ValidationException when the stored question is incomplete
     */
    public function submit(Question $question, User $actor): Question
    {
        if (! $question->status->isSubmittable()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft or rejected questions can be submitted for review.',
            ]);
        }

        $this->assertComplete($question);

        return DB::transaction(function () use ($question, $actor) {
            $from = $question->status;
            $question->submitted_at = now();

            if ($actor->isAdmin()) {
                $this->markApproved($question, $actor);
                $question->save();
                $this->log($question, $actor, 'approved', $from, ContentStatus::Approved, 'Published directly by an administrator.');
            } else {
                $question->status = ContentStatus::Pending;
                $question->save();
                $this->log($question, $actor, $from === ContentStatus::Rejected ? 'resubmitted' : 'submitted', $from, ContentStatus::Pending);
            }

            return $question;
        });
    }

    /**
     * A teacher changed an approved question: published content never changes
     * silently, so the question goes back to Pending review.
     */
    public function sendRevisionToReview(Question $question, User $actor): Question
    {
        return DB::transaction(function () use ($question, $actor) {
            $from = $question->status;
            $question->status = ContentStatus::Pending;
            $question->submitted_at = now();
            $question->save();

            $this->log($question, $actor, 'revised', $from, ContentStatus::Pending, 'Approved question edited by its author and returned for review.');

            return $question;
        });
    }

    public function approve(Question $question, User $reviewer): Question
    {
        $this->assertPending($question);

        return DB::transaction(function () use ($question, $reviewer) {
            $this->markApproved($question, $reviewer);
            $question->save();
            $this->log($question, $reviewer, 'approved', ContentStatus::Pending, ContentStatus::Approved);

            return $question;
        });
    }

    public function reject(Question $question, User $reviewer, string $feedback): Question
    {
        $this->assertPending($question);

        return DB::transaction(function () use ($question, $reviewer, $feedback) {
            $question->status = ContentStatus::Rejected;
            $question->reviewed_by = $reviewer->id;
            $question->reviewed_at = now();
            $question->review_feedback = $feedback;
            $question->save();

            $this->log($question, $reviewer, 'rejected', ContentStatus::Pending, ContentStatus::Rejected, $feedback);

            return $question;
        });
    }

    public function archive(Question $question, User $actor): Question
    {
        if ($question->isArchived()) {
            return $question;
        }

        $question->archived_at = now();
        $question->save();
        $this->log($question, $actor, 'archived', $question->status, $question->status);

        return $question;
    }

    public function restore(Question $question, User $actor): Question
    {
        if (! $question->isArchived()) {
            return $question;
        }

        $question->archived_at = null;
        $question->save();
        $this->log($question, $actor, 'restored', $question->status, $question->status);

        return $question;
    }

    public function log(
        Question $question,
        ?User $actor,
        string $action,
        ?ContentStatus $from = null,
        ?ContentStatus $to = null,
        ?string $feedback = null,
    ): void {
        $question->activities()->create([
            'user_id' => $actor?->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'feedback' => $feedback,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function assertComplete(Question $question): void
    {
        $payload = QuestionRules::payloadFrom($question);

        $validator = Validator::make(
            $payload,
            QuestionRules::rules($payload, complete: true, existing: $question),
            QuestionRules::messages(),
            QuestionRules::attributes(),
        );

        $validator->after(fn ($v) => QuestionRules::after($v, $payload, complete: true));

        $validator->validate();
    }

    private function markApproved(Question $question, User $reviewer): void
    {
        $question->status = ContentStatus::Approved;
        $question->reviewed_by = $reviewer->id;
        $question->reviewed_at = now();
        $question->review_feedback = null;
    }

    private function assertPending(Question $question): void
    {
        if ($question->status !== ContentStatus::Pending) {
            throw ValidationException::withMessages([
                'status' => 'Only questions that are pending review can be approved or rejected.',
            ]);
        }
    }
}
