<?php

namespace App\Console\Commands;

use App\Models\Approval\ApprovalRequest;
use App\Services\Approvals\ApprovalEngine;
use Illuminate\Console\Command;

class ApprovalsVerify extends Command
{
    protected $signature = 'approvals:verify';

    protected $description = 'Check the tamper-evident hash chain of every approval trail. Exits with an error if any trail was altered.';

    public function handle(ApprovalEngine $engine): int
    {
        $bad = 0;
        $n = 0;

        ApprovalRequest::orderBy('id')->chunkById(200, function ($rows) use ($engine, &$bad, &$n) {
            foreach ($rows as $r) {
                $n++;
                $res = $engine->verifyChain($r);
                if (!$res['valid']) {
                    $bad++;
                    $this->error("{$r->reference}: trail broken" . ($res['broken_at'] ? " at entry #{$res['broken_at']}" : ' (last entry missing)'));
                }
            }
        });

        $bad ? $this->error("{$bad} of {$n} trail(s) failed verification.") : $this->info("All {$n} trail(s) verified.");

        return $bad ? self::FAILURE : self::SUCCESS;
    }
}
