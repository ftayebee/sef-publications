<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\Chapter;
use App\Models\Question;
use App\Models\QuestionActivity;
use App\Models\Subject;
use App\Models\User;
use App\Support\QuestionPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Role-aware dashboard. Every number is a live query; nothing is hardcoded.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        if (! $user->isStaff()) {
            return Inertia::render('Dashboard', ['role' => $user->role->value]);
        }

        // Admins see the whole bank; teachers see their own work.
        $scope = fn (Builder $query) => $user->isAdmin() ? $query : $query->where('created_by', $user->id);

        $counts = $scope(Question::query()->notArchived())
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN type = 'mcq' THEN 1 ELSE 0 END) as mcq")
            ->selectRaw("SUM(CASE WHEN type = 'cq' THEN 1 ELSE 0 END) as cq")
            ->selectRaw("SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft")
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved")
            ->selectRaw("SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected")
            ->selectRaw("SUM(CASE WHEN difficulty = 'easy' THEN 1 ELSE 0 END) as easy")
            ->selectRaw("SUM(CASE WHEN difficulty = 'medium' THEN 1 ELSE 0 END) as medium")
            ->selectRaw("SUM(CASE WHEN difficulty = 'hard' THEN 1 ELSE 0 END) as hard")
            ->toBase()
            ->first();

        $stats = collect((array) $counts)->map(fn ($value) => (int) $value)->all();

        if ($user->isAdmin()) {
            $stats['subjects'] = Subject::count();
            $stats['chapters'] = Chapter::count();
        }

        $relations = ['category:id,name', 'subject:id,name', 'chapter:id,name', 'creator:id,name'];

        return Inertia::render('Dashboard', [
            'role' => $user->role->value,
            'stats' => $stats,
            'recentQuestions' => $scope(Question::query()->notArchived())
                ->with($relations)
                ->latest('updated_at')
                ->limit(6)
                ->get()
                ->map(fn (Question $question) => QuestionPresenter::summary($question, $user)),
            'pendingSubmissions' => $scope(Question::query()->notArchived())
                ->where('status', ContentStatus::Pending)
                ->with($relations)
                ->oldest('submitted_at')
                ->limit(5)
                ->get()
                ->map(fn (Question $question) => QuestionPresenter::summary($question, $user)),
            'activity' => $this->activity($user),
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function activity(User $user)
    {
        return QuestionActivity::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->whereHas('question', fn ($q) => $q->where('created_by', $user->id)))
            ->with(['user:id,name', 'question:id,code,deleted_at'])
            ->latest('created_at')
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (QuestionActivity $activity) => [
                'id' => $activity->id,
                'action' => $activity->action,
                'user' => $activity->user?->only(['id', 'name']),
                'question' => $activity->question?->only(['id', 'code']),
                'created_at' => $activity->created_at?->toIso8601String(),
            ]);
    }
}
