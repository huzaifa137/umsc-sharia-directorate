<?php

namespace App\Services;

/**
 * Indicative Fara'id (Islamic inheritance) shares for the heirs recorded on an application.
 *
 * Follows the rules the major Sunni schools agree on, for these heirs: husband / wives, sons,
 * daughters, a son's sons and daughters, father, mother, paternal grandfather, both grandmothers,
 * and full, paternal (consanguine) and maternal (uterine) siblings. Shares are exact fractions
 * (no floating point) and are reduced (awl) or topped up (radd) when they do not add to one.
 *
 * It deliberately does NOT guess where the schools genuinely differ. A paternal grandfather who
 * survives together with full or paternal siblings (the grandfather-and-siblings problem) returns
 * status "needs_ruling" so the Qadhi decides. Distant kin (dhawu al-arham), a daughter's children,
 * and similar are outside its scope and are said to be so.
 *
 * This is a decision aid shown beside the application, never a ruling: the Qadhi's decision is final.
 */
class FaraidCalculator
{
    public const OK = 'ok';
    public const NEEDS_RULING = 'needs_ruling';
    public const NO_HEIRS = 'no_heirs';
    public const INCOMPLETE = 'incomplete';

    /* ------------------------------------------------------------------ *
     *  Exact fractions: [numerator, denominator], always reduced
     * ------------------------------------------------------------------ */

    private static function gcd(int $a, int $b): int
    {
        $a = abs($a);
        $b = abs($b);
        while ($b) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a ?: 1;
    }

    private static function f(int $n, int $d = 1): array
    {
        if ($d < 0) {
            [$n, $d] = [-$n, -$d];
        }
        $g = self::gcd($n, $d);

        return [intdiv($n, $g), intdiv($d, $g)];
    }

    private static function add(array $a, array $b): array
    {
        return self::f($a[0] * $b[1] + $b[0] * $a[1], $a[1] * $b[1]);
    }

    private static function sub(array $a, array $b): array
    {
        return self::f($a[0] * $b[1] - $b[0] * $a[1], $a[1] * $b[1]);
    }

    private static function mul(array $a, array $b): array
    {
        return self::f($a[0] * $b[0], $a[1] * $b[1]);
    }

    private static function div(array $a, array $b): array
    {
        return self::f($a[0] * $b[1], $a[1] * $b[0]);
    }

    private static function sign(array $a): int
    {
        return $a[0] <=> 0;
    }

    private static function text(array $a): string
    {
        return $a[1] === 1 ? (string) $a[0] : $a[0] . '/' . $a[1];
    }

    /* ------------------------------------------------------------------ *
     *  Public API
     * ------------------------------------------------------------------ */

    /**
     * @param  array  $in  gender (male|female = the deceased), spouse_count, sons, daughters, grandsons,
     *                     granddaughters, father, mother, paternal_grandfather, paternal_grandmother,
     *                     maternal_grandmother (booleans), full_brothers, full_sisters, paternal_brothers,
     *                     paternal_sisters, uterine_brothers, uterine_sisters
     */
    public static function calculate(array $in): array
    {
        $int = fn ($k) => max(0, (int) ($in[$k] ?? 0));
        $bool = fn ($k) => filter_var($in[$k] ?? false, FILTER_VALIDATE_BOOLEAN);

        $gender = $in['gender'] ?? null;
        $spouses = $int('spouse_count');
        $son = $int('sons');
        $dau = $int('daughters');
        $gson = $int('grandsons');
        $gdau = $int('granddaughters');
        $fb = $int('full_brothers');
        $fs = $int('full_sisters');
        $pb = $int('paternal_brothers');
        $ps = $int('paternal_sisters');
        $ub = $int('uterine_brothers');
        $us = $int('uterine_sisters');
        $father = $bool('father');
        $mother = $bool('mother');
        $gf = $bool('paternal_grandfather');
        $gmp = $bool('paternal_grandmother');
        $gmm = $bool('maternal_grandmother');

        $anyHeir = $spouses + $son + $dau + $gson + $gdau + $fb + $fs + $pb + $ps + $ub + $us
            + (int) $father + (int) $mother + (int) $gf + (int) $gmp + (int) $gmm;

        $result = [
            'status' => self::OK,
            'shares' => [],
            'excluded' => [],
            'notes' => [],
            'awl' => false,
            'radd' => false,
            'unallocated' => ['num' => 0, 'den' => 1, 'fraction' => '0', 'percent' => 0.0],
            'scope' => 'Indicative only. Covers spouse, children, grandchildren through sons, parents, grandparents and siblings. '
                . 'Distant relatives are not calculated. The Qadhi\'s ruling is final.',
        ];

        if ($anyHeir === 0) {
            $result['status'] = self::NO_HEIRS;
            $result['notes'][] = 'No heirs are recorded. The estate is for the Qadhi to place.';
            $result['unallocated'] = self::pack(self::f(1));

            return $result;
        }

        if ($spouses > 0 && ! in_array($gender, ['male', 'female'], true)) {
            $result['status'] = self::INCOMPLETE;
            $result['notes'][] = 'Record whether the deceased was male or female so the spouse\'s share can be worked out.';

            return $result;
        }

        $wives = $gender === 'male' ? min($spouses, 4) : 0;
        $husband = $gender === 'female' ? min($spouses, 1) : 0;
        if ($gender === 'male' && $spouses > 4) {
            $result['notes'][] = 'A man may have at most four wives; only four are counted.';
        }
        if ($gender === 'female' && $spouses > 1) {
            $result['notes'][] = 'A woman has only one husband; one is counted.';
        }

        $hasDescAny = ($son + $dau + $gson + $gdau) > 0;
        $hasDescMale = ($son + $gson) > 0;
        $hasFemaleDesc = ($dau + $gdau) > 0;
        $sibCount = $fb + $fs + $pb + $ps + $ub + $us;

        // The one case the schools split on and this tool will not decide.
        if (! $father && $gf && ($fb + $fs + $pb + $ps) > 0) {
            $result['status'] = self::NEEDS_RULING;
            $result['notes'][] = 'A paternal grandfather survives together with full or paternal siblings. The schools differ on '
                . 'whether the siblings share with him or are excluded, so no figures are given. Refer this estate to the Qadhi.';

            return $result;
        }

        // rows: key => [label, count, fixed|null, group|null, weight, note]
        $rows = [];
        $set = function (string $key, string $label, int $count, ?array $fixed, ?string $group = null, int $weight = 1, string $basis = 'fixed') use (&$rows) {
            $rows[$key] = ['label' => $label, 'count' => $count, 'fixed' => $fixed, 'group' => $group, 'weight' => $weight, 'basis' => $basis];
        };
        $exclude = function (string $label, string $why) use (&$result) {
            $result['excluded'][] = ['label' => $label, 'reason' => $why];
        };

        // ---- Spouse ----
        $spouseShare = self::f(0);
        if ($husband) {
            $spouseShare = $hasDescAny ? self::f(1, 4) : self::f(1, 2);
            $set('husband', 'Husband', 1, $spouseShare);
        }
        if ($wives) {
            $spouseShare = $hasDescAny ? self::f(1, 8) : self::f(1, 4);
            $set('wives', $wives > 1 ? 'Wives' : 'Wife', $wives, $spouseShare);
        }

        // ---- Mother ----
        if ($mother) {
            $reduced = $hasDescAny || $sibCount >= 2;
            if ($reduced) {
                $set('mother', 'Mother', 1, self::f(1, 6));
            } elseif ($spouses > 0 && $father) {
                // The two "Umariyyatayn" cases: spouse + both parents. Mother takes a third of what the spouse leaves.
                $set('mother', 'Mother', 1, self::div(self::sub(self::f(1), $spouseShare), self::f(3)));
                $result['notes'][] = 'Spouse with both parents: the mother takes one third of what remains after the spouse\'s share (the Umariyyatayn rule).';
            } else {
                $set('mother', 'Mother', 1, self::f(1, 3));
            }
        }

        // ---- Father / paternal grandfather ----
        if ($father || $gf) {
            $key = $father ? 'father' : 'paternal_grandfather';
            $label = $father ? 'Father' : 'Paternal grandfather';
            if ($hasDescMale) {
                $set($key, $label, 1, self::f(1, 6));
            } elseif ($hasDescAny) {
                $set($key, $label, 1, self::f(1, 6), 'ascendant', 1, 'fixed+residue');
            } else {
                $set($key, $label, 1, null, 'ascendant', 1, 'residue');
            }
            if ($father && $gf) {
                $exclude('Paternal grandfather', 'Excluded by the father.');
            }
        }

        // ---- Grandmothers (a single sixth, shared) ----
        $gmEligible = [];
        if ($gmp) {
            if ($father || $mother) {
                $exclude('Paternal grandmother', $mother ? 'Excluded by the mother.' : 'Excluded by the father.');
            } else {
                $gmEligible[] = ['paternal_grandmother', 'Paternal grandmother'];
            }
        }
        if ($gmm) {
            if ($mother) {
                $exclude('Maternal grandmother', 'Excluded by the mother.');
            } else {
                $gmEligible[] = ['maternal_grandmother', 'Maternal grandmother'];
            }
        }
        foreach ($gmEligible as [$k, $l]) {
            $set($k, $l, 1, self::f(1, 6 * count($gmEligible)));
        }

        // ---- Children ----
        if ($son > 0) {
            $set('sons', $son > 1 ? 'Sons' : 'Son', $son, null, 'descendant', 2, 'residue');
            if ($dau > 0) {
                $set('daughters', $dau > 1 ? 'Daughters' : 'Daughter', $dau, null, 'descendant', 1, 'residue');
            }
        } elseif ($dau > 0) {
            $set('daughters', $dau > 1 ? 'Daughters' : 'Daughter', $dau, $dau === 1 ? self::f(1, 2) : self::f(2, 3));
        }

        // ---- A son's children ----
        if ($son > 0) {
            if ($gson > 0) {
                $exclude('Grandsons (through a son)', 'Excluded by the son.');
            }
            if ($gdau > 0) {
                $exclude('Granddaughters (through a son)', 'Excluded by the son.');
            }
        } elseif ($gson > 0) {
            $set('grandsons', $gson > 1 ? 'Grandsons' : 'Grandson', $gson, null, 'grand-descendant', 2, 'residue');
            if ($gdau > 0) {
                $set('granddaughters', $gdau > 1 ? 'Granddaughters' : 'Granddaughter', $gdau, null, 'grand-descendant', 1, 'residue');
            }
        } elseif ($gdau > 0) {
            if ($dau === 0) {
                $set('granddaughters', $gdau > 1 ? 'Granddaughters' : 'Granddaughter', $gdau, $gdau === 1 ? self::f(1, 2) : self::f(2, 3));
            } elseif ($dau === 1) {
                $set('granddaughters', $gdau > 1 ? 'Granddaughters' : 'Granddaughter', $gdau, self::f(1, 6));
            } else {
                $exclude('Granddaughters (through a son)', 'Two or more daughters already take the full two thirds.');
            }
        }

        // ---- Siblings ----
        $blockedBySon = $hasDescMale ? ($son > 0 ? 'the son' : 'the grandson') : null;
        $sibBlock = $blockedBySon ?: ($father ? 'the father' : null);

        // Uterine siblings: excluded by any child or grandchild through a son, and by father / grandfather.
        $ubus = $ub + $us;
        if ($ubus > 0) {
            if ($hasDescAny || $father || $gf) {
                $why = $hasDescAny ? 'Excluded by the deceased\'s children or grandchildren.' : ($father ? 'Excluded by the father.' : 'Excluded by the grandfather.');
                $exclude('Maternal (uterine) siblings', $why);
            } else {
                $each = $ubus === 1 ? self::f(1, 6) : self::f(1, 3);
                if ($ub > 0) {
                    $set('uterine_brothers', $ub > 1 ? 'Maternal brothers' : 'Maternal brother', $ub, self::mul($each, self::f($ub, $ubus)));
                }
                if ($us > 0) {
                    $set('uterine_sisters', $us > 1 ? 'Maternal sisters' : 'Maternal sister', $us, self::mul($each, self::f($us, $ubus)));
                }
            }
        }

        // Full and paternal siblings
        if ($fb + $fs + $pb + $ps > 0 && $sibBlock) {
            if ($fb + $fs > 0) {
                $exclude('Full siblings', 'Excluded by ' . $sibBlock . '.');
            }
            if ($pb + $ps > 0) {
                $exclude('Paternal siblings', 'Excluded by ' . $sibBlock . '.');
            }
        } elseif ($fb + $fs + $pb + $ps > 0) {
            $fullAsaba = false;
            if ($fb > 0) {
                $fullAsaba = true;
                $set('full_brothers', $fb > 1 ? 'Full brothers' : 'Full brother', $fb, null, 'full-sibling', 2, 'residue');
                if ($fs > 0) {
                    $set('full_sisters', $fs > 1 ? 'Full sisters' : 'Full sister', $fs, null, 'full-sibling', 1, 'residue');
                }
            } elseif ($fs > 0) {
                if ($hasFemaleDesc) {
                    $fullAsaba = true;   // sisters take the residue alongside the daughters
                    $set('full_sisters', $fs > 1 ? 'Full sisters' : 'Full sister', $fs, null, 'full-sibling', 1, 'residue');
                } else {
                    $set('full_sisters', $fs > 1 ? 'Full sisters' : 'Full sister', $fs, $fs === 1 ? self::f(1, 2) : self::f(2, 3));
                }
            }

            if ($pb + $ps > 0) {
                if ($fb > 0) {
                    $exclude('Paternal siblings', 'Excluded by the full brother.');
                } elseif ($fullAsaba) {
                    $exclude('Paternal siblings', 'Excluded by the full sisters who take the residue with the daughters.');
                } elseif ($pb > 0) {
                    $set('paternal_brothers', $pb > 1 ? 'Paternal brothers' : 'Paternal brother', $pb, null, 'paternal-sibling', 2, 'residue');
                    if ($ps > 0) {
                        $set('paternal_sisters', $ps > 1 ? 'Paternal sisters' : 'Paternal sister', $ps, null, 'paternal-sibling', 1, 'residue');
                    }
                } else { // only paternal sisters
                    if ($hasFemaleDesc) {
                        $set('paternal_sisters', $ps > 1 ? 'Paternal sisters' : 'Paternal sister', $ps, null, 'paternal-sibling', 1, 'residue');
                    } elseif ($fs === 0) {
                        $set('paternal_sisters', $ps > 1 ? 'Paternal sisters' : 'Paternal sister', $ps, $ps === 1 ? self::f(1, 2) : self::f(2, 3));
                    } elseif ($fs === 1) {
                        $set('paternal_sisters', $ps > 1 ? 'Paternal sisters' : 'Paternal sister', $ps, self::f(1, 6));
                    } else {
                        $exclude('Paternal sisters', 'Two or more full sisters already take the full two thirds.');
                    }
                }
            }
        }

        // ---- Settle: fixed shares first, then the residue, awl or radd ----
        $fixedTotal = self::f(0);
        foreach ($rows as $r) {
            if ($r['fixed']) {
                $fixedTotal = self::add($fixedTotal, $r['fixed']);
            }
        }
        $remainder = self::sub(self::f(1), $fixedTotal);

        $total = [];   // key => fraction of the whole estate (class total)
        foreach ($rows as $k => $r) {
            $total[$k] = $r['fixed'] ?? self::f(0);
        }

        if (self::sign($remainder) < 0) {
            // Awl: the fixed shares exceed the estate, so every share is reduced in proportion.
            $result['awl'] = true;
            foreach ($total as $k => $t) {
                $total[$k] = self::div($t, $fixedTotal);
            }
            $result['notes'][] = 'The fixed shares add up to more than the estate (' . self::text($fixedTotal) . '), so every share is reduced in proportion (awl).';
            $remainder = self::f(0);
        } elseif (self::sign($remainder) > 0) {
            // First asaba group present takes the residue, in priority order.
            $groupOrder = ['descendant', 'grand-descendant', 'ascendant', 'full-sibling', 'paternal-sibling'];
            $takers = null;
            foreach ($groupOrder as $g) {
                $members = array_keys(array_filter($rows, fn ($r) => $r['group'] === $g));
                if ($members) {
                    $takers = $members;
                    break;
                }
            }

            if ($takers) {
                $units = 0;
                foreach ($takers as $k) {
                    $units += $rows[$k]['weight'] * $rows[$k]['count'];
                }
                foreach ($takers as $k) {
                    $part = self::mul($remainder, self::f($rows[$k]['weight'] * $rows[$k]['count'], $units));
                    $total[$k] = self::add($total[$k], $part);
                }
                $remainder = self::f(0);
            } else {
                // Radd: no residuary heir, so the surplus goes back to the fixed-share heirs, except the spouse.
                $eligible = array_keys(array_filter($rows, fn ($r, $k) => $r['fixed'] && ! in_array($k, ['husband', 'wives'], true), ARRAY_FILTER_USE_BOTH));
                if ($eligible) {
                    $sum = self::f(0);
                    foreach ($eligible as $k) {
                        $sum = self::add($sum, $rows[$k]['fixed']);
                    }
                    foreach ($eligible as $k) {
                        $total[$k] = self::add($total[$k], self::mul($remainder, self::div($rows[$k]['fixed'], $sum)));
                    }
                    $result['radd'] = true;
                    $result['notes'][] = 'The fixed shares add up to less than the estate and there is no residuary heir, so the surplus returns to the heirs in proportion to their shares (radd). The spouse does not take part in the return.';
                    $remainder = self::f(0);
                } else {
                    $result['notes'][] = 'Only the spouse is recorded and the spouse\'s fixed share does not exhaust the estate. The remainder is for the Qadhi to place.';
                }
            }
        }

        // ---- Build the output rows, in a conventional order ----
        $order = ['husband', 'wives', 'sons', 'daughters', 'grandsons', 'granddaughters', 'father', 'paternal_grandfather', 'mother',
            'paternal_grandmother', 'maternal_grandmother', 'full_brothers', 'full_sisters', 'paternal_brothers', 'paternal_sisters',
            'uterine_brothers', 'uterine_sisters'];
        foreach ($order as $k) {
            if (! isset($rows[$k])) {
                continue;
            }
            $r = $rows[$k];
            $t = $total[$k];
            $basis = $r['basis'];
            if ($result['awl']) {
                $basis = 'awl';
            } elseif ($result['radd'] && $r['fixed'] && ! in_array($k, ['husband', 'wives'], true)) {
                $basis = 'fixed+radd';
            }
            $perHead = self::div($t, self::f($r['count']));
            $result['shares'][] = [
                'key' => $k,
                'label' => $r['label'],
                'count' => $r['count'],
                'basis' => $basis,
                'fraction' => self::text($t),
                'num' => $t[0],
                'den' => $t[1],
                'percent' => round($t[0] / $t[1] * 100, 4),
                'per_head_fraction' => self::text($perHead),
                'per_head_percent' => round($perHead[0] / $perHead[1] * 100, 4),
            ];
        }

        $result['unallocated'] = self::pack($remainder);

        return $result;
    }

    private static function pack(array $f): array
    {
        return ['num' => $f[0], 'den' => $f[1], 'fraction' => self::text($f), 'percent' => round($f[0] / $f[1] * 100, 4)];
    }

    /**
     * Turn the shares into shillings. Each class gets its fraction of the distributable estate;
     * the last class takes the rounding remainder so the amounts always add up to the estate.
     */
    public static function distribute(array $result, float $distributable): array
    {
        $shares = $result['shares'] ?? [];
        $paid = 0.0;
        $last = count($shares) - 1;

        foreach ($shares as $i => &$s) {
            $amount = $i === $last && ($result['unallocated']['num'] ?? 0) === 0
                ? round($distributable - $paid, 2)
                : round($distributable * $s['num'] / $s['den'], 2);
            $s['amount'] = $amount;
            $s['per_head_amount'] = $s['count'] ? round($amount / $s['count'], 2) : $amount;
            $paid += $amount;
        }
        unset($s);

        $result['shares'] = $shares;
        $result['unallocated_amount'] = round($distributable - $paid, 2);

        return $result;
    }
}
