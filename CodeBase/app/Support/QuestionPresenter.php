<?php

namespace App\Support;

use App\Models\Question;
use App\Models\QuestionAttachment;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Shapes questions for the frontend.
 *
 * summary()  - list rows (no answers)
 * detail()   - authoring view for admins/teachers (includes answers and guidance)
 * student()  - what a learner-facing surface may receive: never the correct
 *              option, explanation, marking guidance or reference material
 */
class QuestionPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Question $question, ?User $viewer = null): array
    {
        return [
            'id' => $question->id,
            'code' => $question->code,
            'type' => $question->type->value,
            'status' => $question->status->value,
            'difficulty' => $question->difficulty->value,
            'marks' => $question->marks,
            'title' => $question->title,
            'preview' => Str::limit($question->body_text ?: ($question->title ?: ''), 160),
            'category' => $question->category?->only(['id', 'name']),
            'subject' => $question->subject?->only(['id', 'name']),
            'chapter' => $question->chapter?->only(['id', 'name']),
            'creator' => $question->creator?->only(['id', 'name']),
            'archived' => $question->isArchived(),
            'submitted_at' => $question->submitted_at?->toIso8601String(),
            'updated_at' => $question->updated_at?->toIso8601String(),
            'can' => $viewer ? self::abilities($question, $viewer) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Question $question, User $viewer): array
    {
        $question->loadMissing(['category', 'subject', 'chapter', 'creator', 'reviewer', 'options', 'parts', 'tags', 'attachments']);

        return self::summary($question, $viewer) + [
            'body' => $question->body,
            'explanation' => $question->explanation,
            'negative_marks' => $question->negative_marks,
            'language' => $question->language,
            'source' => $question->source,
            'tags' => $question->tags->pluck('name')->all(),
            'options' => $question->options->map(fn ($option) => [
                'id' => $option->id,
                'body' => $option->body,
                'is_correct' => $option->is_correct,
            ])->all(),
            'parts' => $question->parts->map(fn ($part) => [
                'id' => $part->id,
                'body' => $part->body,
                'marks' => $part->marks,
            ])->all(),
            'attachments' => $question->attachments->map(fn ($a) => self::attachment($a))->all(),
            'review_feedback' => $question->review_feedback,
            'reviewer' => $question->reviewer?->only(['id', 'name']),
            'reviewed_at' => $question->reviewed_at?->toIso8601String(),
            'created_at' => $question->created_at?->toIso8601String(),
        ];
    }

    /**
     * Learner-safe representation for future exam / practice features.
     *
     * @return array<string, mixed>
     */
    public static function student(Question $question): array
    {
        $question->loadMissing(['options', 'parts', 'attachments']);

        return [
            'id' => $question->id,
            'code' => $question->code,
            'type' => $question->type->value,
            'title' => $question->title,
            'body' => $question->body,
            'marks' => $question->marks,
            'options' => $question->options->map(fn ($option) => [
                'id' => $option->id,
                'body' => $option->body,
            ])->all(),
            'parts' => $question->parts->map(fn ($part) => [
                'id' => $part->id,
                'body' => $part->body,
                'marks' => $part->marks,
            ])->all(),
            'images' => $question->attachments
                ->where('kind', QuestionAttachment::KIND_IMAGE)
                ->map(fn ($a) => ['id' => $a->id])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function attachment(QuestionAttachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'kind' => $attachment->kind,
            'name' => $attachment->original_name,
            'mime_type' => $attachment->mime_type,
            'size' => $attachment->size,
            'is_image' => $attachment->isImage(),
            'url' => route('question-attachments.show', $attachment),
        ];
    }

    /**
     * @return array<string, bool>
     */
    public static function abilities(Question $question, User $viewer): array
    {
        return [
            'update' => $viewer->can('update', $question),
            'submit' => $viewer->can('submit', $question),
            'review' => $viewer->can('review', $question),
            'archive' => $viewer->can('archive', $question),
            'restore' => $viewer->can('restore', $question),
            'duplicate' => $viewer->can('duplicate', $question),
        ];
    }
}
