<?php

namespace App\Console\Commands;

use App\Services\ConvertRecordEraser;
use Illuminate\Console\Command;

class PurgeConvertRecycleBin extends Command
{
    protected $signature = 'convert:purge-trash {--days= : Erase records trashed longer ago than this many days (default 30)}';

    protected $description = 'Permanently erase Converts records (and their files) that have been in the recycle bin past the retention period.';

    public function handle(ConvertRecordEraser $eraser): int
    {
        $days = (int) ($this->option('days') ?: ConvertRecordEraser::RETENTION_DAYS);

        $count = $eraser->purgeExpired(max(1, $days));

        $this->info("Erased {$count} expired Convert record(s).");

        return self::SUCCESS;
    }
}
