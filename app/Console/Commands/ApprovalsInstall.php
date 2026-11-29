<?php

namespace App\Console\Commands;

use App\Models\Approval\ApprovalWorkflow;
use App\Services\Approvals\ApprovalPermissions;
use App\Services\Approvals\WorkflowManager;
use Illuminate\Console\Command;

class ApprovalsInstall extends Command
{
    protected $signature = 'approvals:install
        {--inactive : Create the workflows switched OFF, so you can review them in the designer first}
        {--backfill : Also attach every pending record to its workflow}';

    protected $description = 'Add the approval permissions and the standard approval chain for every module. Safe to run again; existing roles and workflows are left alone.';

    public function handle(WorkflowManager $manager): int
    {
        ApprovalPermissions::install();
        $this->info('Approval permissions are in place.');

        $created = $manager->installDefaults(!$this->option('inactive'));
        $this->info($created ? 'Workflows created: ' . implode(', ', $created) . ($this->option('inactive') ? ' (switched OFF)' : '') : 'All workflows already exist.');

        if ($this->option('backfill')) {
            $this->call('approvals:backfill');
        } elseif (ApprovalWorkflow::where('is_active', true)->exists()) {
            $this->line('Run "php artisan approvals:backfill" to bring records that are already pending into the chain.');
        }

        return self::SUCCESS;
    }
}
