<?php

namespace App\Console\Commands;

use App\Services\NikahRecordEraser;
use Illuminate\Console\Command;

class PurgeNikahRecycleBin extends Command
{
    protected $signature = 'nikah:purge-trash {--days= : Erase records trashed longer ago than this many days (default 30)}';

    protected $description = 'Permanently erase Nikah records (and their photos) that have been in the recycle bin past the retention period.';

    public function handle(NikahRecordEraser $eraser): int
    {
        $days = (int) ($this->option('days') ?: NikahRecordEraser::RETENTION_DAYS);

        $count = $eraser->purgeExpired(max(1, $days));

        $this->info("Erased {$count} expired Nikah record(s).");

        return self::SUCCESS;
    }
}
