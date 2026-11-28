<?php

namespace Tests\Unit;

use App\Services\CertificateVerifier;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Pure logic only (no database): reference tidy-up, format hints and the
 * verdict the public page shows for each stage a record can be in.
 */
class CertificateVerifierTest extends TestCase
{
    private function record(array $over = []): array
    {
        return array_merge([
            'type' => 'nikah', 'label' => 'Nikah (Marriage)', 'record' => null,
            'reference' => 'NK-UMSC2811261234567', 'status' => 'approved',
            'issued' => true, 'rejected' => false, 'removed' => false, 'removed_on' => null,
            'parties' => ['A•••', 'B•••'], 'place' => 'Kampala', 'office' => 'Masjid Noor, Kampala',
            'submitted_on' => Carbon::parse('2026-11-01'), 'decided_on' => Carbon::parse('2026-11-05'),
            'on' => Carbon::parse('2026-11-05'),
        ], $over);
    }

    private function ctx(array $over = []): array
    {
        return array_merge(['type' => 'nikah', 'reference' => 'NK-UMSC2811261234567', 'source' => 'reference', 'codeGiven' => false, 'codeMatches' => false], $over);
    }

    public function test_reference_is_normalised(): void
    {
        $this->assertSame('NK-UMSC2811261234567', CertificateVerifier::normalizeReference(' nk-umsc 2811261234567 '));
        $this->assertSame('NK-UMSC2811261234567', CertificateVerifier::normalizeReference('NKUMSC2811261234567'));
        $this->assertSame('NK-UMSC2811261234567', CertificateVerifier::normalizeReference("NK\u{2013}UMSC2811261234567"));
    }

    public function test_format_hint_spots_an_extra_digit(): void
    {
        $this->assertNull(CertificateVerifier::formatHint('nikah', 'NK-UMSC2811261234567'));
        $this->assertStringContainsString('14 digits', CertificateVerifier::formatHint('nikah', 'NK-UMSC28112637280510'));
        $this->assertNull(CertificateVerifier::formatHint('divorce', 'anything'));
    }

    public function test_verified_needs_a_matching_code(): void
    {
        $this->assertSame('on_record', CertificateVerifier::assess($this->record(), $this->ctx())['state']);
        $this->assertSame('verified', CertificateVerifier::assess($this->record(), $this->ctx(['codeGiven' => true, 'codeMatches' => true]))['state']);
        $this->assertSame('mismatch', CertificateVerifier::assess($this->record(), $this->ctx(['codeGiven' => true, 'codeMatches' => false]))['state']);
    }

    public function test_in_review_rejected_and_removed(): void
    {
        $review = CertificateVerifier::assess($this->record(['status' => 'submitted', 'issued' => false, 'decided_on' => null]), $this->ctx());
        $this->assertSame('in_review', $review['state']);
        $this->assertSame('current', $review['steps'][1]['state']);

        $rejected = CertificateVerifier::assess($this->record(['status' => 'rejected', 'issued' => false, 'rejected' => true]), $this->ctx());
        $this->assertSame('rejected', $rejected['state']);
        $this->assertStringNotContainsString('reason:', strtolower($rejected['text']));

        $removed = CertificateVerifier::assess($this->record(['issued' => false, 'removed' => true, 'removed_on' => Carbon::parse('2026-11-20'), 'parties' => []]), $this->ctx());
        $this->assertSame('removed', $removed['state']);
        $this->assertFalse($removed['show_details']);
    }

    public function test_a_bare_id_link_never_reveals_an_unissued_application(): void
    {
        $r = CertificateVerifier::assess($this->record(['status' => 'submitted', 'issued' => false]), $this->ctx(['source' => 'link', 'reference' => '']));
        $this->assertSame('not_found', $r['state']);
    }

    public function test_not_found_points_to_the_right_type(): void
    {
        $r = CertificateVerifier::assess(null, $this->ctx(['otherType' => 'divorce']));
        $this->assertSame('not_found', $r['state']);
        $this->assertStringContainsString('Divorce', $r['hints'][0]);
    }
}
