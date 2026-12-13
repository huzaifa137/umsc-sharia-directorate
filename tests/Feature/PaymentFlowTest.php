<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentSetting;
use App\Models\User;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The payment lifecycle against a faked UMSC360 API: start -> poll -> claim once.
 * Like the other feature tests it needs the migrated and seeded MySQL/MariaDB database.
 */
class PaymentFlowTest extends TestCase
{
    private ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql' || ! \Illuminate\Support\Facades\Schema::hasTable('payments')) {
            $this->markTestSkipped('Needs a migrated MySQL/MariaDB database with the payments tables.');
        }

        config(['services.umsc360.key' => 'test-key', 'services.umsc360.base_url' => 'https://umsc360.test/api/department/shariah/']);
        PaymentSetting::where('module', 'nikah')->update(['enabled' => true, 'amount' => 50000]);
        $this->user = User::query()->firstOrFail();
    }

    protected function tearDown(): void
    {
        Payment::where('external_reference', 'like', 'UMSC-NIKAH-%')->where('payer_name', 'Test Payer')->delete();

        parent::tearDown();
    }

    private function fakeApi(string $status = 'success', int $amount = 50000): void
    {
        Http::fake([
            '*/initiate_collection/' => fn ($r) => Http::response(['success' => true, 'data' => [
                'kind' => 'collection', 'reference' => 'TXTEST001', 'external_reference' => $r['external_reference'],
                'network' => 'mtn', 'amount' => $r['amount'], 'status' => 'pending', 'prompt_sent' => true,
            ]], 201),
            '*/check_transaction_status/*' => Http::response(['success' => true, 'data' => [
                'kind' => 'collection', 'reference' => 'TXTEST001', 'status' => $status, 'amount' => $amount,
                'network' => 'mtn', 'provider_transaction_id' => '456', 'failure_code' => $status === 'failed' ? 'TIMEOUT' : null,
                'failure_reason' => $status === 'failed' ? 'The payer did not approve the payment in time.' : null,
            ]]),
        ]);
    }

    public function test_a_payment_can_be_claimed_exactly_once(): void
    {
        $this->fakeApi();
        $service = PaymentService::make();

        $payment = $service->start($this->user, 'nikah', 'Test Payer', '0772123456');
        $this->assertSame('pending', $payment->status);
        $this->assertSame(50000, $payment->amount, 'the fee comes from the settings, not the browser');

        $claimed = $service->claim('TXTEST001', 'nikah', $this->user);
        $this->assertTrue($claimed->isPaid());
        $this->assertNotNull($claimed->consumed_at);

        $this->expectException(PaymentException::class);
        $service->claim('TXTEST001', 'nikah', $this->user);
    }

    public function test_a_payment_for_another_service_or_officer_is_refused(): void
    {
        $this->fakeApi();
        $service = PaymentService::make();
        $service->start($this->user, 'nikah', 'Test Payer', '0772123456');

        $this->expectException(PaymentException::class);
        $service->claim('TXTEST001', 'divorce', $this->user);
    }

    public function test_an_unconfirmed_or_failed_payment_cannot_be_claimed(): void
    {
        $this->fakeApi('failed');
        $service = PaymentService::make();
        $service->start($this->user, 'nikah', 'Test Payer', '0772123456');

        try {
            $service->claim('TXTEST001', 'nikah', $this->user);
            $this->fail('A failed payment was accepted.');
        } catch (PaymentException $e) {
            $this->assertSame('payment_not_confirmed', $e->errorCode());
        }
    }

    public function test_a_wrong_amount_from_the_provider_is_never_treated_as_paid(): void
    {
        $this->fakeApi('success', 100);
        $service = PaymentService::make();
        $service->start($this->user, 'nikah', 'Test Payer', '0772123456');

        $this->expectException(PaymentException::class);
        $service->claim('TXTEST001', 'nikah', $this->user);
    }
}
