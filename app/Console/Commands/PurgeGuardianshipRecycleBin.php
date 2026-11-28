<?php

namespace App\Console\Commands;

use App\Services\GuardianshipRecordEraser;
use Illuminate\Console\Command;

class PurgeGuardianshipRecycleBin extends Command
{
    protected $signature = 'guardianship:purge-trash {--days= : Erase records trashed longer ago than this many days (default 30)}';

    protected $description = 'Permanently erase Guardianship records (and their photos and documents) that have been in the recycle bin past the retention period.';

    public function handle(GuardianshipRecordEraser $eraser): int
    {
        $days = (int) ($this->option('days') ?: GuardianshipRecordEraser::RETENTION_DAYS);

        $count = $eraser->purgeExpired(max(1, $days));

        $this->info("Erased {$count} expired Guardianship record(s).");

        return self::SUCCESS;
    }
}
