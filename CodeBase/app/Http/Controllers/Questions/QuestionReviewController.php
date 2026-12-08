<?php

namespace App\Http\Controllers\Questions;

use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Services\QuestionWorkflow;
use App\Support\QuestionPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrator review queue: approve or reject teacher submissions.
 */
class QuestionReviewController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', Rule::in(QuestionType::values())],
        ]);

        $user = $request->user();

        $questions = Question::query()
            ->notArchived()
            ->where('status', ContentStatus::Pending)
            ->with(['category:id,name', 'subject:id,name', 'chapter:id,name', 'creator:id,name'])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%'.$term.'%';

                $query->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('body_text', 'like', $like));
            })
            ->oldest('submitted_at')
            ->paginate(config('examcare.pagination.questions'))
            ->withQueryString()
            ->through(fn (Question $question) => QuestionPresenter::summary($question, $user));

        $sets = QuestionSet::query()
            ->where('status', ContentStatus::Pending)
            ->with(['subject:id,name', 'creator:id,name'])
            ->withCount('items')
            ->oldest('submitted_at')
            ->limit(50)
            ->get()
            ->map(fn (QuestionSet $set) => [
                'id' => $set->id,
                'code' => $set->code,
                'title' => $set->title,
                'subject' => $set->subject?->only(['id', 'name']),
                'creator' => $set->creator?->only(['id', 'name']),
                'items_count' => $set->items_count,
                'submitted_at' => $set->submitted_at?->toIso8601String(),
            ]);

        return Inertia::render('submissions/Index', [
            'questions' => $questions,
            'sets' => $sets,
            'filters' => (object) $filters,
        ]);
    }

    public function approve(Request $request, Question $question, QuestionWorkflow $workflow): RedirectResponse
    {
        $this->authorize('review', $question);

        $workflow->approve($question, $request->user());

        return back()->with('success', "{$question->code} was approved and added to the question bank.");
    }

    public function reject(Request $request, Question $question, QuestionWorkflow $workflow): RedirectResponse
    {
        $this->authorize('review', $question);

        $data = $request->validate([
            'feedback' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'feedback.required' => 'Tell the teacher what needs to change.',
            'feedback.min' => 'Give the teacher a little more detail about what needs to change.',
        ]);

        $workflow->reject($question, $request->user(), trim($data['feedback']));

        return back()->with('success', "{$question->code} was rejected and returned to its author.");
    }
}
