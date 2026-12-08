<?php

namespace Tests\Feature\Questions;

use App\Enums\ContentStatus;
use App\Models\Chapter;
use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsQuestions;
use Tests\TestCase;

class QuestionWorkflowTest extends TestCase
{
    use BuildsQuestions, RefreshDatabase;

    public function test_a_teacher_can_submit_a_valid_question_for_review(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();

        // Straight from the wizard.
        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($chapter, ['action' => 'submit']))
            ->assertSessionHasNoErrors();

        $question = Question::firstOrFail();
        $this->assertSame(ContentStatus::Pending, $question->status);
        $this->assertNotNull($question->submitted_at);
        $this->assertDatabaseHas('question_activities', [
            'question_id' => $question->id, 'action' => 'submitted', 'user_id' => $teacher->id, 'to_status' => 'pending',
        ]);

        // From a previously saved draft.
        $draft = Question::factory()->by($teacher)->create();
        $this->actingAs($teacher)->post(route('questions.submit', $draft))->assertSessionHas('success');
        $this->assertSame(ContentStatus::Pending, $draft->refresh()->status);
    }

    public function test_an_incomplete_saved_draft_cannot_be_submitted(): void
    {
        $teacher = $this->teacher();
        $draft = Question::factory()->by($teacher)->create();
        $draft->options()->update(['is_correct' => false]);

        $this->actingAs($teacher)->post(route('questions.submit', $draft))->assertSessionHas('error');

        $this->assertSame(ContentStatus::Draft, $draft->refresh()->status);
    }

    public function test_a_pending_question_is_locked_for_its_author(): void
    {
        $teacher = $this->teacher();
        $question = Question::factory()->by($teacher)->pending()->create();
        $chapter = $question->chapter;

        $this->actingAs($teacher)->get(route('questions.edit', $question))->assertForbidden();
        $this->actingAs($teacher)->put(route('questions.update', $question), $this->mcqPayload($chapter))->assertForbidden();
        $this->actingAs($teacher)->post(route('questions.archive', $question))->assertForbidden();
    }

    public function test_admin_can_approve_a_pending_question(): void
    {
        $admin = $this->admin();
        $question = Question::factory()->pending()->create();

        $this->actingAs($admin)->post(route('questions.approve', $question))->assertSessionHas('success');

        $question->refresh();
        $this->assertSame(ContentStatus::Approved, $question->status);
        $this->assertSame($admin->id, $question->reviewed_by);
        $this->assertNotNull($question->reviewed_at);
        $this->assertDatabaseHas('question_activities', [
            'question_id' => $question->id, 'action' => 'approved', 'user_id' => $admin->id,
            'from_status' => 'pending', 'to_status' => 'approved',
        ]);
    }

    public function test_admin_can_reject_a_pending_question_with_feedback(): void
    {
        $admin = $this->admin();
        $question = Question::factory()->pending()->create();

        // Feedback is mandatory.
        $this->actingAs($admin)->post(route('questions.reject', $question), ['feedback' => ''])->assertSessionHasErrors('feedback');
        $this->assertSame(ContentStatus::Pending, $question->refresh()->status);

        $this->actingAs($admin)
            ->post(route('questions.reject', $question), ['feedback' => 'Option B and C mean the same thing.'])
            ->assertSessionHas('success');

        $question->refresh();
        $this->assertSame(ContentStatus::Rejected, $question->status);
        $this->assertSame('Option B and C mean the same thing.', $question->review_feedback);
        $this->assertSame($admin->id, $question->reviewed_by);
        $this->assertDatabaseHas('question_activities', [
            'question_id' => $question->id, 'action' => 'rejected', 'feedback' => 'Option B and C mean the same thing.',
        ]);
    }

    public function test_only_pending_questions_can_be_reviewed(): void
    {
        $admin = $this->admin();

        foreach ([Question::factory()->create(), Question::factory()->approved()->create(), Question::factory()->rejected()->create()] as $question) {
            $this->actingAs($admin)->post(route('questions.approve', $question))->assertForbidden();
            $this->actingAs($admin)->post(route('questions.reject', $question), ['feedback' => 'Not acceptable.'])->assertForbidden();
        }
    }

    public function test_a_teacher_cannot_approve_or_reject_submissions(): void
    {
        $teacher = $this->teacher();
        $own = Question::factory()->by($teacher)->pending()->create();

        $this->actingAs($teacher)->post(route('questions.approve', $own))->assertForbidden();
        $this->actingAs($teacher)->post(route('questions.reject', $own), ['feedback' => 'Self review.'])->assertForbidden();
        $this->actingAs($teacher)->get(route('submissions.index'))->assertForbidden();

        $this->assertSame(ContentStatus::Pending, $own->refresh()->status);
    }

    public function test_a_rejected_question_can_be_corrected_and_resubmitted(): void
    {
        $teacher = $this->teacher();
        $admin = $this->admin();
        $question = Question::factory()->by($teacher)->rejected()->create();

        $this->actingAs($teacher)->get(route('questions.edit', $question))->assertOk();

        $this->actingAs($teacher)
            ->put(route('questions.update', $question), $this->mcqPayload($question->chapter, [
                'action' => 'submit',
                'body' => '<p>Corrected question text?</p>',
            ]))
            ->assertSessionHasNoErrors();

        $question->refresh();
        $this->assertSame(ContentStatus::Pending, $question->status);
        $this->assertSame('Corrected question text?', $question->body_text);
        $this->assertDatabaseHas('question_activities', ['question_id' => $question->id, 'action' => 'resubmitted']);

        $this->actingAs($admin)->post(route('questions.approve', $question));
        $this->assertSame(ContentStatus::Approved, $question->refresh()->status);
        $this->assertNull($question->review_feedback);
    }

    public function test_a_teacher_editing_an_approved_question_sends_it_back_to_review(): void
    {
        $teacher = $this->teacher();
        $question = Question::factory()->by($teacher)->approved()->create();

        // Even when the teacher only asks to "save a draft".
        $this->actingAs($teacher)
            ->put(route('questions.update', $question), $this->mcqPayload($question->chapter, ['action' => 'draft']))
            ->assertSessionHasNoErrors();

        $this->assertSame(ContentStatus::Pending, $question->refresh()->status);
        $this->assertDatabaseHas('question_activities', ['question_id' => $question->id, 'action' => 'revised', 'from_status' => 'approved']);

        // And an approved question can never be saved in an incomplete state.
        $approved = Question::factory()->by($teacher)->approved()->create();
        $this->actingAs($teacher)
            ->put(route('questions.update', $approved), $this->mcqPayload($approved->chapter, ['action' => 'draft', 'correct_option' => null]))
            ->assertSessionHasErrors('correct_option');
        $this->assertSame(ContentStatus::Approved, $approved->refresh()->status);
    }

    public function test_an_admin_edit_keeps_an_approved_question_published_and_is_audited(): void
    {
        $admin = $this->admin();
        $question = Question::factory()->approved()->create();

        $this->actingAs($admin)
            ->put(route('questions.update', $question), $this->mcqPayload($question->chapter))
            ->assertSessionHasNoErrors();

        $this->assertSame(ContentStatus::Approved, $question->refresh()->status);
        $this->assertDatabaseHas('question_activities', ['question_id' => $question->id, 'action' => 'updated', 'user_id' => $admin->id]);
    }

    public function test_an_admin_submission_is_published_directly(): void
    {
        $admin = $this->admin();
        $chapter = Chapter::factory()->create();

        $this->actingAs($admin)->post(route('questions.store'), $this->cqPayload($chapter, ['action' => 'submit']));

        $question = Question::firstOrFail();
        $this->assertSame(ContentStatus::Approved, $question->status);
        $this->assertSame($admin->id, $question->reviewed_by);
    }

    public function test_questions_can_be_archived_and_restored(): void
    {
        $teacher = $this->teacher();
        $admin = $this->admin();
        $draft = Question::factory()->by($teacher)->create();
        $approved = Question::factory()->by($teacher)->approved()->create();

        $this->actingAs($teacher)->post(route('questions.archive', $draft))->assertSessionHas('success');
        $this->assertTrue($draft->refresh()->isArchived());
        $this->actingAs($teacher)->get(route('questions.edit', $draft))->assertForbidden();

        $this->actingAs($teacher)->post(route('questions.restore', $draft))->assertSessionHas('success');
        $this->assertFalse($draft->refresh()->isArchived());

        // Published questions can only be archived by an administrator.
        $this->actingAs($teacher)->post(route('questions.archive', $approved))->assertForbidden();
        $this->actingAs($admin)->post(route('questions.archive', $approved))->assertSessionHas('success');
        $this->assertTrue($approved->refresh()->isArchived());
    }

    public function test_bulk_actions_only_touch_questions_the_user_may_change(): void
    {
        $teacher = $this->teacher();
        $mine = Question::factory()->by($teacher)->count(2)->create();
        $someoneElses = Question::factory()->create();
        $published = Question::factory()->approved()->create();

        $this->actingAs($teacher)->post(route('questions.bulk'), [
            'action' => 'archive',
            'ids' => [...$mine->modelKeys(), $someoneElses->id, $published->id],
        ])->assertSessionHas('success');

        $this->assertSame(2, Question::whereNotNull('archived_at')->count());
        $this->assertFalse($someoneElses->refresh()->isArchived());
        $this->assertFalse($published->refresh()->isArchived());
    }
}
