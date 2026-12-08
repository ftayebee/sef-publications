<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionPart extends Model
{
    protected $fillable = ['position', 'body', 'marks'];

    protected function casts(): array
    {
        return ['marks' => 'float', 'position' => 'integer'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
