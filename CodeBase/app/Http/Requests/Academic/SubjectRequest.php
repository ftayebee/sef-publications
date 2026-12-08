<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubjectRequest extends FormRequest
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
            'education_category_id' => ['required', 'integer', Rule::exists('education_categories', 'id')],
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('subjects', 'name')
                    ->where('education_category_id', $this->input('education_category_id'))
                    ->ignore($this->route('subject')),
            ],
            'code' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:500'],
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
            'name.unique' => 'This education category already has a subject with that name.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['education_category_id' => 'education category'];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return ['sort_order' => (int) ($this->validated('sort_order') ?? 0)] + $this->validated();
    }
}
