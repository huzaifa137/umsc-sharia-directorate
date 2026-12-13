<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Services\AccessControl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The three lines each application controller needs:
 *
 *   $payment = PaymentGate::claim($request, 'divorce');          // after validation, before saving anything
 *   if ($payment instanceof JsonResponse) return $payment;       // 402: not paid / already used
 *   ...create the record...  PaymentGate::attach($payment, $application);   // on success
 *   ...catch...              PaymentGate::release($payment);                // if saving failed
 *
 * When payment is switched off for the service (or the fee is below the minimum) claim() returns null
 * and attach()/release() do nothing, so the application flow is exactly what it was before.
 */
class PaymentGate
{
    public static function claim(Request $request, string $module): Payment|JsonResponse|null
    {
        $service = PaymentService::make();

        if (! $service->isRequired($module)) {
            return null;
        }

        $user = AccessControl::user();

        try {
            if (! $user) {
                throw new PaymentException('Your session has expired. Please sign in again.', 'payment_required', 401);
            }

            return $service->claim($request->input('payment_reference'), $module, $user);
        } catch (PaymentException $e) {
            return response()->json([
                'success' => false,
                'code' => $e->errorCode(),
                'message' => $e->getMessage(),
            ], $e->httpStatus());
        }
    }

    public static function attach(?Payment $payment, Model $application): void
    {
        if ($payment) {
            PaymentService::make()->attach($payment, $application);
        }
    }

    public static function release(?Payment $payment): void
    {
        if ($payment) {
            PaymentService::make()->release($payment);
        }
    }
}
