<?php

namespace App\Http\Requests\Questions;

use App\Models\Question;
use App\Models\QuestionSet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveQuestionSetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isStaff();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['draft', 'submit'])],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'education_category_id' => ['bail', 'required', 'integer', Rule::exists('education_categories', 'id')],
            'subject_id' => [
                'bail', 'required', 'integer',
                Rule::exists('subjects', 'id')->where('education_category_id', $this->input('education_category_id')),
            ],
            'chapter_id' => [
                'bail', 'nullable', 'integer',
                Rule::exists('chapters', 'id')->where('subject_id', $this->input('subject_id')),
            ],
            'items' => [$this->wantsSubmit() ? 'required' : 'nullable', 'array', 'max:300'],
            'items.*.question_id' => ['required', 'integer', 'distinct'],
            'items.*.marks' => ['nullable', 'numeric', 'min:0', 'max:'.config('examcare.marks.max')],
        ];
    }

    /**
     * Submitted question ids are never trusted: each must be a published
     * question of this subject. A question that was already in the set may
     * stay in a draft even if it has since been unpublished, but a set cannot
     * be submitted while it contains one.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $ids = collect($this->input('items', []))->pluck('question_id')->map(fn ($id) => (int) $id);

                if ($ids->isEmpty()) {
                    return;
                }

                $set = $this->route('question_set');
                $alreadyInSet = $set instanceof QuestionSet ? $set->items()->pluck('question_id')->all() : [];

                $questions = Question::query()
                    ->whereIn('id', $ids)
                    ->get(['id', 'code', 'subject_id', 'status', 'archived_at'])
                    ->keyBy('id');

                foreach ($ids as $index => $id) {
                    $question = $questions->get($id);

                    if ($question === null || $question->subject_id !== (int) $this->input('subject_id')) {
                        $validator->errors()->add("items.$index.question_id", 'One of the selected questions does not belong to this subject.');

                        continue;
                    }

                    $published = $question->status->value === 'approved' && ! $question->isArchived();

                    if ($published) {
                        continue;
                    }

                    if ($this->wantsSubmit() || ! in_array($id, $alreadyInSet, true)) {
                        $validator->errors()->add("items.$index.question_id", "{$question->code} is not an approved question and cannot be used in this set.");
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one question before submitting the set.',
            'subject_id.exists' => 'The selected subject does not belong to this education category.',
            'chapter_id.exists' => 'The selected chapter does not belong to this subject.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'education_category_id' => 'education category',
            'subject_id' => 'subject',
            'chapter_id' => 'chapter',
            'items.*.marks' => 'marks',
        ];
    }

    public function wantsSubmit(): bool
    {
        return $this->input('action') === 'submit';
    }
}
