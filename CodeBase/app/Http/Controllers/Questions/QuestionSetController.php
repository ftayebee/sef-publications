<?php

namespace App\Http\Controllers\Questions;

use App\Enums\ContentStatus;
use App\Enums\Difficulty;
use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Questions\SaveQuestionSetRequest;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\QuestionSetItem;
use App\Models\User;
use App\Services\QuestionSetService;
use App\Support\Hierarchy;
use App\Support\QuestionPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class QuestionSetController extends Controller
{
    public function __construct(private readonly QuestionSetService $service) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', QuestionSet::class);

        $user = $request->user();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(ContentStatus::values())],
            'subject_id' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
        ]);

        $sets = QuestionSet::query()
            ->visibleTo($user)
            ->with(['category:id,name', 'subject:id,name', 'chapter:id,name', 'creator:id,name'])
            ->withCount('items')
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(
                fn ($w) => $w->where('title', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')
            ))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['subject_id'] ?? null, fn ($query, $id) => $query->where('subject_id', $id))
            ->when($filters['mine'] ?? false, fn ($query) => $query->where('created_by', $user->id))
            ->latest('updated_at')
            ->paginate(config('examcare.pagination.default'))
            ->withQueryString()
            ->through(fn (QuestionSet $set) => $this->summary($set, $user));

        return Inertia::render('question-sets/Index', [
            'sets' => $sets,
            'filters' => (object) $filters,
            'hierarchy' => Hierarchy::tree(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', QuestionSet::class);

        return Inertia::render('question-sets/Builder', [
            'set' => null,
            'hierarchy' => Hierarchy::tree(),
        ]);
    }

    public function store(SaveQuestionSetRequest $request): RedirectResponse
    {
        $this->authorize('create', QuestionSet::class);

        $set = $this->service->save($request->user(), null, $request->validated(), $request->wantsSubmit());

        return to_route('question-sets.show', $set)->with('success', $this->savedMessage($set));
    }

    public function show(Request $request, QuestionSet $questionSet): Response
    {
        $this->authorize('view', $questionSet);

        $user = $request->user();
        $questionSet->load(['category:id,name', 'subject:id,name', 'chapter:id,name', 'creator:id,name', 'reviewer:id,name']);

        return Inertia::render('question-sets/Show', [
            'set' => $this->summary($questionSet, $user) + [
                'description' => $questionSet->description,
                'review_feedback' => $questionSet->review_feedback,
                'reviewer' => $questionSet->reviewer?->only(['id', 'name']),
                'reviewed_at' => $questionSet->reviewed_at?->toIso8601String(),
                'items' => $this->items($questionSet, $user, withContent: true),
            ],
        ]);
    }

    public function edit(Request $request, QuestionSet $questionSet): Response
    {
        $this->authorize('update', $questionSet);

        return Inertia::render('question-sets/Builder', [
            'set' => [
                'id' => $questionSet->id,
                'code' => $questionSet->code,
                'status' => $questionSet->status->value,
                'review_feedback' => $questionSet->review_feedback,
                'title' => $questionSet->title,
                'description' => $questionSet->description,
                'education_category_id' => $questionSet->education_category_id,
                'subject_id' => $questionSet->subject_id,
                'chapter_id' => $questionSet->chapter_id,
                'items' => $this->items($questionSet, $request->user(), withContent: false),
            ],
            'hierarchy' => Hierarchy::tree(),
        ]);
    }

    public function update(SaveQuestionSetRequest $request, QuestionSet $questionSet): RedirectResponse
    {
        $this->authorize('update', $questionSet);

        $set = $this->service->save($request->user(), $questionSet, $request->validated(), $request->wantsSubmit());

        return to_route('question-sets.show', $set)->with('success', $this->savedMessage($set));
    }

    public function destroy(QuestionSet $questionSet): RedirectResponse
    {
        $this->authorize('delete', $questionSet);

        $questionSet->delete();

        return to_route('question-sets.index')->with('success', "{$questionSet->code} was deleted.");
    }

    /**
     * Submit an already saved set without going through the builder.
     */
    public function submit(Request $request, QuestionSet $questionSet): RedirectResponse
    {
        $this->authorize('submit', $questionSet);

        $items = $questionSet->items()->with('question')->get();

        if ($items->isEmpty()) {
            return back()->with('error', 'Add at least one question before submitting the set.');
        }

        $unpublished = $items->first(fn (QuestionSetItem $item) => $item->question->status !== ContentStatus::Approved
            || $item->question->isArchived()
            || $item->question->trashed());

        if ($unpublished) {
            return back()->with('error', "{$unpublished->question->code} is no longer an approved question. Remove it from the set before submitting.");
        }

        $this->service->submit($questionSet, $request->user());

        return back()->with('success', $this->savedMessage($questionSet));
    }

    public function approve(Request $request, QuestionSet $questionSet): RedirectResponse
    {
        $this->authorize('review', $questionSet);

        $this->service->approve($questionSet, $request->user());

        return back()->with('success', "{$questionSet->code} was approved.");
    }

    public function reject(Request $request, QuestionSet $questionSet): RedirectResponse
    {
        $this->authorize('review', $questionSet);

        $data = $request->validate(
            ['feedback' => ['required', 'string', 'min:5', 'max:2000']],
            ['feedback.required' => 'Tell the author what needs to change.'],
        );

        $this->service->reject($questionSet, $request->user(), trim($data['feedback']));

        return back()->with('success', "{$questionSet->code} was rejected and returned to its author.");
    }

    /**
     * JSON feed for the builder: published questions only, so drafts, pending
     * and rejected questions of other authors can never be browsed or added.
     */
    public function eligible(Request $request): JsonResponse
    {
        $this->authorize('create', QuestionSet::class);

        $filters = $request->validate([
            'subject_id' => ['required', 'integer'],
            'chapter_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(QuestionType::values())],
            'difficulty' => ['nullable', Rule::in(Difficulty::values())],
            'q' => ['nullable', 'string', 'max:150'],
        ]);

        $questions = Question::query()
            ->published()
            ->where('subject_id', $filters['subject_id'])
            ->with(['chapter:id,name', 'subject:id,name', 'category:id,name', 'creator:id,name'])
            ->when($filters['chapter_id'] ?? null, fn ($q, $id) => $q->where('chapter_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['difficulty'] ?? null, fn ($q, $difficulty) => $q->where('difficulty', $difficulty))
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(
                fn ($w) => $w->where('code', 'like', '%'.$term.'%')->orWhere('body_text', 'like', '%'.$term.'%')
            ))
            ->latest('updated_at')
            ->paginate(12)
            ->through(fn (Question $question) => QuestionPresenter::summary($question));

        return response()->json($questions);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(QuestionSet $set, User $user): array
    {
        $totals = QuestionSetItem::query()
            ->where('question_set_id', $set->id)
            ->join('questions', 'questions.id', '=', 'question_set_items.question_id')
            ->selectRaw('COUNT(*) as items, COALESCE(SUM(COALESCE(question_set_items.marks, questions.marks)), 0) as marks')
            ->first();

        return [
            'id' => $set->id,
            'code' => $set->code,
            'title' => $set->title,
            'status' => $set->status->value,
            'category' => $set->category?->only(['id', 'name']),
            'subject' => $set->subject?->only(['id', 'name']),
            'chapter' => $set->chapter?->only(['id', 'name']),
            'creator' => $set->creator?->only(['id', 'name']),
            'items_count' => (int) $totals->items,
            'total_marks' => (float) $totals->marks,
            'submitted_at' => $set->submitted_at?->toIso8601String(),
            'updated_at' => $set->updated_at?->toIso8601String(),
            'can' => [
                'update' => $user->can('update', $set),
                'submit' => $user->can('submit', $set),
                'review' => $user->can('review', $set),
                'delete' => $user->can('delete', $set),
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function items(QuestionSet $set, User $user, bool $withContent): array
    {
        $relations = ['question.category:id,name', 'question.subject:id,name', 'question.chapter:id,name', 'question.creator:id,name'];

        if ($withContent) {
            array_push($relations, 'question.options', 'question.parts', 'question.attachments', 'question.tags', 'question.reviewer');
        }

        return $set->items()->with($relations)->get()->map(function (QuestionSetItem $item) use ($user, $withContent) {
            $question = $item->question;
            $published = $question->status === ContentStatus::Approved && ! $question->isArchived() && ! $question->trashed();

            // A question that was unpublished after being added is shown to its
            // set only as a flagged stub unless the viewer may see it anyway.
            $visible = $published || $user->can('view', $question);

            return [
                'id' => $item->id,
                'question_id' => $item->question_id,
                'marks' => $item->marks,
                'published' => $published,
                'question' => match (true) {
                    ! $visible => ['id' => $question->id, 'code' => $question->code, 'hidden' => true],
                    $withContent => QuestionPresenter::detail($question, $user),
                    default => QuestionPresenter::summary($question),
                },
            ];
        })->all();
    }

    private function savedMessage(QuestionSet $set): string
    {
        return match ($set->status) {
            ContentStatus::Pending => "{$set->code} was submitted for review.",
            ContentStatus::Approved => "{$set->code} was saved and is approved.",
            default => "{$set->code} was saved as a draft.",
        };
    }
}
