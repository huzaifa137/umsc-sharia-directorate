<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentSetting;
use App\Services\AccessControl;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use App\Services\Payments\Umsc360Client;
use App\Services\Payments\Umsc360Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Two audiences:
 *  - any officer who lodges applications: start a payment, watch it, recover one they already paid
 *  - the Director / full-access staff: wallet, collections, fees and withdrawals (payments.* permissions)
 */
class PaymentController extends Controller
{
    /* ============================================================
     * Officer side: paying for an application
     * ============================================================ */

    public function initiate(Request $request): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'module' => ['required', Rule::in(array_keys(PaymentSetting::MODULES))],
            'payer_name' => ['required', 'string', 'min:2', 'max:100'],
            'phone_number' => ['required', 'string', 'max:20'],
        ], [
            'payer_name.required' => 'Enter the name of the person paying.',
            'phone_number.required' => 'Enter the mobile money number that will pay.',
        ])->validate();

        $user = AccessControl::user();
        if (! $user || ! AccessControl::can($data['module'] . '.create')) {
            return response()->json(['success' => false, 'message' => 'You do not have permission to lodge this kind of application.'], 403);
        }

        try {
            $payment = PaymentService::make()->start($user, $data['module'], $data['payer_name'], $data['phone_number']);
        } catch (PaymentException $e) {
            return response()->json(['success' => false, 'code' => $e->errorCode(), 'message' => $e->getMessage()], $e->httpStatus());
        }

        return response()->json(['success' => true, 'payment' => $payment->toPublic()]);
    }

    /** Polled by the payment dialog every few seconds. */
    public function status(string $reference): JsonResponse
    {
        $payment = Payment::where('reference', $reference)->first();
        $user = AccessControl::user();

        if (! $payment || ! $user || ((int) $payment->initiated_by !== (int) $user->id && ! AccessControl::can('payments.view'))) {
            return response()->json(['success' => false, 'message' => 'Payment not found.'], 404);
        }

        $payment = PaymentService::make()->refresh($payment);

        return response()->json(['success' => true, 'payment' => $payment->toPublic()]);
    }

    /** A verified payment this officer has not used yet (page closed after paying, failed save ...). */
    public function unclaimed(Request $request): JsonResponse
    {
        $module = (string) $request->query('module');
        $user = AccessControl::user();

        if (! $user || ! array_key_exists($module, PaymentSetting::MODULES)) {
            return response()->json(['success' => true, 'payment' => null]);
        }

        $payment = PaymentService::make()->unclaimedFor($user, $module);

        return response()->json(['success' => true, 'payment' => $payment?->toPublic()]);
    }

    /* ============================================================
     * Administration: dashboard, wallet, fees, withdrawals
     * ============================================================ */

    public function index(Request $request)
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($request->query('status'), ['pending', 'success', 'failed'], true) ? $request->query('status') : '',
            'module' => array_key_exists((string) $request->query('module'), PaymentSetting::MODULES) ? $request->query('module') : '',
            'date_from' => $this->dateOrNull($request->query('date_from')),
            'date_to' => $this->dateOrNull($request->query('date_to')),
        ];

        $query = Payment::query()->with('initiator:id,firstname,lastname')
            ->when($filters['status'], fn ($q, $v) => $q->where('status', $v))
            ->when($filters['module'], fn ($q, $v) => $q->where('module', $v))
            ->when($filters['date_from'], fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['date_to'], fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $term = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']) . '%';
                $q->where(fn ($w) => $w->where('reference', 'like', $term)->orWhere('external_reference', 'like', $term)
                    ->orWhere('payer_name', 'like', $term)->orWhere('phone_number', 'like', $term)
                    ->orWhere('application_id', 'like', $term));
            });

        $payments = $query->latest('id')->paginate(15)->withQueryString();

        $paid = Payment::where('status', Payment::SUCCESS);
        $stats = [
            'collected' => (int) (clone $paid)->sum('amount'),
            'today' => (int) (clone $paid)->whereDate('paid_at', today())->sum('amount'),
            'successful' => (clone $paid)->count(),
            'pending' => Payment::where('status', Payment::PENDING)->count(),
            'failed' => Payment::where('status', Payment::FAILED)->count(),
            'unused' => Payment::where('status', Payment::SUCCESS)->whereNull('consumed_at')->count(),
        ];

        $settings = PaymentSetting::all()->keyBy('module');

        return view('payments.index', [
            'payments' => $payments,
            'filters' => $filters,
            'stats' => $stats,
            'settings' => $settings,
            'modules' => PaymentSetting::MODULES,
            'configured' => (new Umsc360Client())->isConfigured(),
            'canManage' => AccessControl::can('payments.manage'),
            'canWithdraw' => AccessControl::can('payments.withdraw'),
        ]);
    }

    public function wallet(): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'wallet' => (new Umsc360Client())->wallet()]);
        } catch (Umsc360Exception $e) {
            return $this->apiFailure($e);
        }
    }

    public function withdrawals(): JsonResponse
    {
        try {
            $list = (new Umsc360Client())->transactions(['kind' => 'withdrawal', 'limit' => 50]);

            return response()->json(['success' => true, 'withdrawals' => $list['results'] ?? [], 'count' => $list['count'] ?? 0]);
        } catch (Umsc360Exception $e) {
            return $this->apiFailure($e);
        }
    }

    /** Ask UMSC360 about a pending collection right now (for payments stuck in "pending"). */
    public function recheck(Payment $payment): JsonResponse
    {
        $payment = PaymentService::make()->refresh($payment, true);

        return response()->json(['success' => true, 'payment' => $payment->toPublic()]);
    }

    public function saveSettings(Request $request)
    {
        $modules = array_keys(PaymentSetting::MODULES);

        $validator = Validator::make($request->all(), [
            'settings' => ['required', 'array'],
            'settings.*.amount' => ['required', 'integer', 'min:' . PaymentSetting::MIN_AMOUNT, 'max:50000000'],
            'settings.*.enabled' => ['nullable', 'boolean'],
        ], [
            'settings.*.amount.min' => 'Each fee must be at least UGX ' . number_format(PaymentSetting::MIN_AMOUNT) . '.',
            'settings.*.amount.max' => 'A fee cannot be more than UGX 50,000,000.',
            'settings.*.amount.integer' => 'Fees must be whole numbers of shillings.',
        ]);

        if ($validator->fails()) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422)
                : back()->withErrors($validator)->withInput();
        }

        $old = [];
        $new = [];
        foreach ($modules as $module) {
            $row = $request->input("settings.{$module}");
            if (! is_array($row)) {
                continue;
            }

            $setting = PaymentSetting::firstOrNew(['module' => $module]);
            $old[$module] = ['amount' => $setting->amount, 'enabled' => (bool) $setting->enabled];
            $setting->fill([
                'amount' => (int) $row['amount'],
                'enabled' => (bool) ($row['enabled'] ?? false),
                'updated_by' => AccessControl::user()?->id,
            ])->save();
            $new[$module] = ['amount' => $setting->amount, 'enabled' => $setting->enabled];
        }

        Helper::auditTrail('payment.fees_changed', 'PaymentSetting', null, 'success', $old, $new, 'Application fees updated');

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'Fees saved.'])
            : redirect()->route('payments.index', ['tab' => 'fees'])->with('status', 'Fees saved.');
    }

    public function withdraw(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => ['required', 'integer', 'min:1000000'],
            'method' => ['required', Rule::in(['mobile', 'bank'])],
            'phone_number' => ['required_if:method,mobile', 'nullable', 'string', 'max:20'],
            'bank_details' => ['required_if:method,bank', 'nullable', 'array'],
            'bank_details.bank_name' => ['required_if:method,bank', 'nullable', 'string', 'max:100'],
            'bank_details.account_name' => ['required_if:method,bank', 'nullable', 'string', 'max:100'],
            'bank_details.account_number' => ['required_if:method,bank', 'nullable', 'string', 'max:50'],
            'bank_details.branch' => ['nullable', 'string', 'max:100'],
            'bank_details.swift_code' => ['nullable', 'string', 'max:20'],
            'narration' => ['nullable', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ], [
            'amount.min' => 'The minimum withdrawal is UGX 1,000,000.',
            'password.required' => 'Enter your password to confirm this withdrawal.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $user = AccessControl::user();
        if (! $user || ! Hash::check((string) $request->input('password'), (string) $user->password)) {
            Helper::auditTrail('payment.withdraw_denied', 'Payment', null, 'fail', null, ['amount' => (int) $request->input('amount')], 'Withdrawal blocked: wrong password');

            return response()->json(['success' => false, 'message' => 'That password is not correct.', 'errors' => ['password' => ['That password is not correct.']]], 422);
        }

        $payload = [
            'amount' => (int) $request->input('amount'),
            'method' => $request->input('method'),
            'external_reference' => 'UMSC-WD-' . now()->format('ymdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)),
        ];

        if (filled($request->input('narration'))) {
            $payload['narration'] = trim((string) $request->input('narration'));
        }

        if ($payload['method'] === 'mobile') {
            $phone = Umsc360Client::normalizePhone($request->input('phone_number'));
            if (! $phone) {
                return response()->json(['success' => false, 'message' => 'Enter a valid Airtel or MTN number.', 'errors' => ['phone_number' => ['Enter a valid Airtel or MTN number.']]], 422);
            }
            $payload['phone_number'] = $phone['phone'];
        } else {
            $payload['bank_details'] = array_filter(
                $request->only('bank_details')['bank_details'] ?? [],
                fn ($v) => filled($v)
            );
        }

        try {
            $result = (new Umsc360Client())->initiateWithdraw($payload);
        } catch (Umsc360Exception $e) {
            Helper::auditTrail('payment.withdraw_failed', 'Payment', null, 'fail', null, ['amount' => $payload['amount'], 'method' => $payload['method']], 'Withdrawal request failed: ' . $e->errorCode());

            return $this->apiFailure($e);
        }

        Helper::auditTrail('payment.withdraw_requested', 'Payment', null, 'success', null,
            ['amount' => $payload['amount'], 'method' => $payload['method'], 'reference' => $result['reference'] ?? null],
            'Withdrawal of UGX ' . number_format($payload['amount']) . ' requested (' . $payload['method'] . '), awaiting UMSC360 approval');

        return response()->json(['success' => true, 'withdrawal' => $result]);
    }

    /* ============================================================ helpers */

    private function apiFailure(Umsc360Exception $e): JsonResponse
    {
        $status = $e->isTransient() ? 503 : ($e->httpStatus() ?: 422);
        $message = match ($e->errorCode()) {
            'not_configured' => 'Payments are not configured: set UMSC360_KEY in .env.',
            'unauthorized' => 'The payment key was rejected by UMSC360.',
            'connection_failed' => 'Could not reach UMSC360. Try again shortly.',
            default => $e->getMessage() ?: 'The payment service refused the request.',
        };

        return response()->json([
            'success' => false,
            'code' => $e->errorCode(),
            'message' => $message,
            'available_balance' => $e->errorPayload()['available_balance'] ?? null,
        ], $status >= 400 && $status < 600 ? $status : 422);
    }

    private function dateOrNull($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
