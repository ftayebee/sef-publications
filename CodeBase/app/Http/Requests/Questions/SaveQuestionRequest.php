<?php

namespace App\Http\Requests\Questions;

use App\Enums\ContentStatus;
use App\Models\Question;
use App\Support\QuestionRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates the question wizard payload for both create and update.
 *
 * Record-level authorization (may this user edit this question?) is done by
 * the controller through QuestionPolicy.
 */
class SaveQuestionRequest extends FormRequest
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
        return ['action' => ['required', Rule::in(['draft', 'submit'])]]
            + QuestionRules::rules($this->all(), $this->mustBeComplete(), $this->question());
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => QuestionRules::after($validator, $this->all(), $this->mustBeComplete()),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return QuestionRules::messages();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return QuestionRules::attributes();
    }

    public function wantsSubmit(): bool
    {
        return $this->input('action') === 'submit';
    }

    /**
     * Full validation applies when submitting, and whenever the question is
     * already pending or approved - those must never become incomplete.
     */
    public function mustBeComplete(): bool
    {
        $existing = $this->question();

        return $this->wantsSubmit()
            || ($existing !== null && in_array($existing->status, [ContentStatus::Pending, ContentStatus::Approved], true));
    }

    private function question(): ?Question
    {
        $question = $this->route('question');

        return $question instanceof Question ? $question : null;
    }
}
