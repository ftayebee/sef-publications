<?php

namespace App\Support;

use App\Enums\Difficulty;
use App\Enums\QuestionType;
use App\Models\Question;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Single source of truth for question validation.
 *
 * Used both by the wizard's form request and by the workflow when an already
 * saved draft is submitted, so the two paths can never disagree about what a
 * "complete" question is.
 *
 * $complete = false  -> draft rules (structure must be sane, content may be missing)
 * $complete = true   -> everything required for review / publication
 */
class QuestionRules
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function rules(array $data, bool $complete, ?Question $existing = null): array
    {
        $type = $data['type'] ?? null;
        $maxMarks = (int) config('examcare.marks.max');

        // New questions must point at active academic content. An existing
        // question may keep the (possibly since-deactivated) values it already has.
        $hierarchy = function (string $table, string $field, ?string $parentColumn, mixed $parentId) use ($existing) {
            return Rule::exists($table, 'id')->where(function ($query) use ($existing, $field, $parentColumn, $parentId) {
                if ($parentColumn !== null) {
                    $query->where($parentColumn, $parentId);
                }

                $query->where(function ($q) use ($existing, $field) {
                    $q->where('is_active', true);

                    if ($existing !== null) {
                        $q->orWhere('id', $existing->getAttribute($field));
                    }
                });
            });
        };

        $rules = [
            'education_category_id' => ['bail', 'required', 'integer', $hierarchy('education_categories', 'education_category_id', null, null)],
            'subject_id' => ['bail', 'required', 'integer', $hierarchy('subjects', 'subject_id', 'education_category_id', $data['education_category_id'] ?? null)],
            'chapter_id' => ['bail', 'required', 'integer', $hierarchy('chapters', 'chapter_id', 'subject_id', $data['subject_id'] ?? null)],
            'type' => ['required', Rule::in(QuestionType::values())],

            'title' => ['nullable', 'string', 'max:200'],
            'body' => [$complete ? 'required' : 'nullable', 'string', 'max:60000'],
            'explanation' => ['nullable', 'string', 'max:30000'],

            'difficulty' => ['required', Rule::in(Difficulty::values())],
            'marks' => ['bail', 'required', 'numeric', $complete ? 'gt:0' : 'min:0', 'max:'.$maxMarks],
            'language' => ['required', Rule::in(array_keys(config('examcare.languages')))],
            'source' => ['nullable', 'string', 'max:255'],

            'tags' => ['nullable', 'array', 'max:'.config('examcare.tags.max_per_question')],
            'tags.*' => ['string', 'distinct:ignore_case', 'max:'.config('examcare.tags.max_length')],

            'attachment_ids' => ['nullable', 'array', 'max:'.config('examcare.attachments.max_per_question')],
            'attachment_ids.*' => ['integer', 'distinct'],
        ];

        if ($type === QuestionType::Mcq->value) {
            $min = (int) config('examcare.mcq.min_options');
            $max = (int) config('examcare.mcq.max_options');
            $count = is_array($data['options'] ?? null) ? count($data['options']) : 0;

            $rules['options'] = $complete ? ['required', 'array', 'min:'.$min, 'max:'.$max] : ['nullable', 'array', 'max:'.$max];
            $rules['options.*.body'] = [$complete ? 'required' : 'nullable', 'string', 'max:2000'];
            $rules['correct_option'] = [
                'bail',
                $complete ? 'required' : 'nullable',
                'integer',
                'min:0',
                'max:'.max($count - 1, 0),
            ];
            $rules['negative_marks'] = ['nullable', 'numeric', 'min:0', 'lte:marks'];
        }

        if ($type === QuestionType::Cq->value) {
            $rules['parts'] = ['nullable', 'array', 'max:'.config('examcare.cq.max_parts')];
            $rules['parts.*.body'] = [$complete ? 'required' : 'nullable', 'string', 'max:5000'];
            $rules['parts.*.marks'] = ['bail', 'required', 'numeric', $complete ? 'gt:0' : 'min:0', 'max:'.$maxMarks];
        }

        return $rules;
    }

    /**
     * Cross-field checks that plain rules cannot express.
     *
     * @param  array<string, mixed>  $data
     */
    public static function after(Validator $validator, array $data, bool $complete): void
    {
        $type = $data['type'] ?? null;

        if ($complete && ! $validator->errors()->has('body') && RichText::toText((string) ($data['body'] ?? '')) === '') {
            $validator->errors()->add('body', 'The question text is required.');
        }

        if ($type === QuestionType::Mcq->value && is_array($data['options'] ?? null)) {
            $seen = [];

            foreach ($data['options'] as $index => $option) {
                $text = mb_strtolower(trim((string) ($option['body'] ?? '')));

                if ($text === '') {
                    continue;
                }

                if (in_array($text, $seen, true)) {
                    $validator->errors()->add("options.$index.body", 'Each option must be different from the others.');
                }

                $seen[] = $text;
            }
        }

        if ($type === QuestionType::Cq->value && is_array($data['parts'] ?? null) && count($data['parts']) > 0) {
            $sum = 0.0;

            foreach ($data['parts'] as $part) {
                if (! is_numeric($part['marks'] ?? null)) {
                    return; // the per-part rule already reports this
                }

                $sum += (float) $part['marks'];
            }

            if (is_numeric($data['marks'] ?? null) && abs($sum - (float) $data['marks']) > 0.001) {
                $validator->errors()->add(
                    'marks',
                    sprintf('Total marks must equal the sum of the part marks (%s).', rtrim(rtrim(number_format($sum, 2, '.', ''), '0'), '.')),
                );
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'education_category_id' => 'education category',
            'subject_id' => 'subject',
            'chapter_id' => 'chapter',
            'type' => 'question type',
            'body' => 'question text',
            'options' => 'options',
            'options.*.body' => 'option text',
            'correct_option' => 'correct answer',
            'parts.*.body' => 'part text',
            'parts.*.marks' => 'part marks',
            'negative_marks' => 'negative marks',
            'tags.*' => 'tag',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'subject_id.exists' => 'The selected subject does not belong to this education category.',
            'chapter_id.exists' => 'The selected chapter does not belong to this subject.',
            'correct_option.required' => 'Select the correct answer.',
            'correct_option.max' => 'The correct answer must be one of the listed options.',
            'options.min' => 'An MCQ needs at least :min options.',
            'options.required' => 'Add the answer options for this MCQ.',
            'negative_marks.lte' => 'Negative marks cannot be greater than the marks for the question.',
            'marks.gt' => 'Marks must be greater than zero.',
            'parts.*.marks.gt' => 'Each part needs marks greater than zero.',
        ];
    }

    /**
     * Converts a stored question into the same payload shape the wizard sends,
     * so a saved draft can be checked with the exact same rules.
     *
     * @return array<string, mixed>
     */
    public static function payloadFrom(Question $question): array
    {
        $question->loadMissing(['options', 'parts', 'tags', 'attachments']);

        $correct = $question->options->search(fn ($option) => $option->is_correct);

        return [
            'education_category_id' => $question->education_category_id,
            'subject_id' => $question->subject_id,
            'chapter_id' => $question->chapter_id,
            'type' => $question->type->value,
            'title' => $question->title,
            'body' => $question->body,
            'explanation' => $question->explanation,
            'difficulty' => $question->difficulty->value,
            'marks' => $question->marks,
            'negative_marks' => $question->negative_marks,
            'language' => $question->language,
            'source' => $question->source,
            'tags' => $question->tags->pluck('name')->all(),
            'options' => $question->options->map(fn ($o) => ['body' => $o->body])->all(),
            'correct_option' => $correct === false ? null : $correct,
            'parts' => $question->parts->map(fn ($p) => ['body' => $p->body, 'marks' => $p->marks])->all(),
            'attachment_ids' => $question->attachments->pluck('id')->all(),
        ];
    }
}
