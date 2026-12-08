<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            // Human-facing identifier (e.g. Q-000042), assigned after insert.
            $table->string('code', 20)->nullable()->unique();
            $table->string('type', 10)->index();

            $table->foreignId('education_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('chapter_id')->constrained()->restrictOnDelete();

            $table->string('title', 200)->nullable();
            $table->text('body')->nullable();          // sanitized rich text
            $table->text('body_text')->nullable();     // plain text, for search and list previews
            $table->text('explanation')->nullable();   // MCQ explanation / CQ marking guidance (authoring only)

            $table->string('difficulty', 10)->default('medium')->index();
            $table->decimal('marks', 7, 2)->default(0);
            $table->decimal('negative_marks', 6, 2)->nullable();
            $table->string('language', 5)->default('bn');
            $table->string('source', 255)->nullable();

            $table->string('status', 12)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_feedback')->nullable();
            $table->timestamp('archived_at')->nullable()->index();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['subject_id', 'chapter_id']);
            $table->index(['created_by', 'status']);
            $table->index('updated_at');
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->text('body')->nullable();
            $table->boolean('is_correct')->default(false);
            $table->timestamps();

            $table->unique(['question_id', 'position']);
        });

        Schema::create('question_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->text('body')->nullable();
            $table->decimal('marks', 6, 2)->default(0);
            $table->timestamps();

            $table->unique(['question_id', 'position']);
        });

        // Question images and teacher reference material only. Student answer
        // uploads belong to the future evaluation module and get their own table.
        Schema::create('question_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('kind', 12);               // image | reference
            $table->string('disk', 40);
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->timestamps();

            $table->index(['question_id', 'kind']);
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('slug', 80)->unique();
            $table->timestamps();
        });

        Schema::create('question_tag', function (Blueprint $table) {
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['question_id', 'tag_id']);
        });

        // Append-only audit trail of every workflow transition.
        Schema::create('question_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);
            $table->string('from_status', 12)->nullable();
            $table->string('to_status', 12)->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['question_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_activities');
        Schema::dropIfExists('question_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('question_attachments');
        Schema::dropIfExists('question_parts');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('questions');
    }
};
