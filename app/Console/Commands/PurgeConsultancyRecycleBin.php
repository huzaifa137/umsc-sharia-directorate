<?php

namespace App\Console\Commands;

use App\Services\ConsultancyRecordEraser;
use Illuminate\Console\Command;

class PurgeConsultancyRecycleBin extends Command
{
    protected $signature = 'consultancy:purge-trash {--days= : Erase records trashed longer ago than this many days (default 30)}';

    protected $description = 'Permanently erase Consultancy records (and their photos and documents) that have been in the recycle bin past the retention period.';

    public function handle(ConsultancyRecordEraser $eraser): int
    {
        $days = (int) ($this->option('days') ?: ConsultancyRecordEraser::RETENTION_DAYS);

        $count = $eraser->purgeExpired(max(1, $days));

        $this->info("Erased {$count} expired Consultancy record(s).");

        return self::SUCCESS;
    }
}
