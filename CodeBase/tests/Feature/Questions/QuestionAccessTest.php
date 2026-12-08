<?php

namespace Tests\Feature\Questions;

use App\Models\Chapter;
use App\Models\Question;
use App\Models\Subject;
use App\Support\QuestionPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsQuestions;
use Tests\TestCase;

class QuestionAccessTest extends TestCase
{
    use BuildsQuestions, RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $question = Question::factory()->approved()->create();

        $this->get(route('questions.index'))->assertRedirect(route('login'));
        $this->get(route('questions.show', $question))->assertRedirect(route('login'));
        $this->post(route('questions.store'), [])->assertRedirect(route('login'));
    }

    public function test_a_teacher_cannot_view_or_edit_another_teachers_private_draft(): void
    {
        $author = $this->teacher();
        $other = $this->teacher();
        $draft = Question::factory()->by($author)->create();
        $payload = $this->mcqPayload($draft->chapter, ['body' => '<p>Hijacked?</p>']);

        $this->actingAs($other)->get(route('questions.show', $draft))->assertForbidden();
        $this->actingAs($other)->get(route('questions.edit', $draft))->assertForbidden();
        $this->actingAs($other)->put(route('questions.update', $draft), $payload)->assertForbidden();
        $this->actingAs($other)->post(route('questions.submit', $draft))->assertForbidden();
        $this->actingAs($other)->post(route('questions.archive', $draft))->assertForbidden();
        $this->actingAs($other)->post(route('questions.duplicate', $draft))->assertForbidden();

        $this->assertNotSame('Hijacked?', $draft->refresh()->body_text);

        // Pending and rejected work of others is private too.
        foreach ([Question::factory()->by($author)->pending()->create(), Question::factory()->by($author)->rejected()->create()] as $private) {
            $this->actingAs($other)->get(route('questions.show', $private))->assertForbidden();
        }
    }

    public function test_a_teacher_can_read_but_not_edit_another_teachers_approved_question(): void
    {
        $other = $this->teacher();
        $approved = Question::factory()->approved()->create();

        $this->actingAs($other)->get(route('questions.show', $approved))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('questions/Show')
                ->where('question.id', $approved->id)
                ->where('sees_history', false)
                ->where('activities', []));

        $this->actingAs($other)->get(route('questions.edit', $approved))->assertForbidden();
    }

    public function test_students_cannot_retrieve_questions_or_correct_answers(): void
    {
        $student = $this->student();
        $approved = Question::factory()->approved()->create();
        $draft = Question::factory()->create();

        $this->actingAs($student)->get(route('questions.index'))->assertForbidden();
        $this->actingAs($student)->get(route('questions.show', $approved))->assertForbidden();
        $this->actingAs($student)->get(route('questions.show', $draft))->assertForbidden();
        $this->actingAs($student)->get(route('questions.create'))->assertForbidden();
        $this->actingAs($student)->post(route('questions.store'), $this->mcqPayload($approved->chapter))->assertForbidden();
        $this->actingAs($student)->get(route('question-sets.eligible', ['subject_id' => $approved->subject_id]))->assertForbidden();

        $this->assertSame(2, Question::count());
    }

    public function test_the_student_representation_never_contains_answers_or_internal_guidance(): void
    {
        $mcq = Question::factory()->approved()->create(['explanation' => '<p>Because gamma.</p>', 'source' => 'Internal bank']);
        $cq = Question::factory()->cq()->approved()->create(['explanation' => '<p>Marking scheme.</p>']);

        foreach ([$mcq, $cq] as $question) {
            $json = json_encode(QuestionPresenter::student($question));

            $this->assertStringNotContainsString('is_correct', $json);
            $this->assertStringNotContainsString('explanation', $json);
            $this->assertStringNotContainsString('Because gamma', $json);
            $this->assertStringNotContainsString('Marking scheme', $json);
            $this->assertStringNotContainsString('Internal bank', $json);
            $this->assertStringNotContainsString('review_feedback', $json);
        }

        $this->assertCount(4, QuestionPresenter::student($mcq)['options']);
        $this->assertSame(['id', 'body'], array_keys(QuestionPresenter::student($mcq)['options'][0]));
    }

    public function test_the_question_list_only_contains_questions_the_user_may_see(): void
    {
        $teacher = $this->teacher();
        $own = Question::factory()->by($teacher)->create();
        $published = Question::factory()->approved()->create();
        Question::factory()->create();            // another teacher's draft
        Question::factory()->pending()->create(); // another teacher's submission
        Question::factory()->approved()->archived()->create();

        $this->actingAs($teacher)->get(route('questions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('questions/Index')
                ->has('questions.data', 2)
                ->where('questions.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === [$own->id, $published->id]));

        $this->actingAs($this->admin())->get(route('questions.index'))
            ->assertInertia(fn (Assert $page) => $page->has('questions.data', 4));
    }

    public function test_filters_return_the_correct_questions(): void
    {
        $admin = $this->admin();
        $teacher = $this->teacher();
        $physics = Chapter::factory()->create();
        $siblingChapter = Chapter::factory()->create(['subject_id' => $physics->subject_id]);
        $maths = Chapter::factory()->for(Subject::factory())->create();

        $a = Question::factory()->in($physics)->by($teacher)->approved()->create(['difficulty' => 'easy', 'body_text' => 'Velocity of a falling apple']);
        $b = Question::factory()->in($physics)->cq()->pending()->create(['difficulty' => 'hard', 'title' => 'Projectile motion']);
        $c = Question::factory()->in($siblingChapter)->rejected()->create();
        $d = Question::factory()->in($maths)->create(['difficulty' => 'hard']);
        $e = Question::factory()->in($maths)->archived()->create();
        $old = Question::factory()->in($maths)->create();
        Question::whereKey($old->id)->update(['updated_at' => now()->subDays(30)]);

        $ids = function (array $filters) use ($admin) {
            $rows = $this->actingAs($admin)->get(route('questions.index', $filters))->assertOk()->viewData('page')['props']['questions']['data'];

            return collect($rows)->pluck('id')->sort()->values()->all();
        };

        $this->assertSame([$a->id, $b->id, $c->id, $d->id, $old->id], $ids([]));
        $this->assertSame([$a->id], $ids(['q' => 'falling apple']));
        $this->assertSame([$b->id], $ids(['q' => 'Projectile']));
        $this->assertSame([$c->id], $ids(['q' => $c->code]));
        $this->assertSame([$a->id, $b->id, $c->id], $ids(['category_id' => $physics->subject->education_category_id]));
        $this->assertSame([$a->id, $b->id, $c->id], $ids(['subject_id' => $physics->subject_id]));
        $this->assertSame([$a->id, $b->id], $ids(['chapter_id' => $physics->id]));
        $this->assertSame([$b->id], $ids(['type' => 'cq']));
        $this->assertSame([$b->id, $d->id], $ids(['difficulty' => 'hard']));
        $this->assertSame([$b->id], $ids(['status' => 'pending']));
        $this->assertSame([$e->id], $ids(['status' => 'archived']));
        $this->assertSame([$a->id], $ids(['creator_id' => $teacher->id]));
        $this->assertSame([$b->id], $ids(['subject_id' => $physics->subject_id, 'difficulty' => 'hard']));
        $this->assertSame([$old->id], $ids(['date_to' => now()->subDays(10)->toDateString()]));
        $this->assertSame([$a->id, $b->id, $c->id, $d->id], $ids(['date_from' => now()->subDay()->toDateString()]));
    }

    public function test_the_creator_filter_is_ignored_for_teachers(): void
    {
        $teacher = $this->teacher();
        $other = $this->teacher();
        Question::factory()->by($other)->create();
        Question::factory()->by($teacher)->create();

        // A teacher asking for another teacher's questions still only gets visible ones.
        $this->actingAs($teacher)->get(route('questions.index', ['creator_id' => $other->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('questions.data', 1)
                ->where('questions.data.0.creator.id', $teacher->id));
    }

    public function test_the_question_list_is_paginated(): void
    {
        $admin = $this->admin();
        Question::factory()->count(18)->create();

        $this->actingAs($admin)->get(route('questions.index'))
            ->assertInertia(fn (Assert $page) => $page->has('questions.data', 15)->where('questions.total', 18)->where('questions.last_page', 2));

        $this->actingAs($admin)->get(route('questions.index', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('questions.data', 3));
    }
}
