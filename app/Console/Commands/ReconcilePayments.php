<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;

/**
 * UMSC360 has no webhook, so a payment whose browser tab was closed would stay "pending" forever.
 * This asks the provider about every unfinished payment so it still ends up success or failed
 * (and a verified payment can then be recovered from the application form).
 */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--minutes=1440 : Only look at payments started within this many minutes}';

    protected $description = 'Refresh the status of pending UMSC360 payments';

    public function handle(): int
    {
        $service = PaymentService::make();
        $count = 0;

        Payment::where('status', Payment::PENDING)
            ->where('created_at', '>=', now()->subMinutes((int) $this->option('minutes')))
            ->orderBy('id')->each(function (Payment $payment) use ($service, &$count) {
                $service->refresh($payment, true);
                $count++;
            });

        $this->info("Checked {$count} pending payment(s).");

        return self::SUCCESS;
    }
}
