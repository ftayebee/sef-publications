<?php

/*
|--------------------------------------------------------------------------
| SEF Exam Care — question bank configuration
|--------------------------------------------------------------------------
|
| Business rules that are likely to change with exam patterns or curriculum
| updates live here rather than in validation code.
|
*/

return [

    'mcq' => [
        'min_options' => (int) env('EXAMCARE_MCQ_MIN_OPTIONS', 4),
        'max_options' => (int) env('EXAMCARE_MCQ_MAX_OPTIONS', 6),
        'default_marks' => 1,
    ],

    'cq' => [
        'max_parts' => (int) env('EXAMCARE_CQ_MAX_PARTS', 8),
        // Pre-filled part marks for a new creative question (a, b, c, d).
        'default_part_marks' => [1, 2, 3, 4],
    ],

    'marks' => [
        'max' => 1000,
    ],

    'languages' => [
        'bn' => 'Bangla',
        'en' => 'English',
    ],

    'default_language' => 'bn',

    'tags' => [
        'max_per_question' => 10,
        'max_length' => 40,
    ],

    'attachments' => [
        'disk' => env('EXAMCARE_ATTACHMENT_DISK', 'local'),
        'directory' => 'question-attachments',
        'max_per_question' => 6,
        // Question images are rendered inside the question itself.
        'image' => [
            'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
            'max_kb' => 2048,
        ],
        // Teacher reference material is internal and never shown to students.
        'reference' => [
            'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
            'max_kb' => 5120,
        ],
        // Uploads never attached to a saved question are pruned after this many hours.
        'orphan_ttl_hours' => 24,
    ],

    'pagination' => [
        'questions' => 15,
        'default' => 20,
    ],
];
