<?php
declare(strict_types=1);

/**
 * โหลดกฎภาษีของปีภาษีจากฐานข้อมูล ในรูปแบบที่ tax-engine.js ใช้
 */
final class TaxRules
{
    public static function activeYear(PDO $pdo): ?int
    {
        $y = $pdo->query('SELECT year FROM tax_years WHERE is_active = 1 ORDER BY year DESC LIMIT 1')->fetchColumn();
        return $y === false ? null : (int) $y;
    }

    public static function load(PDO $pdo, ?int $year = null): ?array
    {
        $year ??= self::activeYear($pdo);
        if ($year === null) {
            return null;
        }

        $st = $pdo->prepare('SELECT notes FROM tax_years WHERE year = ?');
        $st->execute([$year]);
        $notes = $st->fetchColumn();
        if ($notes === false) {
            return null;
        }

        $st = $pdo->prepare('SELECT min_income, max_income, rate_pct FROM tax_brackets WHERE year = ? ORDER BY min_income');
        $st->execute([$year]);
        $brackets = array_map(fn($r) => [
            'min'  => (int) $r['min_income'],
            'max'  => $r['max_income'] === null ? null : (int) $r['max_income'],
            'rate' => (float) $r['rate_pct'],
        ], $st->fetchAll());

        $st = $pdo->prepare('SELECT income_type, label_th, pct, max_amount FROM tax_expense_rules WHERE year = ?');
        $st->execute([$year]);
        $expenses = [];
        foreach ($st->fetchAll() as $r) {
            $expenses[$r['income_type']] = [
                'label' => $r['label_th'],
                'pct'   => (float) $r['pct'],
                'max'   => $r['max_amount'] === null ? null : (int) $r['max_amount'],
            ];
        }

        $st = $pdo->prepare('SELECT * FROM tax_deduction_rules WHERE year = ? ORDER BY sort_order');
        $st->execute([$year]);
        $deductions = [];
        foreach ($st->fetchAll() as $r) {
            $deductions[$r['code']] = [
                'label'      => $r['label_th'],
                'max_amount' => $r['max_amount'] === null ? null : (int) $r['max_amount'],
                'max_pct'    => $r['max_pct'] === null ? null : (float) $r['max_pct'],
                'pct_base'   => $r['pct_base'],
                'per_unit'   => (bool) $r['per_unit'],
                'max_units'  => $r['max_units'] === null ? null : (int) $r['max_units'],
                'group'      => $r['group_code'],
                'sort'       => (int) $r['sort_order'],
            ];
        }

        $st = $pdo->prepare('SELECT group_code, label_th, max_amount, max_pct FROM tax_group_caps WHERE year = ?');
        $st->execute([$year]);
        $groups = [];
        foreach ($st->fetchAll() as $r) {
            $groups[$r['group_code']] = [
                'label'      => $r['label_th'],
                'max_amount' => $r['max_amount'] === null ? null : (int) $r['max_amount'],
                'max_pct'    => $r['max_pct'] === null ? null : (float) $r['max_pct'],
            ];
        }

        return [
            'year'       => $year,
            'notes'      => $notes,
            'brackets'   => $brackets,
            'expenses'   => $expenses,
            'deductions' => $deductions,
            'groups'     => $groups,
        ];
    }
}
