<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_sets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->string('title', 200);
            $table->text('description')->nullable();

            $table->foreignId('education_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('chapter_id')->nullable()->constrained()->restrictOnDelete();

            $table->string('status', 12)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_feedback')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['created_by', 'status']);
        });

        Schema::create('question_set_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_set_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            // Set-specific marks; null means "use the marks of the question itself".
            $table->decimal('marks', 7, 2)->nullable();
            $table->timestamps();

            $table->unique(['question_set_id', 'question_id']);
            $table->index(['question_set_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_set_items');
        Schema::dropIfExists('question_sets');
    }
};
