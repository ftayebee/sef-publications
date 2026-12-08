<?php

namespace App\Policies;

use App\Enums\ContentStatus;
use App\Models\QuestionSet;
use App\Models\User;

class QuestionSetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, QuestionSet $set): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isTeacher()
            && ($set->isOwnedBy($user) || $set->status === ContentStatus::Approved);
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    /**
     * Authors edit their own draft or rejected sets. Once a set is pending or
     * approved only an administrator can change it.
     */
    public function update(User $user, QuestionSet $set): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isTeacher()
            && $set->isOwnedBy($user)
            && $set->status->isSubmittable();
    }

    public function submit(User $user, QuestionSet $set): bool
    {
        return $set->status->isSubmittable()
            && ($user->isAdmin() || ($user->isTeacher() && $set->isOwnedBy($user)));
    }

    public function review(User $user, QuestionSet $set): bool
    {
        return $user->isAdmin() && $set->status === ContentStatus::Pending;
    }

    public function delete(User $user, QuestionSet $set): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isTeacher()
            && $set->isOwnedBy($user)
            && $set->status->isSubmittable();
    }
}
