<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\SubjectRequest;
use App\Models\EducationCategory;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $subjects = Subject::query()
            ->with('category:id,name')
            ->withCount(['chapters', 'questions'])
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(
                fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('code', 'like', '%'.$q.'%')
            ))
            ->when($filters['category_id'] ?? null, fn ($query, $id) => $query->where('education_category_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('education_category_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(config('examcare.pagination.default'))
            ->withQueryString();

        return Inertia::render('academic/Subjects', [
            'subjects' => $subjects,
            'categories' => EducationCategory::query()->ordered()->get(['id', 'name', 'is_active']),
            'filters' => (object) $filters,
        ]);
    }

    public function store(SubjectRequest $request): RedirectResponse
    {
        Subject::create($request->payload());

        return back()->with('success', 'Subject created.');
    }

    public function update(SubjectRequest $request, Subject $subject): RedirectResponse
    {
        $payload = $request->payload();

        // Moving a subject would silently re-home its questions under another category.
        if ((int) $payload['education_category_id'] !== $subject->education_category_id
            && $subject->questions()->withTrashed()->exists()) {
            return back()->withErrors([
                'education_category_id' => 'This subject already has questions, so it cannot be moved to another category.',
            ]);
        }

        $subject->update($payload);

        return back()->with('success', 'Subject updated.');
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        if ($subject->chapters()->exists() || $subject->questions()->withTrashed()->exists()) {
            return back()->with('error', "“{$subject->name}” still has chapters or questions. Mark it inactive instead of deleting it.");
        }

        $subject->delete();

        return back()->with('success', 'Subject deleted.');
    }
}
