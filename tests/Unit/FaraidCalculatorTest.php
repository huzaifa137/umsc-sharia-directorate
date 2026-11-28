<?php

namespace Tests\Unit;

use App\Services\EstateCalculator;
use App\Services\FaraidCalculator;
use PHPUnit\Framework\TestCase;

/** Textbook Fara'id cases. Pure logic, no database. */
class FaraidCalculatorTest extends TestCase
{
    private function shares(array $in): array
    {
        $r = FaraidCalculator::calculate($in);

        return array_column($r['shares'], 'fraction', 'key');
    }

    public function test_wife_and_son(): void
    {
        $s = $this->shares(['gender' => 'male', 'spouse_count' => 1, 'sons' => 1]);
        $this->assertSame(['wives' => '1/8', 'sons' => '7/8'], $s);
    }

    public function test_sons_and_daughters_share_two_to_one(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'sons' => 1, 'daughters' => 1]);
        $this->assertSame(['sons' => '2/3', 'daughters' => '1/3'], array_column($r['shares'], 'fraction', 'key'));
    }

    public function test_several_wives_split_their_share(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'spouse_count' => 3, 'sons' => 1]);
        $wives = $r['shares'][0];
        $this->assertSame('1/8', $wives['fraction']);
        $this->assertSame(3, $wives['count']);
        $this->assertSame('1/24', $wives['per_head_fraction']);
    }

    public function test_husband_and_daughter_use_radd_without_the_spouse(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'female', 'spouse_count' => 1, 'daughters' => 1]);
        $this->assertTrue($r['radd']);
        $this->assertSame(['husband' => '1/4', 'daughters' => '3/4'], array_column($r['shares'], 'fraction', 'key'));
    }

    public function test_awl_husband_two_full_sisters_and_mother(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'female', 'spouse_count' => 1, 'mother' => true, 'full_sisters' => 2]);
        $this->assertTrue($r['awl']);
        $this->assertSame(['husband' => '3/8', 'mother' => '1/8', 'full_sisters' => '1/2'], array_column($r['shares'], 'fraction', 'key'));
    }

    public function test_umariyyatayn_spouse_and_both_parents(): void
    {
        $h = $this->shares(['gender' => 'female', 'spouse_count' => 1, 'father' => true, 'mother' => true]);
        $this->assertSame(['husband' => '1/2', 'father' => '1/3', 'mother' => '1/6'], $h);

        $w = $this->shares(['gender' => 'male', 'spouse_count' => 1, 'father' => true, 'mother' => true]);
        $this->assertSame(['wives' => '1/4', 'father' => '1/2', 'mother' => '1/4'], $w);
    }

    public function test_father_with_only_a_daughter_takes_a_sixth_plus_the_residue(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'father' => true, 'daughters' => 1]);
        $this->assertSame(['daughters' => '1/2', 'father' => '1/2'], array_column($r['shares'], 'fraction', 'key'));
        $this->assertSame('fixed+residue', $r['shares'][1]['basis']);
    }

    public function test_two_daughters_and_both_parents_exhaust_the_estate(): void
    {
        $s = $this->shares(['gender' => 'male', 'daughters' => 2, 'father' => true, 'mother' => true]);
        $this->assertSame(['daughters' => '2/3', 'father' => '1/6', 'mother' => '1/6'], $s);
    }

    public function test_mother_drops_to_a_sixth_with_two_siblings_even_if_they_are_excluded(): void
    {
        $s = $this->shares(['gender' => 'male', 'father' => true, 'mother' => true, 'full_brothers' => 2]);
        $this->assertSame('1/6', $s['mother']);
        $this->assertSame('5/6', $s['father']);
    }

    public function test_son_excludes_siblings_and_grandchildren(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'sons' => 1, 'full_brothers' => 1, 'grandsons' => 2]);
        $this->assertSame(['sons' => '1'], array_column($r['shares'], 'fraction', 'key'));
        $this->assertCount(2, $r['excluded']);
    }

    public function test_granddaughter_completes_two_thirds_with_one_daughter(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'daughters' => 1, 'granddaughters' => 1]);
        $this->assertTrue($r['radd']);
        $this->assertSame(['daughters' => '3/4', 'granddaughters' => '1/4'], array_column($r['shares'], 'fraction', 'key'));
    }

    public function test_full_sister_takes_the_residue_with_a_daughter(): void
    {
        $s = $this->shares(['gender' => 'male', 'daughters' => 1, 'full_sisters' => 1]);
        $this->assertSame(['daughters' => '1/2', 'full_sisters' => '1/2'], $s);
    }

    public function test_paternal_siblings_are_excluded_by_a_full_brother(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'full_brothers' => 1, 'paternal_brothers' => 2, 'paternal_sisters' => 1]);
        $this->assertSame(['full_brothers' => '1'], array_column($r['shares'], 'fraction', 'key'));
    }

    public function test_uterine_siblings_share_equally_regardless_of_sex(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'uterine_brothers' => 1, 'uterine_sisters' => 1, 'full_brothers' => 1]);
        $f = array_column($r['shares'], 'fraction', 'key');
        $this->assertSame('1/6', $f['uterine_brothers']);
        $this->assertSame('1/6', $f['uterine_sisters']);
        $this->assertSame('2/3', $f['full_brothers']);
    }

    public function test_mother_and_two_full_sisters_use_radd(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'mother' => true, 'full_sisters' => 2]);
        $this->assertSame(['mother' => '1/5', 'full_sisters' => '4/5'], array_column($r['shares'], 'fraction', 'key'));
    }

    public function test_grandmothers_share_one_sixth_and_are_blocked_by_the_mother(): void
    {
        $two = FaraidCalculator::calculate(['gender' => 'male', 'sons' => 1, 'paternal_grandmother' => true, 'maternal_grandmother' => true]);
        $f = array_column($two['shares'], 'fraction', 'key');
        $this->assertSame('1/12', $f['paternal_grandmother']);
        $this->assertSame('1/12', $f['maternal_grandmother']);

        $blocked = FaraidCalculator::calculate(['gender' => 'male', 'sons' => 1, 'mother' => true, 'paternal_grandmother' => true]);
        $this->assertArrayNotHasKey('paternal_grandmother', array_column($blocked['shares'], 'fraction', 'key'));
    }

    public function test_grandfather_acts_as_the_father_when_there_is_no_father_or_sibling(): void
    {
        $s = $this->shares(['gender' => 'male', 'mother' => true, 'paternal_grandfather' => true]);
        $this->assertSame(['paternal_grandfather' => '2/3', 'mother' => '1/3'], $s);
    }

    public function test_grandfather_with_siblings_is_referred_to_the_qadhi(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'paternal_grandfather' => true, 'full_brothers' => 1]);
        $this->assertSame(FaraidCalculator::NEEDS_RULING, $r['status']);
        $this->assertSame([], $r['shares']);
    }

    public function test_only_a_spouse_leaves_the_remainder_unallocated(): void
    {
        $r = FaraidCalculator::calculate(['gender' => 'male', 'spouse_count' => 1]);
        $this->assertSame('3/4', $r['unallocated']['fraction']);
    }

    public function test_no_heirs_and_missing_gender(): void
    {
        $this->assertSame(FaraidCalculator::NO_HEIRS, FaraidCalculator::calculate(['gender' => 'male'])['status']);
        $this->assertSame(FaraidCalculator::INCOMPLETE, FaraidCalculator::calculate(['spouse_count' => 1, 'sons' => 1])['status']);
    }

    public function test_shares_always_add_up_to_the_whole_estate(): void
    {
        $cases = [
            ['gender' => 'male', 'spouse_count' => 2, 'sons' => 2, 'daughters' => 3, 'father' => true, 'mother' => true],
            ['gender' => 'female', 'spouse_count' => 1, 'mother' => true, 'full_sisters' => 2, 'uterine_brothers' => 2],
            ['gender' => 'female', 'spouse_count' => 1, 'daughters' => 2, 'father' => true, 'mother' => true],
            ['gender' => 'male', 'full_sisters' => 3, 'paternal_sisters' => 2, 'uterine_sisters' => 1],
            ['gender' => 'male', 'grandsons' => 2, 'granddaughters' => 1, 'daughters' => 1, 'mother' => true],
        ];
        foreach ($cases as $in) {
            $r = FaraidCalculator::calculate($in);
            $sum = 0.0;
            foreach ($r['shares'] as $s) {
                $sum += $s['num'] / $s['den'];
            }
            $sum += $r['unallocated']['num'] / $r['unallocated']['den'];
            $this->assertEqualsWithDelta(1.0, $sum, 1e-9, json_encode($in));
        }
    }

    public function test_distribute_pays_out_exactly_the_distributable_amount(): void
    {
        $r = FaraidCalculator::distribute(
            FaraidCalculator::calculate(['gender' => 'male', 'spouse_count' => 3, 'sons' => 1, 'daughters' => 2]),
            100000000.0
        );
        $this->assertEqualsWithDelta(100000000.0, array_sum(array_column($r['shares'], 'amount')), 0.001);
        $this->assertSame(0.0, $r['unallocated_amount']);
    }

    /* ---------------- estate waterfall ---------------- */

    public function test_estate_order_funeral_debts_then_will_capped_at_one_third(): void
    {
        $e = EstateCalculator::compute(
            [['value' => 80000000], ['value' => 20000000, 'ownership_percent' => 50]],
            ['funeral_expenses' => 2000000, 'outstanding_debts' => 5000000, 'unpaid_zakat' => 1000000, 'other_liabilities' => 2000000,
                'debts_owed_to_estate' => 10000000, 'will_value' => 50000000]
        );
        $this->assertSame(100000000.0, $e['gross']);          // 80m + 10m (half of 20m) + 10m owed to the estate
        $this->assertSame(10000000.0, $e['liabilities']);
        $this->assertSame(90000000.0, $e['after_liabilities']);
        $this->assertSame(30000000.0, $e['will_cap']);
        $this->assertSame(30000000.0, $e['will_applied']);
        $this->assertSame(20000000.0, $e['will_excess']);
        $this->assertSame(60000000.0, $e['distributable']);
        $this->assertFalse($e['insolvent']);
    }

    public function test_insolvent_estate_distributes_nothing(): void
    {
        $e = EstateCalculator::compute([['value' => 1000000]], ['outstanding_debts' => 4000000]);
        $this->assertTrue($e['insolvent']);
        $this->assertSame(3000000.0, $e['shortfall']);
        $this->assertSame(0.0, $e['distributable']);
    }

    public function test_commas_and_junk_in_amounts_are_tolerated(): void
    {
        $e = EstateCalculator::compute([['value' => '1,500,000']], ['funeral_expenses' => 'UGX 500,000']);
        $this->assertSame(1500000.0, $e['gross']);
        $this->assertSame(500000.0, $e['liabilities']);
    }
}
