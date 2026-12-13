<?php

namespace Tests\Unit;

use App\Services\Payments\Umsc360Client;
use PHPUnit\Framework\TestCase;

class Umsc360ClientTest extends TestCase
{
    public function test_phone_numbers_are_normalised_and_networks_detected(): void
    {
        $this->assertSame(['phone' => '0772123456', 'network' => 'mtn'], Umsc360Client::normalizePhone('+256772123456'));
        $this->assertSame(['phone' => '0772123456', 'network' => 'mtn'], Umsc360Client::normalizePhone('256772123456'));
        $this->assertSame(['phone' => '0752123456', 'network' => 'airtel'], Umsc360Client::normalizePhone('0752 123 456'));
        $this->assertSame('airtel', Umsc360Client::normalizePhone('0201234567')['network']);
    }

    public function test_invalid_numbers_are_rejected(): void
    {
        foreach (['0712345678', '077212345', '07721234567', 'abc', '', null, '0392123456'] as $bad) {
            $this->assertNull(Umsc360Client::normalizePhone($bad), (string) $bad);
        }
    }
}
