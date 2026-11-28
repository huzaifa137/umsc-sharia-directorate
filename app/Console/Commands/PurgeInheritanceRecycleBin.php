<?php

namespace App\Console\Commands;

use App\Services\InheritanceRecordEraser;
use Illuminate\Console\Command;

class PurgeInheritanceRecycleBin extends Command
{
    protected $signature = 'inheritance:purge-trash {--days= : Erase records trashed longer ago than this many days (default 30)}';

    protected $description = 'Permanently erase Inheritance records (and their documents) that have been in the recycle bin past the retention period.';

    public function handle(InheritanceRecordEraser $eraser): int
    {
        $days = (int) ($this->option('days') ?: InheritanceRecordEraser::RETENTION_DAYS);

        $count = $eraser->purgeExpired(max(1, $days));

        $this->info("Erased {$count} expired Inheritance record(s).");

        return self::SUCCESS;
    }
}
