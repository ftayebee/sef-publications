<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\QuestionAttachment;
use App\Models\Tag;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Creates, updates and duplicates questions together with their options,
 * parts, tags and attachments, always inside one transaction.
 */
class QuestionService
{
    public function __construct(private readonly QuestionWorkflow $workflow) {}

    /**
     * @param  array<string, mixed>  $data  validated wizard payload
     * @param  bool  $submit  whether the author asked to submit for review
     */
    public function save(User $actor, ?Question $question, array $data, bool $submit): Question
    {
        return DB::transaction(function () use ($actor, $question, $data, $submit) {
            $isNew = $question === null;
            $question ??= new Question;
            $statusBefore = $question->status;

            $type = QuestionType::from($data['type']);
            $body = RichText::sanitize($data['body'] ?? null);

            $question->fill([
                'type' => $type,
                'education_category_id' => $data['education_category_id'],
                'subject_id' => $data['subject_id'],
                'chapter_id' => $data['chapter_id'],
                'title' => filled($data['title'] ?? null) ? trim($data['title']) : null,
                'body' => $body,
                'body_text' => RichText::toText($body) ?: null,
                'explanation' => RichText::sanitize($data['explanation'] ?? null),
                'difficulty' => $data['difficulty'],
                'marks' => $data['marks'],
                'negative_marks' => $type === QuestionType::Mcq && filled($data['negative_marks'] ?? null) ? $data['negative_marks'] : null,
                'language' => $data['language'],
                'source' => filled($data['source'] ?? null) ? trim($data['source']) : null,
            ]);

            if ($isNew) {
                $question->created_by = $actor->id;
                $question->status = ContentStatus::Draft;
            }

            $question->save();

            if ($type === QuestionType::Mcq) {
                $this->syncOptions($question, $data['options'] ?? [], $data['correct_option'] ?? null);
                $question->parts()->delete();
            } else {
                $this->syncParts($question, $data['parts'] ?? []);
                $question->options()->delete();
            }

            $this->syncTags($question, $data['tags'] ?? []);
            $this->syncAttachments($question, $actor, $data['attachment_ids'] ?? []);

            if ($isNew) {
                $this->workflow->log($question, $actor, 'created', null, ContentStatus::Draft);
            } elseif ($statusBefore !== ContentStatus::Draft) {
                $this->workflow->log($question, $actor, 'updated', $statusBefore, $statusBefore);
            }

            $question->unsetRelations();

            if ($statusBefore === ContentStatus::Approved && ! $actor->isAdmin()) {
                $this->workflow->sendRevisionToReview($question, $actor);
            } elseif ($submit && $question->status->isSubmittable()) {
                $this->workflow->submit($question, $actor);
            }

            return $question;
        });
    }

    /**
     * Copies a question into a new private draft owned by $actor.
     */
    public function duplicate(Question $source, User $actor): Question
    {
        return DB::transaction(function () use ($source, $actor) {
            $source->loadMissing(['options', 'parts', 'tags', 'attachments']);

            $copy = $source->replicate([
                'code', 'status', 'created_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_feedback', 'archived_at',
            ]);
            $copy->created_by = $actor->id;
            $copy->status = ContentStatus::Draft;
            $copy->save();

            foreach ($source->options as $option) {
                $copy->options()->create($option->only(['position', 'body', 'is_correct']));
            }

            foreach ($source->parts as $part) {
                $copy->parts()->create($part->only(['position', 'body', 'marks']));
            }

            $copy->tags()->sync($source->tags->modelKeys());

            foreach ($source->attachments as $attachment) {
                $disk = Storage::disk($attachment->disk);

                if (! $disk->exists($attachment->path)) {
                    continue;
                }

                $extension = pathinfo($attachment->path, PATHINFO_EXTENSION);
                $newPath = dirname($attachment->path).'/'.Str::random(40).($extension ? '.'.$extension : '');
                $disk->copy($attachment->path, $newPath);

                $duplicate = new QuestionAttachment($attachment->only(['kind', 'disk', 'original_name', 'mime_type', 'size']));
                $duplicate->path = $newPath;
                $duplicate->uploaded_by = $actor->id;
                $copy->attachments()->save($duplicate);
            }

            $this->workflow->log($copy, $actor, 'duplicated', null, ContentStatus::Draft, 'Copied from '.$source->code.'.');

            return $copy;
        });
    }

    /**
     * Options are matched by position so that option ids stay stable across
     * edits (future exam answers will reference them).
     *
     * @param  array<int, array{body?: string|null}>  $options
     */
    private function syncOptions(Question $question, array $options, mixed $correctIndex): void
    {
        $options = array_values($options);
        $existing = $question->options()->get()->keyBy('position');

        foreach ($options as $position => $option) {
            $attributes = [
                'body' => filled($option['body'] ?? null) ? trim((string) $option['body']) : null,
                'is_correct' => $correctIndex !== null && (int) $correctIndex === $position,
            ];

            if ($existing->has($position)) {
                $existing[$position]->update($attributes);
            } else {
                $question->options()->create(['position' => $position] + $attributes);
            }
        }

        $question->options()->where('position', '>=', count($options))->delete();
    }

    /**
     * For a CQ with parts, the total is always derived from the parts.
     *
     * @param  array<int, array{body?: string|null, marks?: mixed}>  $parts
     */
    private function syncParts(Question $question, array $parts): void
    {
        $parts = array_values($parts);
        $existing = $question->parts()->get()->keyBy('position');

        foreach ($parts as $position => $part) {
            $attributes = [
                'body' => filled($part['body'] ?? null) ? trim((string) $part['body']) : null,
                'marks' => (float) ($part['marks'] ?? 0),
            ];

            if ($existing->has($position)) {
                $existing[$position]->update($attributes);
            } else {
                $question->parts()->create(['position' => $position] + $attributes);
            }
        }

        $question->parts()->where('position', '>=', count($parts))->delete();

        if (count($parts) > 0) {
            $question->marks = array_sum(array_map(fn ($part) => (float) ($part['marks'] ?? 0), $parts));
            $question->save();
        }
    }

    /**
     * @param  array<int, string>  $names
     */
    private function syncTags(Question $question, array $names): void
    {
        $ids = [];

        foreach ($names as $name) {
            $name = Str::squish((string) $name);

            if ($name === '') {
                continue;
            }

            $ids[] = Tag::firstOrCreate(['slug' => Str::lower($name)], ['name' => $name])->id;
        }

        $question->tags()->sync(array_unique($ids));
    }

    /**
     * Only files the actor uploaded and that are not attached elsewhere may be
     * claimed; ids are never trusted on their own.
     *
     * @param  array<int, int|string>  $ids
     */
    private function syncAttachments(Question $question, User $actor, array $ids): void
    {
        $ids = array_map('intval', $ids);

        QuestionAttachment::query()
            ->whereIn('id', $ids)
            ->whereNull('question_id')
            ->where('uploaded_by', $actor->id)
            ->update(['question_id' => $question->id]);

        $question->attachments()->whereNotIn('id', $ids)->get()->each->delete();
    }
}
