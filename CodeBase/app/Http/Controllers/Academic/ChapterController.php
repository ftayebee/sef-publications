<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\ChapterRequest;
use App\Models\Chapter;
use App\Support\Hierarchy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChapterController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $chapters = Chapter::query()
            ->with('subject:id,name,education_category_id', 'subject.category:id,name')
            ->withCount('questions')
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where('name', 'like', '%'.$q.'%'))
            ->when($filters['subject_id'] ?? null, fn ($query, $id) => $query->where('subject_id', $id))
            ->when($filters['category_id'] ?? null, fn ($query, $id) => $query->whereHas(
                'subject', fn ($s) => $s->where('education_category_id', $id)
            ))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('subject_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(config('examcare.pagination.default'))
            ->withQueryString();

        return Inertia::render('academic/Chapters', [
            'chapters' => $chapters,
            'hierarchy' => Hierarchy::tree(),
            'filters' => (object) $filters,
        ]);
    }

    public function store(ChapterRequest $request): RedirectResponse
    {
        Chapter::create($request->payload());

        return back()->with('success', 'Chapter created.');
    }

    public function update(ChapterRequest $request, Chapter $chapter): RedirectResponse
    {
        $payload = $request->payload();

        if ((int) $payload['subject_id'] !== $chapter->subject_id && $chapter->questions()->withTrashed()->exists()) {
            return back()->withErrors([
                'subject_id' => 'This chapter already has questions, so it cannot be moved to another subject.',
            ]);
        }

        $chapter->update($payload);

        return back()->with('success', 'Chapter updated.');
    }

    public function destroy(Chapter $chapter): RedirectResponse
    {
        if ($chapter->questions()->withTrashed()->exists()) {
            return back()->with('error', "“{$chapter->name}” still has questions. Mark it inactive instead of deleting it.");
        }

        $chapter->delete();

        return back()->with('success', 'Chapter deleted.');
    }
}
