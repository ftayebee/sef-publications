<?php

namespace Tests\Feature\Questions;

use App\Enums\ContentStatus;
use App\Models\Chapter;
use App\Models\Question;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsQuestions;
use Tests\TestCase;

class QuestionAuthoringTest extends TestCase
{
    use BuildsQuestions, RefreshDatabase;

    public function test_teacher_can_create_a_valid_mcq_draft(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();

        $response = $this->actingAs($teacher)->post(route('questions.store'), $this->mcqPayload($chapter));

        $question = Question::firstOrFail();
        $response->assertRedirect(route('questions.show', $question));

        $this->assertSame(ContentStatus::Draft, $question->status);
        $this->assertSame($teacher->id, $question->created_by);
        $this->assertSame('Q-000001', $question->code);
        $this->assertSame('What is the SI unit of force?', $question->body_text);
        $this->assertSame(0.25, $question->negative_marks);
        $this->assertCount(4, $question->options);
        $this->assertSame('Newton', $question->options->firstWhere('is_correct', true)->body);
        $this->assertSame(1, $question->options->where('is_correct', true)->count());
        $this->assertSame(['kinematics'], $question->tags->pluck('name')->all());
        $this->assertDatabaseHas('question_activities', ['question_id' => $question->id, 'action' => 'created']);
    }

    public function test_an_incomplete_mcq_can_be_saved_as_a_draft_but_not_submitted(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();
        $payload = $this->mcqPayload($chapter, [
            'body' => null,
            'options' => [['body' => 'Only one'], ['body' => null]],
            'correct_option' => null,
        ]);

        $this->actingAs($teacher)->post(route('questions.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, Question::count());

        $this->actingAs($teacher)
            ->post(route('questions.store'), ['action' => 'submit'] + $payload)
            ->assertSessionHasErrors(['body', 'options', 'correct_option']);
        $this->assertSame(1, Question::count());
    }

    public function test_mcq_validation_rejects_missing_options_or_an_invalid_correct_answer(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();

        // Too few options.
        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($chapter, [
                'action' => 'submit',
                'options' => [['body' => 'Joule'], ['body' => 'Newton']],
            ]))
            ->assertSessionHasErrors('options');

        // An empty option.
        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($chapter, [
                'action' => 'submit',
                'options' => [['body' => 'Joule'], ['body' => 'Newton'], ['body' => ''], ['body' => 'Pascal']],
            ]))
            ->assertSessionHasErrors('options.2.body');

        // Duplicate options.
        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($chapter, [
                'action' => 'submit',
                'options' => [['body' => 'Joule'], ['body' => 'Newton'], ['body' => ' newton '], ['body' => 'Pascal']],
            ]))
            ->assertSessionHasErrors('options.2.body');

        // Correct answer missing, and pointing outside the option list.
        foreach ([null, 4, -1, 'b'] as $invalid) {
            $this->actingAs($teacher)
                ->post(route('questions.store'), $this->mcqPayload($chapter, ['action' => 'submit', 'correct_option' => $invalid]))
                ->assertSessionHasErrors('correct_option');
        }

        // Out-of-range answers are refused even for drafts.
        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($chapter, ['correct_option' => 9]))
            ->assertSessionHasErrors('correct_option');

        // Negative marks may not be negative or exceed the marks.
        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($chapter, ['marks' => -1]))
            ->assertSessionHasErrors('marks');
        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($chapter, ['negative_marks' => 2]))
            ->assertSessionHasErrors('negative_marks');

        $this->assertSame(0, Question::count());
    }

    public function test_teacher_can_create_a_cq_with_structured_parts(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();

        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->cqPayload($chapter))
            ->assertSessionHasNoErrors();

        $question = Question::firstOrFail();

        $this->assertSame('cq', $question->type->value);
        $this->assertSame('Trolley on a smooth floor', $question->title);
        $this->assertCount(4, $question->parts);
        $this->assertSame([1.0, 2.0, 3.0, 4.0], $question->parts->pluck('marks')->all());
        $this->assertSame('Calculate the acceleration.', $question->parts[2]->body);
        $this->assertSame(10.0, $question->marks);
        $this->assertCount(0, $question->options);
        $this->assertNull($question->negative_marks);
    }

    public function test_cq_total_marks_must_match_the_sum_of_its_parts(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();

        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->cqPayload($chapter, ['marks' => 12]))
            ->assertSessionHasErrors(['marks' => 'Total marks must equal the sum of the part marks (10).']);

        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->cqPayload($chapter, [
                'parts' => [['body' => 'Define work.', 'marks' => -2], ['body' => 'Explain.', 'marks' => 2]],
                'marks' => 0,
            ]))
            ->assertSessionHasErrors('parts.0.marks');

        // A part with zero marks is acceptable in a draft but not in a submission.
        $zero = $this->cqPayload($chapter, [
            'parts' => [['body' => 'Define work.', 'marks' => 0], ['body' => 'Explain.', 'marks' => 2]],
            'marks' => 2,
        ]);
        $this->actingAs($teacher)->post(route('questions.store'), ['action' => 'submit'] + $zero)->assertSessionHasErrors('parts.0.marks');

        $this->assertSame(0, Question::count());

        // Fractional part marks add up correctly.
        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->cqPayload($chapter, [
                'parts' => [['body' => 'Define work.', 'marks' => 1.5], ['body' => 'Explain.', 'marks' => 2.5]],
                'marks' => 4,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(4.0, Question::firstOrFail()->marks);
    }

    public function test_a_question_cannot_be_assigned_to_an_unrelated_or_inactive_hierarchy(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();
        $otherChapter = Chapter::factory()->create();
        $otherSubject = Subject::factory()->create();

        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($chapter, ['chapter_id' => $otherChapter->id]))
            ->assertSessionHasErrors('chapter_id');

        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($chapter, ['subject_id' => $otherSubject->id]))
            ->assertSessionHasErrors('subject_id');

        $inactive = Chapter::factory()->create(['is_active' => false]);
        $this->actingAs($teacher)
            ->post(route('questions.store'), $this->mcqPayload($inactive))
            ->assertSessionHasErrors('chapter_id');

        $this->assertSame(0, Question::count());
    }

    public function test_a_teacher_can_save_and_edit_their_own_draft(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();

        $this->actingAs($teacher)->post(route('questions.store'), $this->mcqPayload($chapter));
        $question = Question::firstOrFail();
        $optionIds = $question->options->pluck('id')->all();

        $this->actingAs($teacher)->get(route('questions.edit', $question))->assertOk();

        $this->actingAs($teacher)
            ->put(route('questions.update', $question), $this->mcqPayload($chapter, [
                'body' => '<p>Which unit measures force?</p>',
                'options' => [['body' => 'Joule'], ['body' => 'Newton'], ['body' => 'Watt'], ['body' => 'Pascal'], ['body' => 'Tesla']],
                'correct_option' => 1,
                'tags' => ['units', 'force'],
            ]))
            ->assertRedirect(route('questions.show', $question));

        $question->refresh();

        $this->assertSame('Which unit measures force?', $question->body_text);
        $this->assertSame(ContentStatus::Draft, $question->status);
        $this->assertCount(5, $question->options);
        // Existing option rows are updated in place, not recreated.
        $this->assertSame($optionIds, $question->options->take(4)->pluck('id')->all());
        $this->assertEqualsCanonicalizing(['units', 'force'], $question->tags->pluck('name')->all());
    }

    public function test_switching_type_on_save_removes_the_fields_of_the_other_type(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();

        $this->actingAs($teacher)->post(route('questions.store'), $this->mcqPayload($chapter));
        $question = Question::firstOrFail();

        $this->actingAs($teacher)->put(route('questions.update', $question), $this->cqPayload($chapter))->assertSessionHasNoErrors();

        $question->refresh();
        $this->assertSame('cq', $question->type->value);
        $this->assertCount(0, $question->options);
        $this->assertCount(4, $question->parts);
    }

    public function test_rich_text_is_sanitized_before_it_is_stored(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();

        $this->actingAs($teacher)->post(route('questions.store'), $this->mcqPayload($chapter, [
            'body' => '<p onclick="steal()">Safe <strong>text</strong><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">link</a></p>',
        ]));

        $body = Question::firstOrFail()->body;

        $this->assertStringContainsString('<strong>text</strong>', $body);
        $this->assertStringNotContainsString('script', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('onerror', $body);
        $this->assertStringNotContainsString('<img', $body);
        $this->assertStringNotContainsString('javascript:', $body);
    }

    public function test_workflow_fields_cannot_be_set_through_the_question_form(): void
    {
        $teacher = $this->teacher();
        $admin = $this->admin();
        $chapter = Chapter::factory()->create();

        $this->actingAs($teacher)->post(route('questions.store'), $this->mcqPayload($chapter, [
            'status' => 'approved',
            'created_by' => $admin->id,
            'reviewed_by' => $admin->id,
            'code' => 'HACKED',
        ]));

        $question = Question::firstOrFail();

        $this->assertSame(ContentStatus::Draft, $question->status);
        $this->assertSame($teacher->id, $question->created_by);
        $this->assertNull($question->reviewed_by);
        $this->assertSame('Q-000001', $question->code);
    }

    public function test_a_question_can_be_duplicated_into_a_new_private_draft(): void
    {
        $author = $this->teacher();
        $other = $this->teacher();
        $question = Question::factory()->by($author)->approved()->create();

        $this->actingAs($other)->post(route('questions.duplicate', $question))->assertRedirect();

        $copy = Question::where('id', '!=', $question->id)->firstOrFail();

        $this->assertSame(ContentStatus::Draft, $copy->status);
        $this->assertSame($other->id, $copy->created_by);
        $this->assertNotSame($question->code, $copy->code);
        $this->assertSame($question->body, $copy->body);
        $this->assertSame(
            $question->options->map->only(['body', 'is_correct'])->all(),
            $copy->options->map->only(['body', 'is_correct'])->all(),
        );
    }
}
