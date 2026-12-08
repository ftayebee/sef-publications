<?php

namespace Database\Seeders;

use App\Models\EducationCategory;
use Illuminate\Database\Seeder;

/**
 * Starter academic hierarchy. Safe to run repeatedly and safe for production:
 * it only adds missing rows and everything here stays editable in the admin UI.
 */
class AcademicSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Class 0–8',
            'Class 9–10 / SSC',
            'Class 11–12 / HSC',
            'Honors / BA',
            'MA',
            'Admission',
            'Job Exam',
        ];

        foreach ($categories as $order => $name) {
            EducationCategory::firstOrCreate(['name' => $name], ['sort_order' => $order + 1]);
        }

        $science = [
            'Physics' => ['Physical Quantities and Measurement', 'Kinematics', 'Dynamics', 'Work, Power and Energy'],
            'Chemistry' => ['Structure of Matter', 'Periodic Table', 'Chemical Bonding', 'Organic Chemistry'],
            'Mathematics' => ['Sets and Functions', 'Algebra', 'Trigonometry', 'Calculus'],
            'Biology' => ['Cell and Tissue', 'Cell Division', 'Genetics'],
            'English' => ['Grammar', 'Reading Comprehension', 'Composition'],
            'Bangla' => ['ব্যাকরণ', 'গদ্য', 'পদ্য'],
            'ICT' => ['Number Systems', 'Communication Systems and Networking', 'Programming'],
        ];

        foreach (['Class 9–10 / SSC', 'Class 11–12 / HSC'] as $categoryName) {
            $category = EducationCategory::where('name', $categoryName)->first();
            $subjectOrder = 0;

            foreach ($science as $subjectName => $chapters) {
                $subject = $category->subjects()->firstOrCreate(['name' => $subjectName], ['sort_order' => ++$subjectOrder]);

                foreach ($chapters as $chapterOrder => $chapterName) {
                    $subject->chapters()->firstOrCreate(['name' => $chapterName], ['sort_order' => $chapterOrder + 1]);
                }
            }
        }
    }
}
