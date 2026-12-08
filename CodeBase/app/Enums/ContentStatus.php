<?php

namespace App\Enums;

/**
 * Authoring/review lifecycle shared by questions and question sets.
 *
 * Deliberately separate from future exam publication and exam-attempt statuses.
 */
enum ContentStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Pending => 'Pending review',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
        };
    }

    /**
     * Statuses from which an author may submit for review.
     */
    public function isSubmittable(): bool
    {
        return in_array($this, [self::Draft, self::Rejected], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
