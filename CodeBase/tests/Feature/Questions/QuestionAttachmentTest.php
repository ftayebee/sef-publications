<?php

namespace Tests\Feature\Questions;

use App\Models\Chapter;
use App\Models\Question;
use App\Models\QuestionAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsQuestions;
use Tests\TestCase;

class QuestionAttachmentTest extends TestCase
{
    use BuildsQuestions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_a_teacher_can_upload_a_question_image(): void
    {
        $teacher = $this->teacher();

        $response = $this->actingAs($teacher)->postJson(route('question-attachments.store'), [
            'kind' => 'image',
            'file' => UploadedFile::fake()->image('../../diagram <script>.png', 400, 300),
        ]);

        $response->assertCreated()->assertJsonStructure(['id', 'url', 'name', 'is_image']);

        $attachment = QuestionAttachment::firstOrFail();

        $this->assertSame($teacher->id, $attachment->uploaded_by);
        $this->assertNull($attachment->question_id);
        $this->assertSame('image/png', $attachment->mime_type);
        Storage::disk('local')->assertExists($attachment->path);

        // The stored name is generated, never taken from the client.
        $this->assertStringStartsWith('question-attachments/', $attachment->path);
        $this->assertStringNotContainsString('diagram', $attachment->path);
        $this->assertStringNotContainsString('..', $attachment->path);
        $this->assertStringNotContainsString('<', $attachment->original_name);
        $this->assertStringNotContainsString('/', $attachment->original_name);

        // Storage details are not exposed to the browser.
        $response->assertJsonMissingPath('path')->assertJsonMissingPath('disk');
    }

    public function test_invalid_image_uploads_are_rejected(): void
    {
        $teacher = $this->teacher();

        $invalid = [
            'a PHP script' => UploadedFile::fake()->create('shell.php', 10, 'application/x-php'),
            // A real temp file, so the type is sniffed from its bytes exactly as in production
            // (Laravel's fake files report a MIME type derived from the file name instead).
            'a script renamed to .png' => $this->realUpload('shell.png', '<?php echo "owned";', 'image/png'),
            'HTML renamed to .jpg' => $this->realUpload('page.jpg', '<html><script>alert(1)</script></html>', 'image/jpeg'),
            'an SVG' => UploadedFile::fake()->createWithContent('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'a PDF sent as a question image' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
            'an oversized image' => UploadedFile::fake()->image('huge.jpg')->size(5000),
        ];

        foreach ($invalid as $label => $file) {
            $this->actingAs($teacher)
                ->postJson(route('question-attachments.store'), ['kind' => 'image', 'file' => $file])
                ->assertJsonValidationErrors('file');

            $this->assertSame(0, QuestionAttachment::count(), "Expected {$label} to be rejected.");
        }

        $this->actingAs($teacher)
            ->postJson(route('question-attachments.store'), ['kind' => 'image'])
            ->assertJsonValidationErrors('file');

        $this->actingAs($teacher)
            ->postJson(route('question-attachments.store'), ['kind' => 'avatar', 'file' => UploadedFile::fake()->image('a.png')])
            ->assertJsonValidationErrors('kind');

        $this->assertSame(0, QuestionAttachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function realUpload(string $clientName, string $contents, string $clientMime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $clientName, $clientMime, null, true);
    }

    public function test_students_and_guests_cannot_upload(): void
    {
        $file = ['kind' => 'image', 'file' => UploadedFile::fake()->image('a.png')];

        $this->postJson(route('question-attachments.store'), $file)->assertUnauthorized();
        $this->actingAs($this->student())->postJson(route('question-attachments.store'), $file)->assertForbidden();

        $this->assertSame(0, QuestionAttachment::count());
    }

    public function test_uploads_are_attached_when_the_question_is_saved_and_removed_when_dropped(): void
    {
        $teacher = $this->teacher();
        $chapter = Chapter::factory()->create();

        $first = $this->actingAs($teacher)->postJson(route('question-attachments.store'), ['kind' => 'image', 'file' => UploadedFile::fake()->image('a.png')])->json('id');
        $second = $this->actingAs($teacher)->postJson(route('question-attachments.store'), ['kind' => 'reference', 'file' => UploadedFile::fake()->create('scheme.pdf', 50, 'application/pdf')])->json('id');

        $this->actingAs($teacher)->post(route('questions.store'), $this->mcqPayload($chapter, ['attachment_ids' => [$first, $second]]));
        $question = Question::firstOrFail();
        $this->assertSame([$first, $second], $question->attachments->pluck('id')->all());

        $path = QuestionAttachment::find($second)->path;

        $this->actingAs($teacher)->put(route('questions.update', $question), $this->mcqPayload($chapter, ['attachment_ids' => [$first]]));

        $this->assertSame([$first], $question->refresh()->attachments->pluck('id')->all());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_a_user_cannot_claim_someone_elses_upload_or_steal_an_attached_file(): void
    {
        $owner = $this->teacher();
        $thief = $this->teacher();
        $chapter = Chapter::factory()->create();

        $loose = $this->actingAs($owner)->postJson(route('question-attachments.store'), ['kind' => 'image', 'file' => UploadedFile::fake()->image('a.png')])->json('id');
        $attached = $this->actingAs($owner)->postJson(route('question-attachments.store'), ['kind' => 'image', 'file' => UploadedFile::fake()->image('b.png')])->json('id');
        $this->actingAs($owner)->post(route('questions.store'), $this->mcqPayload($chapter, ['attachment_ids' => [$attached]]));
        $ownersQuestion = Question::firstOrFail();

        $this->actingAs($thief)->post(route('questions.store'), $this->mcqPayload($chapter, ['attachment_ids' => [$loose, $attached]]));
        $thiefsQuestion = Question::where('created_by', $thief->id)->firstOrFail();

        $this->assertCount(0, $thiefsQuestion->attachments);
        $this->assertNull(QuestionAttachment::find($loose)->question_id);
        $this->assertSame($ownersQuestion->id, QuestionAttachment::find($attached)->question_id);
    }

    public function test_files_are_only_served_to_users_who_may_see_the_question(): void
    {
        $author = $this->teacher();
        $other = $this->teacher();
        $admin = $this->admin();
        $student = $this->student();
        $chapter = Chapter::factory()->create();

        $id = $this->actingAs($author)->postJson(route('question-attachments.store'), ['kind' => 'image', 'file' => UploadedFile::fake()->image('a.png')])->json('id');
        $url = route('question-attachments.show', $id);

        // Not attached yet: only the uploader.
        $this->actingAs($author)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($other)->get($url)->assertForbidden();

        $this->actingAs($author)->post(route('questions.store'), $this->mcqPayload($chapter, ['attachment_ids' => [$id]]));
        $question = Question::firstOrFail();

        // Attached to a private draft.
        $this->actingAs($author)->get($url)->assertOk();
        $this->actingAs($admin)->get($url)->assertOk();
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($student)->get($url)->assertForbidden();
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));

        // Once published, other teachers may see it; students still may not.
        $question->forceFill(['status' => 'approved'])->save();
        $this->actingAs($other)->get($url)->assertOk();
        $this->actingAs($student)->get($url)->assertForbidden();
    }

    public function test_orphaned_uploads_are_pruned(): void
    {
        $teacher = $this->teacher();

        $old = $this->actingAs($teacher)->postJson(route('question-attachments.store'), ['kind' => 'image', 'file' => UploadedFile::fake()->image('old.png')])->json('id');
        $fresh = $this->actingAs($teacher)->postJson(route('question-attachments.store'), ['kind' => 'image', 'file' => UploadedFile::fake()->image('new.png')])->json('id');
        QuestionAttachment::whereKey($old)->update(['created_at' => now()->subDays(3)]);
        $oldPath = QuestionAttachment::find($old)->path;

        $this->artisan('examcare:prune-attachments')->assertSuccessful();

        $this->assertNull(QuestionAttachment::find($old));
        $this->assertNotNull(QuestionAttachment::find($fresh));
        Storage::disk('local')->assertMissing($oldPath);
    }
}
