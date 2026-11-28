<?php

namespace App\Services;

/**
 * The order in which an estate is settled under Islamic law, before anything reaches the heirs:
 *
 *   1. funeral and burial expenses
 *   2. debts (including unpaid zakat and other liabilities)
 *   3. the will (wasiyyah), limited to one third of what is left, unless the heirs consent
 *   4. the remainder is shared among the heirs (see FaraidCalculator)
 *
 * Money is kept in whole shillings as floats rounded to 2 places; nothing here touches the database.
 */
class EstateCalculator
{
    /**
     * @param  array  $properties  each: ['value' => number, 'ownership_percent' => 1..100 (default 100)]
     * @param  array  $figures     funeral_expenses, outstanding_debts, unpaid_zakat, other_liabilities,
     *                             debts_owed_to_estate, will_value (all optional, default 0)
     */
    public static function compute(array $properties, array $figures = []): array
    {
        $n = fn ($v) => max(0.0, round((float) preg_replace('/[^0-9.]/', '', (string) ($v ?? 0)), 2));

        $assets = 0.0;
        foreach ($properties as $p) {
            $pct = (int) ($p['ownership_percent'] ?? 100);
            $pct = $pct >= 1 && $pct <= 100 ? $pct : 100;
            $assets += $n($p['value'] ?? 0) * $pct / 100;
        }
        $assets = round($assets, 2);

        $receivables = $n($figures['debts_owed_to_estate'] ?? 0);
        $gross = round($assets + $receivables, 2);

        $funeral = $n($figures['funeral_expenses'] ?? 0);
        $debts = $n($figures['outstanding_debts'] ?? 0);
        $zakat = $n($figures['unpaid_zakat'] ?? 0);
        $other = $n($figures['other_liabilities'] ?? 0);
        $liabilities = round($funeral + $debts + $zakat + $other, 2);

        $afterLiabilities = round(max(0.0, $gross - $liabilities), 2);
        $insolvent = $liabilities > $gross;

        $willDeclared = $n($figures['will_value'] ?? 0);
        $willCap = round($afterLiabilities / 3, 2);
        $willApplied = round(min($willDeclared, $willCap), 2);
        $willExcess = round(max(0.0, $willDeclared - $willCap), 2);

        return [
            'assets' => $assets,
            'receivables' => $receivables,
            'gross' => $gross,
            'funeral' => $funeral,
            'debts' => $debts,
            'zakat' => $zakat,
            'other' => $other,
            'liabilities' => $liabilities,
            'after_liabilities' => $afterLiabilities,
            'insolvent' => $insolvent,
            'shortfall' => $insolvent ? round($liabilities - $gross, 2) : 0.0,
            'will_declared' => $willDeclared,
            'will_cap' => $willCap,
            'will_applied' => $willApplied,
            'will_excess' => $willExcess,
            'distributable' => round(max(0.0, $afterLiabilities - $willApplied), 2),
        ];
    }

    /** Compute straight from a stored application (uses its properties relation). */
    public static function forApplication($application): array
    {
        $properties = $application->relationLoaded('properties') ? $application->properties : $application->properties()->get();

        return self::compute(
            $properties->map(fn ($p) => ['value' => $p->value, 'ownership_percent' => $p->ownership_percent])->all(),
            [
                'funeral_expenses' => $application->funeral_expenses,
                'outstanding_debts' => $application->outstanding_debts,
                'unpaid_zakat' => $application->unpaid_zakat,
                'other_liabilities' => $application->other_liabilities,
                'debts_owed_to_estate' => $application->debts_owed_to_estate,
                'will_value' => $application->has_will === 'yes' ? $application->will_value : 0,
            ]
        );
    }
}
