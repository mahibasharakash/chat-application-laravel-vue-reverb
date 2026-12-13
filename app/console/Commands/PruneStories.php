<?php

namespace App\Console\Commands;

use App\Models\Story;
use Illuminate\Console\Command;

class PruneStories extends Command
{
    protected $signature = 'stories:prune';

    protected $description = 'Delete expired stories and their photo/video files';

    public function handle(): int
    {
        $this->info('Deleted ' . Story::pruneExpired() . ' expired stories.');

        return self::SUCCESS;
    }
}
