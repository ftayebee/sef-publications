<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChapterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'name' => [
                'required', 'string', 'max:160',
                Rule::unique('chapters', 'name')
                    ->where('subject_id', $this->input('subject_id'))
                    ->ignore($this->route('chapter')),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'This subject already has a chapter with that name.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['subject_id' => 'subject'];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return ['sort_order' => (int) ($this->validated('sort_order') ?? 0)] + $this->validated();
    }
}
