<?php

namespace App\Models;

use App\Enums\ContentStatus;
use App\Enums\Difficulty;
use App\Enums\QuestionType;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Workflow and ownership columns (status, created_by, reviewed_by, ...)
     * are deliberately not fillable; only the services set them.
     */
    protected $fillable = [
        'type',
        'education_category_id',
        'subject_id',
        'chapter_id',
        'title',
        'body',
        'body_text',
        'explanation',
        'difficulty',
        'marks',
        'negative_marks',
        'language',
        'source',
    ];

    protected $attributes = [
        'status' => 'draft',
        'difficulty' => 'medium',
    ];

    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'difficulty' => Difficulty::class,
            'status' => ContentStatus::class,
            'marks' => 'float',
            'negative_marks' => 'float',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (self $question) {
            $question->code = 'Q-'.str_pad((string) $question->id, 6, '0', STR_PAD_LEFT);
            $question->saveQuietly();
        });
    }

    // ---- Relationships ----------------------------------------------------

    public function category(): BelongsTo
    {
        return $this->belongsTo(EducationCategory::class, 'education_category_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('position');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(QuestionPart::class)->orderBy('position');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(QuestionAttachment::class)->orderBy('id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(QuestionActivity::class)->latest('created_at')->latest('id');
    }

    // ---- State helpers ----------------------------------------------------

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id;
    }

    // ---- Scopes -----------------------------------------------------------

    public function scopeNotArchived(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Published content that other features (question sets, future exams) may use.
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', ContentStatus::Approved)->whereNull('archived_at');
    }

    /**
     * Restrict a query to the questions the given user is allowed to see.
     * Mirrors QuestionPolicy::view so that lists can never leak private drafts.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if (! $user->isTeacher()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $q) use ($user) {
            $q->where('created_by', $user->id)
                ->orWhere(fn (Builder $published) => $published->published());
        });
    }
}
