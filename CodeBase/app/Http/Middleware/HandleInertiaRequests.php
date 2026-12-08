<?php

namespace App\Http\Middleware;

use App\Enums\ContentStatus;
use App\Models\Question;
use App\Models\QuestionActivity;
use App\Models\QuestionSet;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'email_verified_at' => $user->email_verified_at,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'notifications' => fn () => $user && $user->isStaff() ? $this->notifications($user) : null,
        ];
    }

    /**
     * Header notification entry, built from real workflow data.
     *
     * Admin   - submissions waiting for a decision.
     * Teacher - recent decisions on their own questions.
     *
     * @return array{count: int, items: array<int, array<string, mixed>>}
     */
    private function notifications(User $user): array
    {
        if ($user->isAdmin()) {
            $pending = Question::query()->notArchived()->where('status', ContentStatus::Pending);

            $items = (clone $pending)
                ->with('creator:id,name')
                ->latest('submitted_at')
                ->limit(5)
                ->get(['id', 'code', 'created_by', 'submitted_at'])
                ->map(fn (Question $question) => [
                    'id' => 'q'.$question->id,
                    'title' => $question->code.' is waiting for review',
                    'detail' => 'Submitted by '.($question->creator?->name ?? 'a teacher'),
                    'at' => $question->submitted_at?->toIso8601String(),
                    'href' => route('questions.show', $question),
                    'tone' => 'pending',
                ])
                ->all();

            return [
                'count' => $pending->count() + QuestionSet::where('status', ContentStatus::Pending)->count(),
                'items' => $items,
            ];
        }

        $decisions = QuestionActivity::query()
            ->whereIn('action', ['approved', 'rejected'])
            ->where('created_at', '>=', now()->subDays(14))
            ->whereHas('question', fn ($q) => $q->where('created_by', $user->id))
            ->with('question:id,code')
            ->latest('created_at')
            ->limit(5)
            ->get();

        return [
            // What still needs the teacher's attention: rejected questions.
            'count' => Question::query()->notArchived()
                ->where('created_by', $user->id)
                ->where('status', ContentStatus::Rejected)
                ->count(),
            'items' => $decisions->map(fn (QuestionActivity $activity) => [
                'id' => 'a'.$activity->id,
                'title' => $activity->question->code.' was '.$activity->action,
                'detail' => $activity->action === 'rejected' ? 'Open it to read the feedback and resubmit.' : 'It is now part of the question bank.',
                'at' => $activity->created_at?->toIso8601String(),
                'href' => route('questions.show', $activity->question_id),
                'tone' => $activity->action,
            ])->all(),
        ];
    }
}
