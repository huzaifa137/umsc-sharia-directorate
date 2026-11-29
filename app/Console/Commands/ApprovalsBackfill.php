<?php

namespace App\Console\Commands;

use App\Services\Approvals\ApprovalEngine;
use App\Services\Approvals\ModuleRegistry;
use Illuminate\Console\Command;

class ApprovalsBackfill extends Command
{
    protected $signature = 'approvals:backfill {--module= : Only this module} {--dry-run : Count, do not submit}
        {--pending-only : Leave records that were already approved or rejected alone}';

    protected $description = 'Bring records that are not in an approval chain yet into it: pending ones start the chain, already approved or rejected ones become closed cases (nothing is re-decided).';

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
            $closed = 0;
            $table = (new $class)->getTable();
            $without = fn ($q) => $q->whereNotExists(fn ($x) => $x->selectRaw(1)->from('approval_requests')
                ->whereColumn('approval_requests.approvable_id', $table . '.id')
                ->where('approval_requests.approvable_type', $class));

            $without($class::query()->whereIn('status', ['submitted', 'pending']))
                ->orderBy('id')
                ->chunkById(200, function ($records) use ($engine, &$n) {
                    foreach ($records as $record) {
                        if (!$this->option('dry-run')) {
                            $engine->submit($record);
                        }
                        $n++;
                    }
                });

            if (!$this->option('pending-only')) {
                $without($class::query()->whereNotIn('status', ['submitted', 'pending']))
                    ->orderBy('id')
                    ->chunkById(200, function ($records) use ($engine, &$closed) {
                        foreach ($records as $record) {
                            if ($this->option('dry-run') || $engine->adopt($record)) {
                                $closed++;
                            }
                        }
                    });
            }

            $this->info(($this->option('dry-run') ? 'Would submit ' : 'Submitted ') . "{$n} pending and " . ($this->option('dry-run') ? 'would add ' : 'added ') . "{$closed} already-decided {$module} record(s).");
            $total += $n + $closed;
        }

        $this->line("Total: {$total}");

        return self::SUCCESS;
    }
}
