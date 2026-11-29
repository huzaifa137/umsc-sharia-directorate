<?php

namespace App\Services\Approvals;

use Illuminate\Database\Eloquent\Model;

/**
 * Evaluates the "only when ..." rules of a step against a record, e.g.
 * [{"field":"total_estate_value","op":"gte","value":500000000}].
 * All conditions must hold (AND). A step with no conditions always applies.
 */
class ConditionEvaluator
{
    public const OPERATORS = [
        'eq' => 'equals', 'ne' => 'does not equal', 'gt' => 'is greater than', 'gte' => 'is at least',
        'lt' => 'is less than', 'lte' => 'is at most', 'in' => 'is one of', 'not_in' => 'is not one of',
        'filled' => 'is filled in', 'empty' => 'is empty',
    ];

    public static function passes(?array $conditions, Model $record): bool
    {
        foreach ($conditions ?? [] as $c) {
            if (!self::check($c, $record)) {
                return false;
            }
        }

        return true;
    }

    public static function check(array $c, Model $record): bool
    {
        $op = $c['op'] ?? 'eq';
        $actual = data_get($record, $c['field'] ?? '');
        $expected = $c['value'] ?? null;

        if (is_string($actual)) {
            $actual = trim($actual);
        }

        return match ($op) {
            'filled' => filled($actual),
            'empty' => blank($actual),
            'eq' => self::same($actual, $expected),
            'ne' => !self::same($actual, $expected),
            'gt' => is_numeric($actual) && is_numeric($expected) && $actual + 0 > $expected + 0,
            'gte' => is_numeric($actual) && is_numeric($expected) && $actual + 0 >= $expected + 0,
            'lt' => is_numeric($actual) && is_numeric($expected) && $actual + 0 < $expected + 0,
            'lte' => is_numeric($actual) && is_numeric($expected) && $actual + 0 <= $expected + 0,
            'in' => in_array(mb_strtolower((string) $actual), self::list($expected), true),
            'not_in' => !in_array(mb_strtolower((string) $actual), self::list($expected), true),
            default => false,
        };
    }

    public static function describe(array $c): string
    {
        $op = self::OPERATORS[$c['op'] ?? 'eq'] ?? $c['op'];
        $needsValue = !in_array($c['op'] ?? 'eq', ['filled', 'empty'], true);
        $value = is_array($c['value'] ?? null) ? implode(', ', $c['value']) : ($c['value'] ?? '');

        return str_replace('_', ' ', (string) ($c['field'] ?? '?')) . ' ' . $op . ($needsValue ? ' ' . $value : '');
    }

    private static function same($a, $b): bool
    {
        if (is_numeric($a) && is_numeric($b)) {
            return $a + 0 == $b + 0;
        }

        return mb_strtolower((string) $a) === mb_strtolower((string) $b);
    }

    private static function list($value): array
    {
        $items = is_array($value) ? $value : explode(',', (string) $value);

        return array_map(fn ($v) => mb_strtolower(trim((string) $v)), $items);
    }
}
