<?php

namespace App\Http\Controllers\Questions;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Services\QuestionService;
use App\Services\QuestionWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Single-purpose actions on existing questions.
 */
class QuestionActionController extends Controller
{
    public function __construct(private readonly QuestionWorkflow $workflow) {}

    public function duplicate(Request $request, Question $question, QuestionService $service): RedirectResponse
    {
        $this->authorize('duplicate', $question);

        $copy = $service->duplicate($question, $request->user());

        return to_route('questions.edit', $copy)->with('success', "Copied {$question->code} to a new draft, {$copy->code}.");
    }

    public function submit(Request $request, Question $question): RedirectResponse
    {
        $this->authorize('submit', $question);

        try {
            $this->workflow->submit($question, $request->user());
        } catch (ValidationException $e) {
            return back()->with('error', "{$question->code} is not ready to submit: ".collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $request->user()->isAdmin()
            ? "{$question->code} was published."
            : "{$question->code} was submitted for review.");
    }

    public function archive(Request $request, Question $question): RedirectResponse
    {
        $this->authorize('archive', $question);

        $this->workflow->archive($question, $request->user());

        return back()->with('success', "{$question->code} was archived.");
    }

    public function restore(Request $request, Question $question): RedirectResponse
    {
        $this->authorize('restore', $question);

        $this->workflow->restore($question, $request->user());

        return back()->with('success', "{$question->code} was restored.");
    }

    /**
     * Bulk archive / submit. Every question is authorized individually, so a
     * crafted id list cannot touch questions the user has no rights on.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['archive', 'submit'])],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $user = $request->user();
        $done = 0;
        $skipped = 0;

        foreach (Question::query()->whereIn('id', $data['ids'])->get() as $question) {
            if (! $user->can($data['action'], $question)) {
                $skipped++;

                continue;
            }

            try {
                $data['action'] === 'archive'
                    ? $this->workflow->archive($question, $user)
                    : $this->workflow->submit($question, $user);
                $done++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        $verb = $data['action'] === 'archive' ? 'archived' : ($user->isAdmin() ? 'published' : 'submitted for review');
        $message = "{$done} ".str('question')->plural($done)." {$verb}.";

        if ($skipped > 0) {
            $message .= " {$skipped} skipped because they are incomplete or you are not allowed to change them.";
        }

        return back()->with($done > 0 ? 'success' : 'error', $message);
    }
}
