<?php

namespace App\Console\Commands;

use App\Models\QuestionAttachment;
use Illuminate\Console\Command;

class PruneOrphanAttachments extends Command
{
    protected $signature = 'examcare:prune-attachments';

    protected $description = 'Delete uploaded question files that were never attached to a saved question';

    public function handle(): int
    {
        $cutoff = now()->subHours((int) config('examcare.attachments.orphan_ttl_hours'));

        $count = 0;

        QuestionAttachment::query()
            ->whereNull('question_id')
            ->where('created_at', '<', $cutoff)
            ->chunkById(100, function ($attachments) use (&$count) {
                // Deleting through the model also removes the stored file.
                $attachments->each->delete();
                $count += $attachments->count();
            });

        $this->info("Removed {$count} orphaned ".str('attachment')->plural($count).'.');

        return self::SUCCESS;
    }
}
