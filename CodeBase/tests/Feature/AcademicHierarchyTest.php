<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\EducationCategory;
use App\Models\Question;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsQuestions;
use Tests\TestCase;

class AcademicHierarchyTest extends TestCase
{
    use BuildsQuestions, RefreshDatabase;

    public function test_admin_can_manage_categories_subjects_and_chapters(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('categories.store'), ['name' => 'Class 9–10 / SSC', 'description' => 'Secondary', 'sort_order' => 2, 'is_active' => true])
            ->assertSessionHasNoErrors();
        $category = EducationCategory::firstOrFail();
        $this->assertSame('class-9-10-ssc', $category->slug);

        $this->post(route('subjects.store'), ['education_category_id' => $category->id, 'name' => 'Physics', 'code' => 'PHY', 'is_active' => true])
            ->assertSessionHasNoErrors();
        $subject = Subject::firstOrFail();

        $this->post(route('chapters.store'), ['subject_id' => $subject->id, 'name' => 'Kinematics', 'is_active' => true])
            ->assertSessionHasNoErrors();
        $chapter = Chapter::firstOrFail();

        $this->put(route('categories.update', $category), ['name' => 'SSC', 'is_active' => false])->assertSessionHasNoErrors();
        $this->put(route('subjects.update', $subject), ['education_category_id' => $category->id, 'name' => 'Physics I', 'is_active' => true])->assertSessionHasNoErrors();
        $this->put(route('chapters.update', $chapter), ['subject_id' => $subject->id, 'name' => 'Motion', 'is_active' => false])->assertSessionHasNoErrors();

        $this->assertFalse($category->refresh()->is_active);
        $this->assertSame('SSC', $category->name);
        $this->assertSame('Physics I', $subject->refresh()->name);
        $this->assertSame('Motion', $chapter->refresh()->name);
        $this->assertFalse($chapter->is_active);
    }

    public function test_names_are_validated_and_unique_within_their_parent(): void
    {
        $this->actingAs($this->admin());
        $category = EducationCategory::factory()->create(['name' => 'HSC']);
        $subject = Subject::factory()->create(['education_category_id' => $category->id, 'name' => 'Physics']);
        Chapter::factory()->create(['subject_id' => $subject->id, 'name' => 'Vectors']);

        $this->post(route('categories.store'), ['name' => '', 'is_active' => true])->assertSessionHasErrors('name');
        $this->post(route('categories.store'), ['name' => 'HSC', 'is_active' => true])->assertSessionHasErrors('name');
        $this->post(route('subjects.store'), ['education_category_id' => $category->id, 'name' => 'Physics', 'is_active' => true])->assertSessionHasErrors('name');
        $this->post(route('subjects.store'), ['education_category_id' => 9999, 'name' => 'Biology', 'is_active' => true])->assertSessionHasErrors('education_category_id');
        $this->post(route('chapters.store'), ['subject_id' => $subject->id, 'name' => 'Vectors', 'is_active' => true])->assertSessionHasErrors('name');

        // The same name is fine under a different parent.
        $other = EducationCategory::factory()->create();
        $this->post(route('subjects.store'), ['education_category_id' => $other->id, 'name' => 'Physics', 'is_active' => true])->assertSessionHasNoErrors();
    }

    public function test_referenced_academic_content_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin());
        $question = Question::factory()->create();
        $chapter = $question->chapter;
        $subject = $chapter->subject;
        $category = $subject->category;

        $this->delete(route('chapters.destroy', $chapter))->assertSessionHas('error');
        $this->delete(route('subjects.destroy', $subject))->assertSessionHas('error');
        $this->delete(route('categories.destroy', $category))->assertSessionHas('error');

        $this->assertModelExists($chapter);
        $this->assertModelExists($subject);
        $this->assertModelExists($category);
        $this->assertSame($chapter->id, $question->refresh()->chapter_id);

        // A question keeps blocking deletion even after it has been archived.
        $question->forceFill(['archived_at' => now()])->save();
        $this->delete(route('chapters.destroy', $chapter))->assertSessionHas('error');

        // Unreferenced content can be removed, bottom-up.
        $emptyChapter = Chapter::factory()->create();
        $emptySubject = $emptyChapter->subject;
        $this->delete(route('subjects.destroy', $emptySubject))->assertSessionHas('error'); // still has a chapter
        $this->delete(route('chapters.destroy', $emptyChapter))->assertSessionHas('success');
        $this->delete(route('subjects.destroy', $emptySubject))->assertSessionHas('success');
        $this->assertModelMissing($emptyChapter);
        $this->assertModelMissing($emptySubject);
    }

    public function test_a_subject_or_chapter_with_questions_cannot_be_moved(): void
    {
        $this->actingAs($this->admin());
        $question = Question::factory()->create();
        $chapter = $question->chapter;
        $subject = $chapter->subject;

        $this->put(route('subjects.update', $subject), [
            'education_category_id' => EducationCategory::factory()->create()->id, 'name' => $subject->name, 'is_active' => true,
        ])->assertSessionHasErrors('education_category_id');

        $this->put(route('chapters.update', $chapter), [
            'subject_id' => Subject::factory()->create()->id, 'name' => $chapter->name, 'is_active' => true,
        ])->assertSessionHasErrors('subject_id');

        $this->assertSame($subject->id, $chapter->refresh()->subject_id);
    }

    public function test_listing_pages_search_and_filter(): void
    {
        $this->actingAs($this->admin());
        $category = EducationCategory::factory()->create(['name' => 'Admission']);
        $physics = Subject::factory()->create(['education_category_id' => $category->id, 'name' => 'Physics']);
        Subject::factory()->create(['name' => 'Botany', 'is_active' => false]);
        Chapter::factory()->create(['subject_id' => $physics->id, 'name' => 'Optics']);
        Chapter::factory()->create(['name' => 'Genetics']);

        $this->get(route('categories.index', ['q' => 'Admis']))
            ->assertInertia(fn (Assert $page) => $page->component('academic/Categories')->has('categories.data', 1)->where('categories.data.0.subjects_count', 1));

        $this->get(route('subjects.index', ['category_id' => $category->id]))
            ->assertInertia(fn (Assert $page) => $page->has('subjects.data', 1)->where('subjects.data.0.name', 'Physics')->where('subjects.data.0.chapters_count', 1));

        $this->get(route('subjects.index', ['status' => 'inactive']))
            ->assertInertia(fn (Assert $page) => $page->has('subjects.data', 1)->where('subjects.data.0.name', 'Botany'));

        $this->get(route('chapters.index', ['subject_id' => $physics->id]))
            ->assertInertia(fn (Assert $page) => $page->component('academic/Chapters')->has('chapters.data', 1)->where('chapters.data.0.name', 'Optics'));

        $this->get(route('chapters.index', ['q' => 'Gene']))
            ->assertInertia(fn (Assert $page) => $page->has('chapters.data', 1));
    }

    public function test_inactive_content_is_kept_for_existing_questions(): void
    {
        $teacher = $this->teacher();
        $question = Question::factory()->by($teacher)->create();
        $question->chapter->update(['is_active' => false]);

        // The author can still edit a question whose chapter was deactivated afterwards.
        $this->actingAs($teacher)
            ->put(route('questions.update', $question), $this->mcqPayload($question->chapter))
            ->assertSessionHasNoErrors();
    }
}
