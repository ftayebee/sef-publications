<?php

namespace App\Http\Controllers\Questions;

use App\Enums\ContentStatus;
use App\Enums\Difficulty;
use App\Enums\QuestionType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Questions\SaveQuestionRequest;
use App\Models\Question;
use App\Models\QuestionActivity;
use App\Models\QuestionSetItem;
use App\Models\User;
use App\Services\QuestionService;
use App\Support\Hierarchy;
use App\Support\QuestionPresenter;
use App\Support\QuestionRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class QuestionController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Question::class);

        $user = $request->user();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'category_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'chapter_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(QuestionType::values())],
            'difficulty' => ['nullable', Rule::in(Difficulty::values())],
            'status' => ['nullable', Rule::in([...ContentStatus::values(), 'archived'])],
            'creator_id' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        // Filtering by an arbitrary creator is an admin-only capability.
        if (! $user->isAdmin()) {
            unset($filters['creator_id']);
        }

        $status = $filters['status'] ?? null;

        $questions = Question::query()
            ->visibleTo($user)
            ->with(['category:id,name', 'subject:id,name', 'chapter:id,name', 'creator:id,name'])
            ->when($status === 'archived', fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->notArchived())
            ->when($status && $status !== 'archived', fn ($q) => $q->where('status', $status))
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%'.$term.'%';

                $query->where(fn ($w) => $w
                    ->where('code', 'like', $like)
                    ->orWhere('title', 'like', $like)
                    ->orWhere('body_text', 'like', $like));
            })
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('education_category_id', $id))
            ->when($filters['subject_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
            ->when($filters['chapter_id'] ?? null, fn ($q, $id) => $q->where('chapter_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['difficulty'] ?? null, fn ($q, $difficulty) => $q->where('difficulty', $difficulty))
            ->when($filters['creator_id'] ?? null, fn ($q, $id) => $q->where('created_by', $id))
            ->when($filters['mine'] ?? false, fn ($q) => $q->where('created_by', $user->id))
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->whereDate('updated_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($q, $date) => $q->whereDate('updated_at', '<=', $date))
            ->latest('updated_at')
            ->latest('id')
            ->paginate(config('examcare.pagination.questions'))
            ->withQueryString()
            ->through(fn (Question $question) => QuestionPresenter::summary($question, $user));

        return Inertia::render('questions/Index', [
            'questions' => $questions,
            'filters' => (object) $filters,
            'hierarchy' => Hierarchy::tree(),
            'creators' => $user->isAdmin()
                ? User::query()->whereIn('role', [UserRole::Admin, UserRole::Teacher])->orderBy('name')->get(['id', 'name'])
                : [],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Question::class);

        return Inertia::render('questions/Wizard', [
            'question' => null,
            'hierarchy' => Hierarchy::tree(),
            'options' => $this->wizardOptions(),
        ]);
    }

    public function store(SaveQuestionRequest $request, QuestionService $service): RedirectResponse
    {
        $this->authorize('create', Question::class);

        $question = $service->save($request->user(), null, $request->validated(), $request->wantsSubmit());

        return to_route('questions.show', $question)->with('success', $this->savedMessage($question));
    }

    public function show(Request $request, Question $question): Response
    {
        $this->authorize('view', $question);

        $user = $request->user();
        $seesHistory = $user->isAdmin() || $question->isOwnedBy($user);

        return Inertia::render('questions/Show', [
            'question' => QuestionPresenter::detail($question, $user),
            // Review history and feedback are private to the author and admins.
            'activities' => $seesHistory
                ? $question->activities()->with('user:id,name')->limit(50)->get()->map(fn (QuestionActivity $activity) => [
                    'id' => $activity->id,
                    'action' => $activity->action,
                    'from_status' => $activity->from_status?->value,
                    'to_status' => $activity->to_status?->value,
                    'feedback' => $activity->feedback,
                    'user' => $activity->user?->only(['id', 'name']),
                    'created_at' => $activity->created_at?->toIso8601String(),
                ])
                : [],
            'sees_history' => $seesHistory,
            'set_count' => QuestionSetItem::where('question_id', $question->id)->count(),
        ]);
    }

    public function edit(Request $request, Question $question): Response
    {
        $this->authorize('update', $question);

        return Inertia::render('questions/Wizard', [
            'question' => [
                'id' => $question->id,
                'code' => $question->code,
                'status' => $question->status->value,
                'review_feedback' => $question->review_feedback,
                'form' => QuestionRules::payloadFrom($question),
                'attachments' => $question->attachments->map(fn ($a) => QuestionPresenter::attachment($a))->all(),
            ],
            'hierarchy' => Hierarchy::tree(),
            'options' => $this->wizardOptions(),
        ]);
    }

    public function update(SaveQuestionRequest $request, Question $question, QuestionService $service): RedirectResponse
    {
        $this->authorize('update', $question);

        $question = $service->save($request->user(), $question, $request->validated(), $request->wantsSubmit());

        return to_route('questions.show', $question)->with('success', $this->savedMessage($question));
    }

    /**
     * @return array<string, mixed>
     */
    private function wizardOptions(): array
    {
        return [
            'mcq' => config('examcare.mcq'),
            'cq' => config('examcare.cq'),
            'languages' => config('examcare.languages'),
            'default_language' => config('examcare.default_language'),
            'max_marks' => config('examcare.marks.max'),
            'tags' => config('examcare.tags'),
            'attachments' => [
                'max' => config('examcare.attachments.max_per_question'),
                'image' => config('examcare.attachments.image'),
                'reference' => config('examcare.attachments.reference'),
            ],
        ];
    }

    private function savedMessage(Question $question): string
    {
        return match ($question->status) {
            ContentStatus::Pending => "{$question->code} was submitted for review.",
            ContentStatus::Approved => "{$question->code} was saved and is published.",
            default => "{$question->code} was saved as a draft.",
        };
    }
}
