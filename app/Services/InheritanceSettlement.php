<?php

namespace App\Services;

use App\Models\InheritanceApplication;
use App\Models\InheritanceHeir;

/**
 * One call that answers "what does this estate look like once it is settled?":
 *
 *   estate   the waterfall (assets, funeral, debts, will, what is left to share)
 *   faraid   each heir class's share as a fraction, a percentage and, where the estate is solvent, shillings
 *   warnings things the officer and the Qadhi must not overlook (minors, unborn child, will above a third ...)
 *
 * It works from raw form input (the live preview while the form is being filled) or from a stored
 * application (the record page), through the same code, so the preview can never disagree with the record.
 * Nothing here touches the database except reading the application's relations.
 *
 * It is a decision aid. The Qadhi's ruling is final and the result says so.
 */
class InheritanceSettlement
{
    public const DISCLAIMER = 'Indicative only. The Qadhi\'s ruling is final.';

    /** @param array $in the same field names the form posts */
    public static function fromInput(array $in): array
    {
        $properties = [];
        $disputedAssets = 0;
        foreach ((array) ($in['properties'] ?? []) as $p) {
            if (! is_array($p)) {
                continue;
            }
            $properties[] = ['value' => $p['value'] ?? 0, 'ownership_percent' => $p['ownership_percent'] ?? 100];
            if (filter_var($p['is_disputed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $disputedAssets++;
            }
        }

        $will = ($in['has_will'] ?? null) === 'yes' ? ($in['will_value'] ?? 0) : 0;

        $estate = EstateCalculator::compute($properties, [
            'funeral_expenses' => $in['funeral_expenses'] ?? 0,
            'outstanding_debts' => $in['outstanding_debts'] ?? 0,
            'unpaid_zakat' => $in['unpaid_zakat'] ?? 0,
            'other_liabilities' => $in['other_liabilities'] ?? 0,
            'debts_owed_to_estate' => $in['debts_owed_to_estate'] ?? 0,
            'will_value' => $will,
        ]);

        $heir = new InheritanceHeir();
        $heir->forceFill(array_intersect_key($in, array_flip((new InheritanceHeir())->getFillable())));

        return self::assemble($estate, $heir->toFaraidInput($in['gender'] ?? null), [
            'has_minors' => ($in['minor_heirs'] ?? null) === 'yes',
            'has_pregnancy' => ($in['pregnant_heir'] ?? null) === 'yes',
            'disputed' => ($in['dispute_status'] ?? null) === 'yes',
            'disputed_assets' => $disputedAssets,
        ]);
    }

    public static function fromApplication(InheritanceApplication $a): array
    {
        $a->loadMissing(['properties', 'heirs']);

        $estate = EstateCalculator::forApplication($a);
        $heir = $a->heirs ?? new InheritanceHeir();

        return self::assemble($estate, $heir->toFaraidInput($a->gender), [
            'has_minors' => $heir->minor_heirs === 'yes' || $a->members->contains(fn ($m) => $m->is_minor),
            'has_pregnancy' => $heir->pregnant_heir === 'yes',
            'disputed' => $a->dispute_status === 'yes',
            'disputed_assets' => $a->properties->where('is_disputed', true)->count(),
        ]);
    }

    private static function assemble(array $estate, array $heirInput, array $flags): array
    {
        $faraid = FaraidCalculator::calculate($heirInput);

        // Shillings only when there are shares to pay and something to pay them from.
        if ($faraid['status'] === FaraidCalculator::OK && $faraid['shares']) {
            $faraid = FaraidCalculator::distribute($faraid, (float) $estate['distributable']);
        }

        return [
            'estate' => $estate,
            'faraid' => $faraid,
            'warnings' => self::warnings($estate, $faraid, $flags),
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    /** @return array<int, array{level:string, text:string}> level is info | warning | danger */
    private static function warnings(array $estate, array $faraid, array $f): array
    {
        $w = [];
        $add = function (string $level, string $text) use (&$w) {
            $w[] = ['level' => $level, 'text' => $text];
        };

        if ($estate['insolvent']) {
            $add('danger', 'The debts and funeral costs are more than the estate by UGX ' . number_format($estate['shortfall'])
                . '. Nothing is left for the heirs, and creditors are paid in proportion unless the Qadhi directs otherwise.');
        }
        if ($estate['will_excess'] > 0) {
            $add('warning', 'The will gives UGX ' . number_format($estate['will_declared']) . ', which is more than the one third the law allows (UGX '
                . number_format($estate['will_cap']) . '). The excess of UGX ' . number_format($estate['will_excess'])
                . ' stands only if every adult heir agrees in writing, and a will cannot benefit an heir without that consent.');
        }
        if ($f['has_minors']) {
            $add('warning', 'There are minor heirs. Their shares must be held by a guardian or trustee and recorded; the application should name the guardian.');
        }
        if ($f['has_pregnancy']) {
            $add('warning', 'An heir is pregnant. The unborn child inherits if born alive, so a share is reserved and the final distribution waits for the delivery.');
        }
        if ($f['disputed']) {
            $add('danger', 'The estate is disputed. Do not finalise until the dispute is resolved or the court has ruled.');
        } elseif (($f['disputed_assets'] ?? 0) > 0) {
            $add('warning', $f['disputed_assets'] . ' asset(s) are marked as disputed. Their value is counted here but should not be distributed until settled.');
        }

        if ($faraid['status'] === FaraidCalculator::NEEDS_RULING) {
            $add('danger', 'This family needs the Qadhi\'s ruling before any share can be stated.');
        }
        if ($faraid['status'] === FaraidCalculator::INCOMPLETE) {
            $add('info', 'Complete the deceased\'s gender to work out the spouse\'s share.');
        }
        if (($faraid['unallocated']['num'] ?? 0) > 0) {
            $add('info', 'A part of the estate (' . $faraid['unallocated']['fraction'] . ') has no heir among those recorded. It is for the Qadhi to place.');
        }

        return $w;
    }
}
