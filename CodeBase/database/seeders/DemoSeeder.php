<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Chapter;
use App\Models\Question;
use App\Models\User;
use App\Services\QuestionService;
use App\Services\QuestionSetService;
use App\Services\QuestionWorkflow;
use Illuminate\Database\Seeder;

/**
 * Development-only accounts and sample questions.
 *
 * Never run in production: DatabaseSeeder only calls this in the local and
 * testing environments. The password comes from SEED_USER_PASSWORD.
 */
class DemoSeeder extends Seeder
{
    public function run(QuestionService $questions, QuestionWorkflow $workflow, QuestionSetService $sets): void
    {
        $password = env('SEED_USER_PASSWORD', 'password');

        $admin = $this->user('SEF Admin', 'admin@sefexamcare.test', UserRole::Admin, $password);
        $teacher = $this->user('Nusrat Jahan', 'teacher@sefexamcare.test', UserRole::Teacher, $password);
        $second = $this->user('Tanvir Ahmed', 'teacher2@sefexamcare.test', UserRole::Teacher, $password);
        $this->user('Rafiq Hasan', 'student@sefexamcare.test', UserRole::Student, $password);
        $this->user('Farhana Akter', 'inactive@sefexamcare.test', UserRole::Teacher, $password, active: false);

        if (Question::exists()) {
            return;
        }

        $chapter = fn (string $subject, string $name) => Chapter::query()
            ->where('name', $name)
            ->whereHas('subject', fn ($s) => $s->where('name', $subject)->whereHas('category', fn ($c) => $c->where('name', 'Class 9–10 / SSC')))
            ->with('subject')
            ->firstOrFail();

        $base = function (Chapter $chapter, string $type, array $extra) {
            return $extra + [
                'education_category_id' => $chapter->subject->education_category_id,
                'subject_id' => $chapter->subject_id,
                'chapter_id' => $chapter->id,
                'type' => $type,
                'difficulty' => 'medium',
                'language' => 'en',
                'tags' => [],
                'attachment_ids' => [],
            ];
        };

        $kinematics = $chapter('Physics', 'Kinematics');
        $dynamics = $chapter('Physics', 'Dynamics');
        $algebra = $chapter('Mathematics', 'Algebra');
        $organic = $chapter('Chemistry', 'Organic Chemistry');
        $grammar = $chapter('Bangla', 'ব্যাকরণ');

        // Approved MCQ (teacher submitted, admin approved).
        $q1 = $questions->save($teacher, null, $base($kinematics, 'mcq', [
            'body' => '<p>A car starts from rest and accelerates uniformly at $2\,\text{m/s}^2$. What is its velocity after 5 seconds?</p>',
            'options' => [['body' => '5 m/s'], ['body' => '10 m/s'], ['body' => '15 m/s'], ['body' => '20 m/s']],
            'correct_option' => 1,
            'explanation' => '<p>Using $v = u + at$ with $u = 0$: $v = 2 \times 5 = 10\,\text{m/s}$.</p>',
            'marks' => 1,
            'negative_marks' => 0.25,
            'difficulty' => 'easy',
            'tags' => ['equations of motion', 'board 2023'],
            'source' => 'Dhaka Board 2023',
        ]), submit: true);
        $workflow->approve($q1, $admin);

        // Approved MCQ published directly by the admin.
        $q2 = $questions->save($admin, null, $base($algebra, 'mcq', [
            'body' => '<p>If $x + \dfrac{1}{x} = 3$, what is the value of $x^2 + \dfrac{1}{x^2}$?</p>',
            'options' => [['body' => '5'], ['body' => '7'], ['body' => '9'], ['body' => '11']],
            'correct_option' => 1,
            'explanation' => '<p>$x^2 + \dfrac{1}{x^2} = \left(x + \dfrac{1}{x}\right)^2 - 2 = 9 - 2 = 7$.</p>',
            'marks' => 1,
            'tags' => ['identities'],
        ]), submit: true);

        // Approved CQ.
        $q3 = $questions->save($second, null, $base($dynamics, 'cq', [
            'title' => 'Force on a trolley',
            'body' => '<p>A trolley of mass 20 kg rests on a smooth horizontal floor. A constant horizontal force of 50 N is applied to it for 4 seconds.</p>',
            'parts' => [
                ['body' => 'What is inertia?', 'marks' => 1],
                ['body' => 'Explain why a passenger leans forward when a moving bus stops suddenly.', 'marks' => 2],
                ['body' => 'Calculate the acceleration of the trolley.', 'marks' => 3],
                ['body' => 'Determine whether the trolley travels more than 15 m in the given time. Justify your answer mathematically.', 'marks' => 4],
            ],
            'explanation' => '<p>(c) $a = F/m = 2.5\,\text{m/s}^2$. (d) $s = \tfrac{1}{2}at^2 = 20\,\text{m}$, which is more than 15 m.</p>',
            'marks' => 10,
            'tags' => ['newton laws'],
        ]), submit: true);
        $workflow->approve($q3, $admin);

        // Pending review.
        $questions->save($teacher, null, $base($organic, 'mcq', [
            'body' => '<p>Which of the following is the general formula of alkanes?</p>',
            'options' => [['body' => '$C_nH_{2n}$'], ['body' => '$C_nH_{2n+2}$'], ['body' => '$C_nH_{2n-2}$'], ['body' => '$C_nH_{2n+1}OH$']],
            'correct_option' => 1,
            'marks' => 1,
            'difficulty' => 'easy',
            'tags' => ['hydrocarbons'],
        ]), submit: true);

        $questions->save($second, null, $base($grammar, 'mcq', [
            'body' => '<p>‘পরীক্ষা’ শব্দের সঠিক সন্ধি বিচ্ছেদ কোনটি?</p>',
            'options' => [['body' => 'পরি + ঈক্ষা'], ['body' => 'পরী + ক্ষা'], ['body' => 'পরি + ইক্ষা'], ['body' => 'পর + ঈক্ষা']],
            'correct_option' => 0,
            'marks' => 1,
            'language' => 'bn',
            'tags' => ['সন্ধি'],
        ]), submit: true);

        // Rejected with feedback.
        $q6 = $questions->save($teacher, null, $base($kinematics, 'mcq', [
            'body' => '<p>What is the SI unit of acceleration?</p>',
            'options' => [['body' => 'm/s'], ['body' => 'm/s²'], ['body' => 'N'], ['body' => 'kg m/s']],
            'correct_option' => 0,
            'marks' => 1,
            'difficulty' => 'easy',
        ]), submit: true);
        $workflow->reject($q6, $admin, 'The marked answer is wrong: the SI unit of acceleration is m/s², not m/s. Please correct the answer key and resubmit.');

        // Private draft (incomplete on purpose).
        $questions->save($teacher, null, $base($dynamics, 'cq', [
            'title' => 'Momentum of colliding spheres',
            'body' => '<p>Two spheres of mass 2 kg and 3 kg move towards each other on a frictionless surface.</p>',
            'parts' => [
                ['body' => 'Define momentum.', 'marks' => 1],
                ['body' => '', 'marks' => 2],
            ],
            'marks' => 3,
            'difficulty' => 'hard',
        ]), submit: false);

        // A larger approved pool so question sets have something to pick from.
        $mcq = fn (Chapter $chapter, string $body, array $options, int $correct, string $difficulty = 'medium', array $tags = []) => $questions->save($admin, null, $base($chapter, 'mcq', [
            'body' => '<p>'.$body.'</p>',
            'options' => array_map(fn ($option) => ['body' => $option], $options),
            'correct_option' => $correct,
            'marks' => 1,
            'difficulty' => $difficulty,
            'tags' => $tags,
        ]), submit: true);

        $measurement = $chapter('Physics', 'Physical Quantities and Measurement');
        $energy = $chapter('Physics', 'Work, Power and Energy');
        $trigonometry = $chapter('Mathematics', 'Trigonometry');
        $setTheory = $chapter('Mathematics', 'Sets and Functions');
        $periodic = $chapter('Chemistry', 'Periodic Table');
        $bonding = $chapter('Chemistry', 'Chemical Bonding');
        $english = $chapter('English', 'Grammar');

        $physics = [
            $q1,
            $mcq($kinematics, 'A body moves 100 m in 20 s with uniform velocity. What is its velocity?', ['2 m/s', '5 m/s', '20 m/s', '2000 m/s'], 1, 'easy', ['velocity']),
            $mcq($kinematics, 'The slope of a velocity–time graph gives the', ['displacement', 'speed', 'acceleration', 'distance'], 2, 'medium', ['graphs']),
            $mcq($dynamics, 'Which law of Newton defines force?', ['First law', 'Second law', 'Third law', 'Law of gravitation'], 0, 'medium', ['newton laws']),
            $mcq($dynamics, 'A force of 10 N acts on a 2 kg mass. What is its acceleration?', ['$0.2\,\text{m/s}^2$', '$5\,\text{m/s}^2$', '$12\,\text{m/s}^2$', '$20\,\text{m/s}^2$'], 1, 'easy', ['newton laws']),
            $mcq($measurement, 'Which of the following is a fundamental quantity?', ['Velocity', 'Force', 'Mass', 'Energy'], 2, 'easy'),
            $mcq($measurement, 'How many fundamental SI units are there?', ['5', '6', '7', '8'], 2, 'easy'),
            $mcq($energy, 'The SI unit of power is', ['Joule', 'Watt', 'Newton', 'Pascal'], 1, 'easy'),
            $mcq($energy, 'A 2 kg body moves at 3 m/s. What is its kinetic energy?', ['3 J', '6 J', '9 J', '18 J'], 2, 'medium', ['kinetic energy']),
            $mcq($energy, 'Lifting a 10 kg box 2 m vertically ($g = 9.8\,\text{m/s}^2$) does how much work?', ['19.6 J', '98 J', '196 J', '200 J'], 2, 'hard'),
            $q3,
        ];

        $maths = [
            $q2,
            $mcq($algebra, 'Factorise $a^2 - b^2$.', ['$(a-b)^2$', '$(a+b)(a-b)$', '$(a+b)^2$', '$a(a-b)$'], 1, 'easy', ['identities']),
            $mcq($algebra, 'If $2x - 3 = 7$, then $x$ is', ['2', '4', '5', '10'], 2, 'easy'),
            $mcq($trigonometry, 'What is the value of $\sin 30^\circ$?', ['$0$', '$\tfrac{1}{2}$', '$\tfrac{\sqrt{3}}{2}$', '$1$'], 1, 'easy'),
            $mcq($trigonometry, '$\sin^2\theta + \cos^2\theta$ equals', ['0', '1', '2', '$\tan\theta$'], 1, 'easy', ['identities']),
            $mcq($trigonometry, 'If $\tan\theta = 1$ and $0^\circ < \theta < 90^\circ$, then $\theta$ is', ['$30^\circ$', '$45^\circ$', '$60^\circ$', '$90^\circ$'], 1, 'medium'),
            $mcq($setTheory, 'How many subsets does a set with 3 elements have?', ['3', '6', '8', '9'], 2, 'medium', ['sets']),
            $mcq($setTheory, 'If $A = \{1, 2\}$ and $B = \{2, 3\}$, then $A \cap B$ is', ['$\{1\}$', '$\{2\}$', '$\{1,2,3\}$', '$\varnothing$'], 1, 'easy', ['sets']),
        ];

        $chemistry = [
            $mcq($periodic, 'Which element has atomic number 11?', ['Magnesium', 'Sodium', 'Neon', 'Aluminium'], 1, 'easy'),
            $mcq($periodic, 'Noble gases belong to group', ['1', '2', '17', '18'], 3, 'easy'),
            $mcq($bonding, 'The bond in a sodium chloride crystal is', ['covalent', 'ionic', 'metallic', 'hydrogen'], 1, 'easy', ['bonding']),
            $mcq($bonding, 'How many covalent bonds does a nitrogen molecule ($N_2$) contain?', ['1', '2', '3', '4'], 2, 'medium', ['bonding']),
            $mcq($organic, 'The functional group of alcohols is', ['$-COOH$', '$-OH$', '$-CHO$', '$-NH_2$'], 1, 'medium', ['functional groups']),
        ];

        $mcq($english, 'Choose the correct form: She ___ to school every day.', ['go', 'goes', 'going', 'gone'], 1, 'easy', ['tense']);
        $mcq($english, 'Which word is an adverb?', ['quick', 'quickly', 'quickness', 'quicken'], 1, 'easy', ['parts of speech']);

        // Archived: approved once, now hidden from new sets.
        $workflow->archive($mcq($kinematics, 'Which quantity is a vector?', ['Speed', 'Distance', 'Displacement', 'Time'], 2, 'easy'), $admin);

        // Question sets in every review state.
        $items = fn (array $list, ?float $marks = null) => array_map(fn (Question $q) => ['question_id' => $q->id, 'marks' => $marks], $list);
        $setData = fn (array $list, string $title, string $description, ?Chapter $within = null) => [
            'title' => $title,
            'description' => $description,
            'education_category_id' => $list[0]->education_category_id,
            'subject_id' => $list[0]->subject_id,
            'chapter_id' => $within?->id,
            'items' => $items($list),
        ];

        $sets->save($admin, null, $setData($physics, 'SSC Physics Model Test 1', 'Full-syllabus practice covering motion, force, measurement and energy.'), submit: true);
        $sets->save($admin, null, $setData($maths, 'SSC Mathematics Quick Quiz', 'Short mixed quiz on algebra, sets and trigonometry.'), submit: true);

        $sets->save($teacher, null, $setData(array_slice($physics, 0, 3), 'Kinematics Chapter Test', 'Ten-minute check on equations of motion.', $kinematics), submit: true);

        $rejected = $sets->save($second, null, $setData($chemistry, 'Chemistry Revision Set', 'Periodic table, bonding and organic basics.'), submit: true);
        $sets->reject($rejected, $admin, 'Please add at least one creative question before resubmitting, and balance the difficulty levels.');

        $sets->save($teacher, null, $setData(array_slice($maths, 3, 3), 'Trigonometry Warm-up (draft)', 'Still being put together.', $trigonometry), submit: false);
    }

    private function user(string $name, string $email, UserRole $role, string $password, bool $active = true): User
    {
        $user = User::firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->fill(['name' => $name, 'password' => $password]);
            $user->email_verified_at = now();
        }

        $user->role = $role;
        $user->is_active = $active;
        $user->save();

        return $user;
    }
}
