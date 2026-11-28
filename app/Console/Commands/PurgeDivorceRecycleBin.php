<?php

namespace App\Console\Commands;

use App\Services\DivorceRecordEraser;
use Illuminate\Console\Command;

class PurgeDivorceRecycleBin extends Command
{
    protected $signature = 'divorce:purge-trash {--days= : Erase records trashed longer ago than this many days (default 30)}';

    protected $description = 'Permanently erase Divorce records (and their photos) that have been in the recycle bin past the retention period.';

    public function handle(DivorceRecordEraser $eraser): int
    {
        $days = (int) ($this->option('days') ?: DivorceRecordEraser::RETENTION_DAYS);

        $count = $eraser->purgeExpired(max(1, $days));

        $this->info("Erased {$count} expired Divorce record(s).");

        return self::SUCCESS;
    }
}
