<?php

namespace App\Console\Commands;

use App\Services\Approvals\ApprovalEngine;
use Illuminate\Console\Command;

class ApprovalsSla extends Command
{
    protected $signature = 'approvals:sla';

    protected $description = 'Escalate steps that have passed their deadline and re-check which steps have nobody who can act.';

    public function handle(ApprovalEngine $engine): int
    {
        $this->info('Escalated ' . $engine->escalateOverdue() . ' overdue step(s).');
        $this->info('Updated ' . $engine->refreshApproverFlags() . ' "no approver" flag(s).');

        return self::SUCCESS;
    }
}
