<?php

namespace App\Services\Payments;

use App\Http\Controllers\Helper;
use App\Models\Payment;
use App\Models\PaymentSetting;
use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Everything about taking money for an application:
 *   start()   ask UMSC360 to send a mobile money prompt to the payer
 *   refresh() ask UMSC360 where it stands (the API has no webhook: we poll)
 *   claim()   an application takes ONE verified payment, once
 *   attach()  / release()  link the payment to the application it paid for, or give it back
 *
 * The amount always comes from payment_settings, never from the browser.
 */
class PaymentService
{
    /** Do not call the API more than once per this many seconds for the same payment. */
    private const MIN_POLL_GAP = 3;

    public function __construct(private Umsc360Client $api)
    {
    }

    public static function make(): self
    {
        return new self(new Umsc360Client());
    }

    public function api(): Umsc360Client
    {
        return $this->api;
    }

    /* ------------------------------------------------------------------ fees */

    public function setting(string $module): ?PaymentSetting
    {
        return PaymentSetting::forModule($module);
    }

    public function isRequired(string $module): bool
    {
        return (bool) $this->setting($module)?->isRequired();
    }

    public function fee(string $module): int
    {
        return (int) ($this->setting($module)?->amount ?? 0);
    }

    /* ----------------------------------------------------------------- start */

    public function start(User $user, string $module, string $payerName, string $rawPhone): Payment
    {
        $setting = $this->setting($module);
        if (! $setting || ! $setting->isRequired()) {
            throw new PaymentException('Payment is not required for this service.', 'payment_not_required');
        }

        $phone = Umsc360Client::normalizePhone($rawPhone);
        if (! $phone) {
            throw new PaymentException('Enter a valid Airtel (070, 074, 075, 020) or MTN (076, 077, 078, 079) number.', 'invalid_phone_number');
        }

        // Double-click / retry protection: a prompt for this officer, service and number is already waiting.
        $existing = Payment::where('initiated_by', $user->id)->where('module', $module)
            ->where('phone_number', $phone['phone'])->where('status', Payment::PENDING)
            ->whereNotNull('reference')->where('created_at', '>=', now()->subMinutes(6))->latest('id')->first();
        if ($existing) {
            return $existing;
        }

        $label = PaymentSetting::MODULES[$module] ?? ucfirst($module);
        $payerName = Str::limit(trim($payerName), 100, '');

        $payment = Payment::create([
            'external_reference' => 'UMSC-' . strtoupper($module) . '-' . now()->format('ymdHis') . '-' . strtoupper(Str::random(6)),
            'module' => $module,
            'payer_name' => $payerName,
            'phone_number' => $phone['phone'],
            'network' => $phone['network'],
            'amount' => $setting->amount,
            'currency' => 'UGX',
            'note' => $label . ' application fee',
            'status' => Payment::PENDING,
            'initiated_by' => $user->id,
            'officer_region' => $user->region ?? null,
            'officer_district' => $user->district ?? null,
            'officer_county' => $user->county ?? null,
        ]);

        $payload = [
            'payer_name' => $payment->payer_name,
            'phone_number' => $payment->phone_number,
            'amount' => (int) $payment->amount,
            'note' => $payment->note,
            'external_reference' => $payment->external_reference,
        ];

        try {
            $data = $this->api->initiateCollection($payload);
        } catch (Umsc360Exception $e) {
            $data = $this->recoverInitiation($payment, $e);
        }

        $this->apply($payment, $data);

        Helper::auditTrail('payment.initiated', 'Payment', $payment->id, 'success', null,
            ['module' => $module, 'amount' => $payment->amount, 'reference' => $payment->reference],
            "Payment prompt sent for a {$label} application ({$payment->network})");

        return $payment->refresh();
    }

    /**
     * initiate_collection failed. If the outcome is unknown (timeout / 5xx) look the collection up by our own
     * external reference before giving up, exactly as the guide says. A duplicate means it already exists.
     */
    private function recoverInitiation(Payment $payment, Umsc360Exception $e): array
    {
        if ($e->errorCode() === 'duplicate_external_reference' || $e->isTransient()) {
            $found = $this->findByExternalReference($payment->external_reference);
            if ($found) {
                return $found;
            }
        }

        $payment->forceFill([
            'status' => Payment::FAILED,
            'failure_code' => substr($e->errorCode(), 0, 80),
            'failure_reason' => substr($e->getMessage(), 0, 255),
        ])->save();

        report($e);

        throw new PaymentException($this->friendlyApiError($e), 'initiation_failed', $e->isTransient() ? 503 : 422);
    }

    private function findByExternalReference(string $externalReference): ?array
    {
        try {
            $list = $this->api->transactions(['kind' => 'collection', 'search' => $externalReference, 'limit' => 5]);
        } catch (Umsc360Exception) {
            return null;
        }

        foreach ($list['results'] ?? [] as $row) {
            if (($row['external_reference'] ?? null) === $externalReference) {
                return $row;
            }
        }

        return null;
    }

    private function friendlyApiError(Umsc360Exception $e): string
    {
        return match ($e->errorCode()) {
            'invalid_phone_number' => 'That is not a valid Airtel or MTN number.',
            'amount_too_low', 'invalid_amount' => 'The fee set for this service is not accepted by the payment provider. Please contact the Director.',
            'unauthorized', 'not_configured' => 'Payments are not set up correctly. Please contact the administrator.',
            default => $e->isTransient()
                ? 'The payment service could not be reached. Nothing was charged. Please try again in a moment.'
                : ($e->getMessage() ?: 'The payment could not be started.'),
        };
    }

    /* --------------------------------------------------------------- refresh */

    /** Bring a pending payment up to date. Safe to call often: it rate-limits itself unless $force. */
    public function refresh(Payment $payment, bool $force = false): Payment
    {
        if ($payment->isFinal()) {
            return $payment;
        }

        if (! $force && $payment->last_checked_at && $payment->last_checked_at->gt(now()->subSeconds(self::MIN_POLL_GAP))) {
            return $payment;
        }

        try {
            if ($payment->reference) {
                $data = $this->api->status($payment->reference);
            } else {
                // Initiation outcome was never recorded: find it by our own reference.
                $data = $this->findByExternalReference($payment->external_reference);
                if (! $data) {
                    $payment->forceFill(['last_checked_at' => now()])->save();

                    if ($payment->created_at->lt(now()->subMinutes(10))) {
                        $payment->forceFill(['status' => Payment::FAILED, 'failure_code' => 'NOT_CREATED', 'failure_reason' => 'The payment request never reached the provider.'])->save();
                    }

                    return $payment;
                }
            }
        } catch (Umsc360Exception $e) {
            // Unknown right now (network, 5xx, 404 for a brand-new reference): stay pending and let the caller poll again.
            $payment->forceFill(['last_checked_at' => now()])->save();
            if (! $e->isTransient() && $e->errorCode() !== 'not_found') {
                report($e);
            }

            return $payment;
        }

        $this->apply($payment, $data);

        return $payment->refresh();
    }

    /** Copy the provider's view of a collection onto our row. */
    private function apply(Payment $payment, array $d): void
    {
        $status = (string) ($d['status'] ?? $payment->status);
        $fill = [
            'reference' => $d['reference'] ?? $payment->reference,
            'network' => $d['network'] ?? $payment->network,
            'prompt_sent' => $d['prompt_sent'] ?? $payment->prompt_sent,
            'provider_transaction_id' => $d['provider_transaction_id'] ?? $payment->provider_transaction_id,
            'last_checked_at' => now(),
        ];

        if (in_array($status, [Payment::PENDING, Payment::SUCCESS, Payment::FAILED], true)) {
            $fill['status'] = $status;
        }

        // Never mark something paid if the provider took a different amount than we asked for.
        if ($status === Payment::SUCCESS && isset($d['amount']) && (int) $d['amount'] !== (int) $payment->amount) {
            $fill['status'] = Payment::FAILED;
            $fill['failure_code'] = 'AMOUNT_MISMATCH';
            $fill['failure_reason'] = 'The amount received did not match the fee.';
            report(new \RuntimeException("Payment {$payment->id}: provider amount {$d['amount']} != expected {$payment->amount}"));
        } elseif ($status === Payment::FAILED) {
            $fill['failure_code'] = $d['failure_code'] ?? $payment->failure_code;
            $fill['failure_reason'] = $d['failure_reason'] ?? $payment->failure_reason;
        }

        $wasPaid = $payment->isPaid();
        if (($fill['status'] ?? null) === Payment::SUCCESS && ! $payment->paid_at) {
            $fill['paid_at'] = now();
        }

        $payment->forceFill($fill)->save();

        if (! $wasPaid && $payment->isPaid()) {
            Helper::auditTrail('payment.received', 'Payment', $payment->id, 'success', null,
                ['module' => $payment->module, 'amount' => $payment->amount, 'reference' => $payment->reference],
                "Payment of UGX {$payment->amount} received for a {$payment->moduleLabel()} application");
        }
    }

    /* ----------------------------------------------------------------- claim */

    /**
     * The application being lodged takes this payment. It must be: this officer's, for this service, verified
     * with UMSC360 right now, recent enough, and not yet used. Throws PaymentException otherwise.
     */
    public function claim(?string $reference, string $module, User $user): Payment
    {
        $reference = trim((string) $reference);
        if ($reference === '') {
            throw new PaymentException('Payment is required before this application can be submitted.', 'payment_required', 402);
        }

        $payment = Payment::where('reference', $reference)->first();

        if (! $payment || $payment->module !== $module || (int) $payment->initiated_by !== (int) $user->id) {
            throw new PaymentException('That payment cannot be used for this application. Please pay again.', 'payment_invalid', 402);
        }

        if ($payment->consumed_at) {
            throw new PaymentException('That payment has already been used for another application.', 'payment_used', 402);
        }

        if (! $payment->isPaid()) {
            $payment = $this->refresh($payment, true);   // never trust our own copy: ask the provider
        }

        if (! $payment->isPaid()) {
            throw new PaymentException(
                $payment->status === Payment::FAILED
                    ? 'That payment did not go through. Please pay again.'
                    : 'The payment has not been confirmed yet. Approve the prompt on the phone, then try again.',
                'payment_not_confirmed', 402
            );
        }

        $hours = (int) config('services.umsc360.claim_hours', 72);
        if ($payment->paid_at && $payment->paid_at->lt(now()->subHours($hours))) {
            throw new PaymentException('That payment is too old to be used. Please contact the Director to resolve it.', 'payment_expired', 402);
        }

        // Atomic: only one request can flip consumed_at from NULL.
        $won = DB::transaction(function () use ($payment) {
            return Payment::whereKey($payment->id)->whereNull('consumed_at')->update(['consumed_at' => now()]) === 1;
        });

        if (! $won) {
            throw new PaymentException('That payment has already been used for another application.', 'payment_used', 402);
        }

        return $payment->refresh();
    }

    /** The application was created: record which one the money paid for. */
    public function attach(Payment $payment, Model $application): void
    {
        try {
            $payment->forceFill([
                'payable_type' => $application::class,
                'payable_id' => $application->getKey(),
                'application_id' => $application->application_id ?? null,
            ])->save();

            Helper::auditTrail('payment.applied', 'Payment', $payment->id, 'success', null,
                ['application_id' => $application->application_id ?? null, 'module' => $payment->module],
                'Payment ' . $payment->reference . ' applied to ' . ($application->application_id ?? ('#' . $application->getKey())));
        } catch (Throwable $e) {
            report($e);   // the money is already tied up by consumed_at; do not fail the officer's submission over a log line
        }
    }

    /** Saving the application failed: give the payment back so the officer can retry without paying twice. */
    public function release(Payment $payment): void
    {
        try {
            Payment::whereKey($payment->id)->whereNull('payable_id')->update(['consumed_at' => null]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A verified payment this officer has not used yet (e.g. the page was closed after paying). */
    public function unclaimedFor(User $user, string $module): ?Payment
    {
        $hours = (int) config('services.umsc360.claim_hours', 72);

        return Payment::where('initiated_by', $user->id)->where('module', $module)
            ->where('status', Payment::SUCCESS)->whereNull('consumed_at')
            ->where('paid_at', '>=', now()->subHours($hours))
            ->latest('paid_at')->first();
    }

    public static function currentUser(): ?User
    {
        return AccessControl::user();
    }
}
