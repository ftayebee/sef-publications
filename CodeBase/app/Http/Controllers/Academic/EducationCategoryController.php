<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\EducationCategoryRequest;
use App\Models\EducationCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EducationCategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $categories = EducationCategory::query()
            ->withCount(['subjects', 'questions'])
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where('name', 'like', '%'.$q.'%'))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->ordered()
            ->paginate(config('examcare.pagination.default'))
            ->withQueryString();

        return Inertia::render('academic/Categories', [
            'categories' => $categories,
            'filters' => (object) $filters,
        ]);
    }

    public function store(EducationCategoryRequest $request): RedirectResponse
    {
        EducationCategory::create($request->payload());

        return back()->with('success', 'Education category created.');
    }

    public function update(EducationCategoryRequest $request, EducationCategory $category): RedirectResponse
    {
        $category->update($request->payload());

        return back()->with('success', 'Education category updated.');
    }

    public function destroy(EducationCategory $category): RedirectResponse
    {
        // Referenced content is never deleted out from under subjects or questions.
        if ($category->subjects()->exists() || $category->questions()->withTrashed()->exists()) {
            return back()->with('error', "“{$category->name}” still has subjects or questions. Mark it inactive instead of deleting it.");
        }

        $category->delete();

        return back()->with('success', 'Education category deleted.');
    }
}
