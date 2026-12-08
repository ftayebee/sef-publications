<?php

namespace App\Support;

use App\Models\EducationCategory;

/**
 * Category -> subject -> chapter tree for dependent selectors.
 */
class Hierarchy
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function tree(): array
    {
        return EducationCategory::query()
            ->ordered()
            ->with(['subjects:id,education_category_id,name,is_active,sort_order', 'subjects.chapters:id,subject_id,name,is_active,sort_order'])
            ->get(['id', 'name', 'is_active', 'sort_order'])
            ->map(fn (EducationCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'is_active' => $category->is_active,
                'subjects' => $category->subjects->map(fn ($subject) => [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'is_active' => $subject->is_active,
                    'chapters' => $subject->chapters->map(fn ($chapter) => [
                        'id' => $chapter->id,
                        'name' => $chapter->name,
                        'is_active' => $chapter->is_active,
                    ])->all(),
                ])->all(),
            ])
            ->all();
    }
}
