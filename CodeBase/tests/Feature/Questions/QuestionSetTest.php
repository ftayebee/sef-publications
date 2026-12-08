<?php

namespace Tests\Feature\Questions;

use App\Enums\ContentStatus;
use App\Models\Chapter;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsQuestions;
use Tests\TestCase;

class QuestionSetTest extends TestCase
{
    use BuildsQuestions, RefreshDatabase;

    private Chapter $chapter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chapter = Chapter::factory()->create();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $items, array $overrides = []): array
    {
        return array_merge([
            'action' => 'draft',
            'title' => 'Physics model test 1',
            'description' => 'First term revision.',
            'education_category_id' => $this->chapter->subject->education_category_id,
            'subject_id' => $this->chapter->subject_id,
            'chapter_id' => null,
            'items' => $items,
        ], $overrides);
    }

    private function approvedQuestion(array $attributes = []): Question
    {
        return Question::factory()->in($this->chapter)->approved()->create($attributes);
    }

    public function test_a_teacher_can_create_a_set_and_the_ordering_persists(): void
    {
        $teacher = $this->teacher();
        [$a, $b, $c] = [$this->approvedQuestion(), $this->approvedQuestion(), $this->approvedQuestion(['marks' => 5])];

        $this->actingAs($teacher)->post(route('question-sets.store'), $this->payload([
            ['question_id' => $c->id, 'marks' => null],
            ['question_id' => $a->id, 'marks' => 2.5],
            ['question_id' => $b->id, 'marks' => null],
        ]))->assertSessionHasNoErrors();

        $set = QuestionSet::firstOrFail();

        $this->assertSame('QS-00001', $set->code);
        $this->assertSame(ContentStatus::Draft, $set->status);
        $this->assertSame($teacher->id, $set->created_by);
        $this->assertSame([$c->id, $a->id, $b->id], $set->items->pluck('question_id')->all());
        $this->assertSame([0, 1, 2], $set->items->pluck('position')->all());
        $this->assertSame(2.5, $set->items[1]->marks);
        $this->assertNull($set->items[0]->marks);

        // Reorder, drop one, add one.
        $d = $this->approvedQuestion();
        $keptItemId = $set->items->firstWhere('question_id', $a->id)->id;

        $this->actingAs($teacher)->put(route('question-sets.update', $set), $this->payload([
            ['question_id' => $a->id, 'marks' => 3],
            ['question_id' => $d->id, 'marks' => null],
            ['question_id' => $c->id, 'marks' => null],
        ]))->assertSessionHasNoErrors();

        $set->refresh();
        $this->assertSame([$a->id, $d->id, $c->id], $set->items->pluck('question_id')->all());
        $this->assertSame($keptItemId, $set->items[0]->id);
        $this->assertSame(3.0, $set->items[0]->marks);

        // The order and set-specific marks come back on the preview page.
        $this->actingAs($teacher)->get(route('question-sets.show', $set))
            ->assertInertia(fn (Assert $page) => $page
                ->component('question-sets/Show')
                ->where('set.items.0.question_id', $a->id)
                ->where('set.items.1.question_id', $d->id)
                ->where('set.items.2.question_id', $c->id)
                ->where('set.items_count', 3)
                ->where('set.total_marks', fn ($total) => (float) $total === 9.0));
    }

    public function test_only_published_questions_of_the_same_subject_can_be_added(): void
    {
        $teacher = $this->teacher();
        $otherSubject = Question::factory()->approved()->create();

        $rejected = [
            Question::factory()->in($this->chapter)->create(),                       // someone's private draft
            Question::factory()->in($this->chapter)->pending()->create(),
            Question::factory()->in($this->chapter)->rejected()->create(),
            Question::factory()->in($this->chapter)->approved()->archived()->create(),
            Question::factory()->in($this->chapter)->by($teacher)->create(),          // even the teacher's own draft
            $otherSubject,
        ];

        foreach ($rejected as $question) {
            $this->actingAs($teacher)
                ->post(route('question-sets.store'), $this->payload([['question_id' => $question->id, 'marks' => null]]))
                ->assertSessionHasErrors('items.0.question_id');
        }

        $this->actingAs($teacher)
            ->post(route('question-sets.store'), $this->payload([['question_id' => 999999, 'marks' => null]]))
            ->assertSessionHasErrors('items.0.question_id');

        $this->assertSame(0, QuestionSet::count());
    }

    public function test_the_eligible_question_feed_only_returns_published_questions(): void
    {
        $teacher = $this->teacher();
        $easy = $this->approvedQuestion(['difficulty' => 'easy']);
        $hardCq = Question::factory()->in($this->chapter)->cq()->approved()->create(['difficulty' => 'hard']);
        Question::factory()->in($this->chapter)->create();
        Question::factory()->in($this->chapter)->pending()->create();
        Question::factory()->in($this->chapter)->rejected()->create();
        Question::factory()->in($this->chapter)->approved()->archived()->create();
        Question::factory()->approved()->create(); // other subject

        $feed = fn (array $filters = []) => collect(
            $this->actingAs($teacher)
                ->getJson(route('question-sets.eligible', ['subject_id' => $this->chapter->subject_id] + $filters))
                ->assertOk()
                ->json('data')
        );

        $this->assertEqualsCanonicalizing([$easy->id, $hardCq->id], $feed()->pluck('id')->all());
        $this->assertSame([$hardCq->id], $feed(['type' => 'cq'])->pluck('id')->all());
        $this->assertSame([$easy->id], $feed(['difficulty' => 'easy'])->pluck('id')->all());

        // The feed is a list view: it never carries options or answers.
        $this->assertArrayNotHasKey('options', $feed()->first());
        $this->assertArrayNotHasKey('explanation', $feed()->first());
    }

    public function test_a_set_must_contain_questions_before_it_can_be_submitted(): void
    {
        $teacher = $this->teacher();

        $this->actingAs($teacher)
            ->post(route('question-sets.store'), $this->payload([], ['action' => 'submit']))
            ->assertSessionHasErrors('items');

        $this->actingAs($teacher)->post(route('question-sets.store'), $this->payload([]))->assertSessionHasNoErrors();
        $set = QuestionSet::firstOrFail();

        $this->actingAs($teacher)->post(route('question-sets.submit', $set))->assertSessionHas('error');
        $this->assertSame(ContentStatus::Draft, $set->refresh()->status);
    }

    public function test_a_set_goes_through_review(): void
    {
        $teacher = $this->teacher();
        $admin = $this->admin();
        $question = $this->approvedQuestion();

        $this->actingAs($teacher)->post(route('question-sets.store'), $this->payload([['question_id' => $question->id, 'marks' => null]], ['action' => 'submit']));
        $set = QuestionSet::firstOrFail();
        $this->assertSame(ContentStatus::Pending, $set->status);

        // Locked for the author while pending; teachers cannot review.
        $this->actingAs($teacher)->get(route('question-sets.edit', $set))->assertForbidden();
        $this->actingAs($teacher)->post(route('question-sets.approve', $set))->assertForbidden();

        $this->actingAs($admin)->post(route('question-sets.reject', $set), ['feedback' => ''])->assertSessionHasErrors('feedback');
        $this->actingAs($admin)->post(route('question-sets.reject', $set), ['feedback' => 'Needs more hard questions.'])->assertSessionHas('success');
        $this->assertSame(ContentStatus::Rejected, $set->refresh()->status);
        $this->assertSame('Needs more hard questions.', $set->review_feedback);

        $this->actingAs($teacher)->post(route('question-sets.submit', $set))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('question-sets.approve', $set))->assertSessionHas('success');

        $set->refresh();
        $this->assertSame(ContentStatus::Approved, $set->status);
        $this->assertSame($admin->id, $set->reviewed_by);
    }

    public function test_a_set_with_an_unpublished_question_cannot_be_submitted(): void
    {
        $teacher = $this->teacher();
        $question = $this->approvedQuestion();

        $this->actingAs($teacher)->post(route('question-sets.store'), $this->payload([['question_id' => $question->id, 'marks' => null]]));
        $set = QuestionSet::firstOrFail();

        $question->forceFill(['status' => ContentStatus::Pending])->save();

        // Still allowed to stay in the draft...
        $this->actingAs($teacher)
            ->put(route('question-sets.update', $set), $this->payload([['question_id' => $question->id, 'marks' => null]]))
            ->assertSessionHasNoErrors();

        // ...but not to be submitted, through either path.
        $this->actingAs($teacher)
            ->put(route('question-sets.update', $set), $this->payload([['question_id' => $question->id, 'marks' => null]], ['action' => 'submit']))
            ->assertSessionHasErrors('items.0.question_id');
        $this->actingAs($teacher)->post(route('question-sets.submit', $set))->assertSessionHas('error');

        $this->assertSame(ContentStatus::Draft, $set->refresh()->status);
    }

    public function test_private_sets_are_not_visible_to_other_teachers_or_students(): void
    {
        $author = $this->teacher();
        $other = $this->teacher();
        $draft = QuestionSet::factory()->create(['created_by' => $author->id]);
        $approved = QuestionSet::factory()->create(['status' => ContentStatus::Approved]);

        $this->actingAs($other)->get(route('question-sets.show', $draft))->assertForbidden();
        $this->actingAs($other)->get(route('question-sets.edit', $draft))->assertForbidden();
        $this->actingAs($other)->delete(route('question-sets.destroy', $draft))->assertForbidden();
        $this->actingAs($other)->get(route('question-sets.show', $approved))->assertOk();
        $this->actingAs($other)->get(route('question-sets.edit', $approved))->assertForbidden();

        $this->actingAs($other)->get(route('question-sets.index'))
            ->assertInertia(fn (Assert $page) => $page->has('sets.data', 1)->where('sets.data.0.id', $approved->id));

        $student = User::factory()->create();
        $this->actingAs($student)->get(route('question-sets.index'))->assertForbidden();
        $this->actingAs($student)->get(route('question-sets.show', $approved))->assertForbidden();

        $this->actingAs($author)->delete(route('question-sets.destroy', $draft))->assertRedirect(route('question-sets.index'));
        $this->assertSoftDeleted($draft);
    }
}
