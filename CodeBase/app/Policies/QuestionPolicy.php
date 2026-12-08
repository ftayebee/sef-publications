<?php

namespace App\Policies;

use App\Enums\ContentStatus;
use App\Models\Question;
use App\Models\User;

/**
 * Question bank permissions.
 *
 * Admin   - everything.
 * Teacher - own questions, plus read-only access to published questions.
 * Student - nothing in this phase (authoring views expose answers).
 */
class QuestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Question $question): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isTeacher()) {
            return false;
        }

        return $question->isOwnedBy($user)
            || ($question->status === ContentStatus::Approved && ! $question->isArchived());
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    /**
     * Teachers may edit their own drafts, rejected questions and (as a
     * reviewable revision) approved questions. A pending submission is locked
     * for its author until an administrator has decided on it.
     */
    public function update(User $user, Question $question): bool
    {
        if ($question->isArchived()) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $user->isTeacher()
            && $question->isOwnedBy($user)
            && $question->status !== ContentStatus::Pending;
    }

    public function duplicate(User $user, Question $question): bool
    {
        return $this->view($user, $question);
    }

    public function submit(User $user, Question $question): bool
    {
        if ($question->isArchived() || ! $question->status->isSubmittable()) {
            return false;
        }

        return $user->isAdmin() || ($user->isTeacher() && $question->isOwnedBy($user));
    }

    /**
     * Approve or reject a pending submission.
     */
    public function review(User $user, Question $question): bool
    {
        return $user->isAdmin()
            && $question->status === ContentStatus::Pending
            && ! $question->isArchived();
    }

    public function archive(User $user, Question $question): bool
    {
        if ($question->isArchived()) {
            return false;
        }

        return $this->mayArchiveOrRestore($user, $question);
    }

    public function restore(User $user, Question $question): bool
    {
        return $question->isArchived() && $this->mayArchiveOrRestore($user, $question);
    }

    private function mayArchiveOrRestore(User $user, Question $question): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        // Teachers can only shelve work that is not published or under review.
        return $user->isTeacher()
            && $question->isOwnedBy($user)
            && in_array($question->status, [ContentStatus::Draft, ContentStatus::Rejected], true);
    }
}
