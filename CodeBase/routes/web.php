<?php

use App\Http\Controllers\Academic\ChapterController;
use App\Http\Controllers\Academic\EducationCategoryController;
use App\Http\Controllers\Academic\SubjectController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Questions\QuestionActionController;
use App\Http\Controllers\Questions\QuestionAttachmentController;
use App\Http\Controllers\Questions\QuestionController;
use App\Http\Controllers\Questions\QuestionReviewController;
use App\Http\Controllers\Questions\QuestionSetController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    /*
    |----------------------------------------------------------------------
    | Authoring - administrators and teachers
    |----------------------------------------------------------------------
    | The role middleware keeps students out entirely; per-record rules
    | (ownership, status) are enforced by the policies inside each action.
    */
    Route::middleware(['role:admin,teacher', 'throttle:authoring'])->group(function () {
        Route::post('questions/bulk', [QuestionActionController::class, 'bulk'])->name('questions.bulk');
        Route::post('questions/{question}/duplicate', [QuestionActionController::class, 'duplicate'])->name('questions.duplicate');
        Route::post('questions/{question}/submit', [QuestionActionController::class, 'submit'])->name('questions.submit');
        Route::post('questions/{question}/archive', [QuestionActionController::class, 'archive'])->name('questions.archive');
        Route::post('questions/{question}/restore', [QuestionActionController::class, 'restore'])->name('questions.restore');
        Route::resource('questions', QuestionController::class)->except('destroy');

        Route::post('question-attachments', [QuestionAttachmentController::class, 'store'])
            ->middleware('throttle:uploads')
            ->name('question-attachments.store');
        Route::get('question-attachments/{attachment}', [QuestionAttachmentController::class, 'show'])->name('question-attachments.show');
        Route::delete('question-attachments/{attachment}', [QuestionAttachmentController::class, 'destroy'])->name('question-attachments.destroy');

        Route::get('question-sets/eligible-questions', [QuestionSetController::class, 'eligible'])->name('question-sets.eligible');
        Route::post('question-sets/{question_set}/submit', [QuestionSetController::class, 'submit'])->name('question-sets.submit');
        Route::resource('question-sets', QuestionSetController::class);
    });

    /*
    |----------------------------------------------------------------------
    | Administration - administrators only
    |----------------------------------------------------------------------
    */
    Route::middleware(['role:admin', 'throttle:authoring'])->group(function () {
        Route::resource('categories', EducationCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('subjects', SubjectController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('chapters', ChapterController::class)->only(['index', 'store', 'update', 'destroy']);

        Route::get('submissions', [QuestionReviewController::class, 'index'])->name('submissions.index');
        Route::post('questions/{question}/approve', [QuestionReviewController::class, 'approve'])->name('questions.approve');
        Route::post('questions/{question}/reject', [QuestionReviewController::class, 'reject'])->name('questions.reject');
        Route::post('question-sets/{question_set}/approve', [QuestionSetController::class, 'approve'])->name('question-sets.approve');
        Route::post('question-sets/{question_set}/reject', [QuestionSetController::class, 'reject'])->name('question-sets.reject');

        Route::resource('users', UserController::class)->only(['index', 'store', 'update']);

        // Future modules: honest placeholders, no fake functionality.
        Route::get('exams', fn () => Inertia::render('Placeholder', ['module' => 'exams']))->name('exams.index');
        Route::get('subscriptions', fn () => Inertia::render('Placeholder', ['module' => 'subscriptions']))->name('subscriptions.index');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
