<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionSetItem extends Model
{
    protected $fillable = ['question_id', 'position', 'marks'];

    protected function casts(): array
    {
        return ['marks' => 'float', 'position' => 'integer'];
    }

    public function set(): BelongsTo
    {
        return $this->belongsTo(QuestionSet::class, 'question_set_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class)->withTrashed();
    }
}
