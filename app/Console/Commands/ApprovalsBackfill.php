<?php

namespace App\Console\Commands;

use App\Services\Approvals\ApprovalEngine;
use App\Services\Approvals\ModuleRegistry;
use Illuminate\Console\Command;

class ApprovalsBackfill extends Command
{
    protected $signature = 'approvals:backfill {--module= : Only this module} {--dry-run : Count, do not submit}';

    protected $description = 'Submit pending records that are not in an approval chain yet (records pending from before the workflow was switched on).';

    public function handle(ModuleRegistry $modules, ApprovalEngine $engine): int
    {
        $total = 0;

        foreach ($modules->keys() as $module) {
            if ($this->option('module') && $this->option('module') !== $module) {
                continue;
            }
            if (!$engine->workflowFor($module)) {
                $this->line("{$module}: no active workflow, skipped.");
                continue;
            }

            $class = $modules->get($module)['model'];
            $n = 0;

            $class::query()
                ->whereIn('status', ['submitted', 'pending'])
                ->whereNotExists(fn ($q) => $q->selectRaw(1)->from('approval_requests')
                    ->whereColumn('approval_requests.approvable_id', (new $class)->getTable() . '.id')
                    ->where('approval_requests.approvable_type', $class))
                ->orderBy('id')
                ->chunkById(200, function ($records) use ($engine, &$n) {
                    foreach ($records as $record) {
                        if (!$this->option('dry-run')) {
                            $engine->submit($record);
                        }
                        $n++;
                    }
                });

            $this->info(($this->option('dry-run') ? 'Would submit ' : 'Submitted ') . "{$n} pending {$module} record(s).");
            $total += $n;
        }

        $this->line("Total: {$total}");

        return self::SUCCESS;
    }
}
