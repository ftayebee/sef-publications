<?php

namespace App\Enums;

enum QuestionType: string
{
    case Mcq = 'mcq';
    case Cq = 'cq';

    public function label(): string
    {
        return match ($this) {
            self::Mcq => 'MCQ',
            self::Cq => 'CQ',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
