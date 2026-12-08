<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Chapter;
use App\Models\EducationCategory;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsQuestions;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use BuildsQuestions, RefreshDatabase;

    public function test_admin_can_access_the_admin_dashboard_with_real_statistics(): void
    {
        $admin = $this->admin();
        $chapter = Chapter::factory()->create();
        Question::factory()->in($chapter)->count(2)->create();
        Question::factory()->in($chapter)->cq()->pending()->create();
        Question::factory()->in($chapter)->approved()->create();
        Question::factory()->in($chapter)->approved()->archived()->create(); // archived questions are not counted

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('role', 'admin')
                ->where('stats.total', 4)
                ->where('stats.mcq', 3)
                ->where('stats.cq', 1)
                ->where('stats.draft', 2)
                ->where('stats.pending', 1)
                ->where('stats.approved', 1)
                ->where('stats.subjects', 1)
                ->where('stats.chapters', 1)
                ->has('pendingSubmissions', 1)
                ->has('recentQuestions', 4));
    }

    public function test_the_dashboard_shows_zeroes_when_the_database_is_empty(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.total', 0)
                ->where('stats.pending', 0)
                ->has('recentQuestions', 0)
                ->has('activity', 0));
    }

    public function test_the_teacher_dashboard_only_counts_their_own_questions(): void
    {
        $teacher = $this->teacher();
        Question::factory()->by($teacher)->create();
        Question::factory()->by($teacher)->rejected()->create();
        Question::factory()->count(3)->approved()->create();

        $this->actingAs($teacher)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('role', 'teacher')
                ->where('stats.total', 2)
                ->where('stats.draft', 1)
                ->where('stats.rejected', 1)
                ->where('stats.approved', 0)
                ->missing('stats.subjects')
                ->has('recentQuestions', 2));
    }

    public function test_teachers_and_students_cannot_access_admin_areas(): void
    {
        $category = EducationCategory::factory()->create();
        $subject = Subject::factory()->create();
        $chapter = Chapter::factory()->create();
        $target = User::factory()->create();

        foreach ([$this->teacher(), $this->student()] as $user) {
            $this->actingAs($user);

            foreach (['categories.index', 'subjects.index', 'chapters.index', 'submissions.index', 'users.index', 'exams.index', 'subscriptions.index'] as $route) {
                $this->get(route($route))->assertForbidden();
            }

            $this->post(route('categories.store'), ['name' => 'Sneaky', 'is_active' => true])->assertForbidden();
            $this->put(route('categories.update', $category), ['name' => 'Renamed', 'is_active' => true])->assertForbidden();
            $this->delete(route('categories.destroy', $category))->assertForbidden();
            $this->post(route('subjects.store'), ['education_category_id' => $category->id, 'name' => 'Sneaky', 'is_active' => true])->assertForbidden();
            $this->delete(route('subjects.destroy', $subject))->assertForbidden();
            $this->post(route('chapters.store'), ['subject_id' => $subject->id, 'name' => 'Sneaky', 'is_active' => true])->assertForbidden();
            $this->delete(route('chapters.destroy', $chapter))->assertForbidden();
            $this->post(route('users.store'), ['name' => 'X', 'email' => 'x@example.com', 'role' => 'admin', 'is_active' => true, 'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!'])->assertForbidden();
            $this->put(route('users.update', $target), ['name' => 'X', 'email' => $target->email, 'role' => 'admin', 'is_active' => true])->assertForbidden();
        }

        $this->assertSame(1, EducationCategory::where('name', '!=', 'Sneaky')->where('id', $category->id)->count());
        $this->assertDatabaseMissing('education_categories', ['name' => 'Sneaky']);
        $this->assertSame(UserRole::Student, $target->refresh()->role);
    }

    public function test_a_user_cannot_promote_themselves_through_registration_or_profile(): void
    {
        $this->post('/register', [
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->assertSame(UserRole::Student, User::where('email', 'mallory@example.com')->firstOrFail()->role);

        $teacher = $this->teacher();
        $this->actingAs($teacher)->patch('/settings/profile', ['name' => 'T', 'email' => $teacher->email, 'role' => 'admin']);

        $this->assertSame(UserRole::Teacher, $teacher->refresh()->role);
    }

    public function test_deactivated_accounts_are_signed_out(): void
    {
        $teacher = User::factory()->teacher()->inactive()->create();

        $this->actingAs($teacher)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_manages_users_but_cannot_lock_themselves_out(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'New Teacher',
            'email' => 'new.teacher@example.com',
            'role' => 'teacher',
            'is_active' => true,
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
        ])->assertSessionHasNoErrors();

        $teacher = User::where('email', 'new.teacher@example.com')->firstOrFail();
        $this->assertSame(UserRole::Teacher, $teacher->role);

        $this->actingAs($admin)->put(route('users.update', $teacher), [
            'name' => 'New Teacher', 'email' => $teacher->email, 'role' => 'teacher', 'is_active' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($teacher->refresh()->is_active);

        $this->actingAs($admin)->put(route('users.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'teacher', 'is_active' => true,
        ])->assertSessionHasErrors('role');
        $this->assertSame(UserRole::Admin, $admin->refresh()->role);
    }
}
