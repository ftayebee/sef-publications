<?php

namespace App\Http\Controllers\Questions;

use App\Http\Controllers\Controller;
use App\Models\QuestionAttachment;
use App\Support\QuestionPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Question images and teacher reference files.
 *
 * Files live on a private disk and are only ever served through show(), which
 * applies the same visibility rules as the question itself.
 */
class QuestionAttachmentController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', QuestionAttachment::class);

        $kind = $request->validate([
            'kind' => ['required', Rule::in([QuestionAttachment::KIND_IMAGE, QuestionAttachment::KIND_REFERENCE])],
        ])['kind'];

        $limits = config("examcare.attachments.{$kind}");

        $request->validate([
            // Type is decided from the file contents, never from the client-supplied name or MIME.
            'file' => ['required', File::types($limits['mimes'])->max($limits['max_kb'])],
        ], [
            'file.mimes' => 'Upload a '.implode(', ', array_map('strtoupper', array_unique(array_diff($limits['mimes'], ['jpeg'])))).' file.',
            'file.max' => 'The file is too large. The limit is '.round($limits['max_kb'] / 1024, 1).' MB.',
        ]);

        $file = $request->file('file');
        $disk = config('examcare.attachments.disk');

        // store() generates a random, extension-safe filename.
        $path = $file->store(config('examcare.attachments.directory').'/'.now()->format('Y/m'), $disk);

        abort_if($path === false, 500, 'The file could not be stored.');

        $attachment = new QuestionAttachment([
            'kind' => $kind,
            'disk' => $disk,
            'path' => $path,
            'original_name' => str($file->getClientOriginalName())->replaceMatches('/[^\pL\pN ._()-]+/u', '')->limit(200, '')->toString() ?: 'file',
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
        ]);
        $attachment->uploaded_by = $request->user()->id;
        $attachment->save();

        return response()->json(QuestionPresenter::attachment($attachment), 201);
    }

    public function show(QuestionAttachment $attachment): StreamedResponse
    {
        $this->authorize('view', $attachment);

        $disk = Storage::disk($attachment->disk);

        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=600',
        ], $attachment->isImage() ? 'inline' : 'attachment');
    }

    public function destroy(QuestionAttachment $attachment): JsonResponse
    {
        $this->authorize('delete', $attachment);

        $attachment->delete();

        return response()->json(null, 204);
    }
}
