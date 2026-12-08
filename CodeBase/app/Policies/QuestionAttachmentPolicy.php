<?php

namespace App\Policies;

use App\Models\QuestionAttachment;
use App\Models\User;

class QuestionAttachmentPolicy
{
    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    /**
     * A file is visible to whoever may see its question. A file that is not
     * attached yet is visible only to the person who uploaded it.
     */
    public function view(User $user, QuestionAttachment $attachment): bool
    {
        if ($attachment->question === null) {
            return $user->isStaff() && (int) $attachment->uploaded_by === (int) $user->id;
        }

        return $user->can('view', $attachment->question);
    }

    /**
     * Only not-yet-attached uploads are deleted directly; attached files are
     * removed by saving the question without them.
     */
    public function delete(User $user, QuestionAttachment $attachment): bool
    {
        return $attachment->question_id === null
            && $user->isStaff()
            && (int) $attachment->uploaded_by === (int) $user->id;
    }
}
