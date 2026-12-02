<?php
declare(strict_types=1);

namespace Vms;

use DateTimeImmutable;

/** The eight Vehicle Management reports. Each returns plain rows; the page works out totals from the columns. */
final class Fleet
{
    public const REPORTS = ['lease-summary', 'hp-summary', 'income-summary', 'recharge-summary', 'sub-company-summary', 'finance-liability', 'total-income-summary', 'pl-summary'];

    private static function vehicles(int $company): array
    {
        return Database::all(
            'SELECT v.*, fc.name AS finance_company, cu.name AS customer, vc.name AS vehicle_company
               FROM vehicles v
          LEFT JOIN parties fc ON fc.id = v.finance_company_id
          LEFT JOIN parties cu ON cu.id = v.customer_id
          LEFT JOIN parties vc ON vc.id = v.vehicle_company_id
              WHERE v.account_company_id = ?',
            [$company]
        );
    }

    private static function sum(array $rows, callable $f): float
    {
        return round(array_sum(array_map($f, $rows)), 2);
    }

    /** @return array<string,array> groups in name order */
    private static function groupBy(array $rows, callable $key): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[$key($r)][] = $r;
        }
        ksort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return $out;
    }

    /** Finance still to pay, split over five years. The balloon falls in the year the agreement ends (year 5 if later). */
    private static function liability(array $v): array
    {
        $start = new DateTimeImmutable($v['finance_start']);
        $now = new DateTimeImmutable('today');
        $elapsed = ((int) $now->format('Y') - (int) $start->format('Y')) * 12 + (int) $now->format('n') - (int) $start->format('n');
        $left = max(0, min((int) $v['finance_months'], (int) $v['finance_months'] - $elapsed));
        $years = [];
        for ($y = 1; $y <= 5; $y++) {
            $years[$y] = min(12, max(0, $left - 12 * ($y - 1))) * (float) $v['monthly_cost'];
        }
        $balloon = $left > 0 ? (float) $v['balloon'] : 0.0;
        if ($balloon) {
            $years[min(5, intdiv($left - 1, 12) + 1)] += $balloon;
        }
        return ['cost' => $left * (float) $v['monthly_cost'], 'balloon' => $balloon, 'years' => $years];
    }

    private static function financeRows(array $vehicles, bool $byType): array
    {
        $rows = [];
        foreach (self::groupBy($vehicles, fn ($v) => ($v['finance_company'] ?? 'No finance company') . ($byType ? "\t" . $v['finance_type'] : '')) as $key => $list) {
            [$company, $type] = explode("\t", $key) + [1 => ''];
            $l = array_map(self::liability(...), $list);
            $row = ['company' => $company, 'finance_type' => $type, 'count' => count($list), 'cost' => self::sum($list, fn ($v) => $v['monthly_cost']),
                'cost_liability' => self::sum($l, fn ($x) => $x['cost']), 'balloon' => self::sum($l, fn ($x) => $x['balloon'])];
            $row['total'] = round($row['cost_liability'] + $row['balloon'], 2);
            for ($y = 1; $y <= 5; $y++) {
                $row["y$y"] = self::sum($l, fn ($x) => $x['years'][$y]);
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /** @return array{title:string,description:string,columns:array,rows:array} */
    public static function report(string $slug, int $company): array
    {
        $c = fn (string $key, string $label, string $type = 'text', bool $total = false): array => compact('key', 'label', 'type', 'total');
        $m = fn (string $key, string $label): array => $c($key, $label, 'money', true);
        $n = fn (string $key, string $label): array => $c($key, $label, 'number', true);
        $all = self::vehicles($company);
        $fleet = array_filter($all, fn ($v) => $v['fleet_status'] === 'Current');
        $years = array_map(fn ($y) => $m("y$y", "Year-$y"), range(1, 5));
        $liabilityColumns = [$n('count', 'No Of Vehicle'), $m('cost', 'Cost(M)'), $m('cost_liability', 'Cost Liability'), $m('balloon', 'Balloon'), $m('total', 'Total Liability'), ...$years];
        $rows = [];

        switch ($slug) {
            case 'lease-summary':
            case 'hp-summary':
                $type = $slug === 'hp-summary' ? 'HP' : 'Lease';
                return [
                    'title' => "$type Summary", 'description' => 'What is still to pay to each finance company, with the next five years.',
                    'columns' => [$c('company', 'Finance Company', 'primary'), ...$liabilityColumns],
                    'rows' => self::financeRows(array_filter($fleet, fn ($v) => $v['finance_type'] === $type), false),
                ];
            case 'finance-liability':
                return [
                    'title' => 'Finance Liability', 'description' => 'All lease and HP liability by finance company and finance type.',
                    'columns' => [$c('company', 'Finance Company', 'primary'), $c('finance_type', 'Finance Type', 'badge'), ...$liabilityColumns],
                    'rows' => self::financeRows(array_filter($fleet, fn ($v) => $v['finance_type'] !== 'Cash'), true),
                ];
            case 'income-summary':
                foreach (self::groupBy(array_filter($fleet, fn ($v) => $v['customer']), fn ($v) => $v['customer']) as $customer => $list) {
                    $rental = self::sum($list, fn ($v) => $v['monthly_rental']);
                    $cost = self::sum($list, fn ($v) => $v['monthly_cost']);
                    $rows[] = ['customer' => $customer, 'count' => count($list), 'rental' => $rental, 'cost' => $cost, 'profit' => round($rental - $cost, 2),
                        'margin' => $rental ? round(($rental - $cost) / $rental * 100, 1) : 0, 'annual' => $rental * 12];
                }
                return [
                    'title' => 'Income Summary', 'description' => 'Monthly rental, finance cost and profit for each customer with vehicles on hire.',
                    'columns' => [$c('customer', 'Customer', 'primary'), $n('count', 'No Of Vehicle'), $m('rental', 'Rental(M)'), $m('cost', 'Cost(M)'), $m('profit', 'Profit(M)'), $c('margin', 'Profit%', 'percent'), $m('annual', 'Rental Sales (12M)')],
                    'rows' => $rows,
                ];
            case 'sub-company-summary':
                foreach (self::groupBy($fleet, fn ($v) => $v['vehicle_company']) as $name => $list) {
                    $hire = count(array_filter($list, fn ($v) => $v['customer_id']));
                    $rental = self::sum($list, fn ($v) => $v['monthly_rental']);
                    $cost = self::sum($list, fn ($v) => $v['monthly_cost']);
                    $rows[] = ['company' => $name, 'count' => count($list), 'hire' => $hire, 'use' => round($hire / count($list) * 100, 1), 'rental' => $rental, 'cost' => $cost, 'profit' => round($rental - $cost, 2)];
                }
                return [
                    'title' => 'Sub Company Summary', 'description' => 'Fleet size, utilisation and monthly profit for each vehicle company.',
                    'columns' => [$c('company', 'Vehicle Company', 'primary'), $n('count', 'No Of Vehicle'), $n('hire', 'On Hire'), $c('use', 'Utilisation', 'percent'), $m('rental', 'Rental(M)'), $m('cost', 'Cost(M)'), $m('profit', 'Profit(M)')],
                    'rows' => $rows,
                ];
            case 'pl-summary':
                foreach (self::groupBy($fleet, fn ($v) => $v['type']) as $type => $list) {
                    $rental = self::sum($list, fn ($v) => $v['monthly_rental']);
                    $cost = self::sum(array_filter($list, fn ($v) => $v['customer_id']), fn ($v) => $v['monthly_cost']);
                    $lost = self::sum(array_filter($list, fn ($v) => !$v['customer_id']), fn ($v) => $v['monthly_cost']);
                    $rows[] = ['type' => $type, 'count' => count($list), 'rental' => $rental, 'cost' => $cost, 'profit' => round($rental - $cost, 2), 'lost' => $lost, 'net' => round($rental - $cost - $lost, 2)];
                }
                return [
                    'title' => 'P&L Summary', 'description' => 'Monthly profit by vehicle type. Lost(M) is the finance cost of vehicles that are off hire.',
                    'columns' => [$c('type', 'Vehicle Type', 'primary'), $n('count', 'No Of Vehicle'), $m('rental', 'Rental(M)'), $m('cost', 'Cost(M)'), $m('profit', 'Profit(M)'), $m('lost', 'Lost(M)'), $m('net', 'Net(M)')],
                    'rows' => $rows,
                ];
            case 'recharge-summary':
                $recharges = Database::all('SELECT * FROM recharges WHERE account_company_id = ?', [$company]);
                foreach (self::groupBy($recharges, fn ($r) => $r['recharge_type']) as $type => $list) {
                    $cost = self::sum($list, fn ($r) => $r['cost']);
                    $charge = self::sum($list, fn ($r) => $r['charge']);
                    $rows[] = ['type' => $type, 'count' => count($list), 'approved' => count(array_filter($list, fn ($r) => $r['approved'])), 'cost' => $cost, 'charge' => $charge,
                        'profit' => round($charge - $cost, 2), 'paid' => self::sum(array_filter($list, fn ($r) => $r['paid']), fn ($r) => $r['charge'])];
                }
                return [
                    'title' => 'Recharge Summary', 'description' => 'Recharges by type: what they cost and what was charged on.',
                    'columns' => [$c('type', 'Recharge Type', 'primary'), $n('count', 'Count'), $n('approved', 'Approved'), $m('cost', 'Recharge Cost'), $m('charge', 'Recharge Charge'), $m('profit', 'Profit'), $m('paid', 'Paid')],
                    'rows' => $rows,
                ];
            case 'total-income-summary':
                $recharges = Database::all('SELECT recharge_date, charge FROM recharges WHERE account_company_id = ? AND approved = 1', [$company]);
                $first = new DateTimeImmutable('first day of this month');
                for ($k = 11; $k >= 0; $k--) {
                    $month = $first->modify("-$k months");
                    $key = $month->format('Y-m');
                    $end = $month->format('Y-m-t');
                    // A vehicle earns rental in a month if it was financed by then and not yet sold.
                    $rental = self::sum(array_filter($all, fn ($v) => $v['customer_id'] && $v['finance_start'] <= $end && (!$v['resale_date'] || $v['resale_date'] > $end)), fn ($v) => $v['monthly_rental']);
                    $resales = self::sum(array_filter($all, fn ($v) => str_starts_with((string) $v['resale_date'], $key)), fn ($v) => $v['resale_price']);
                    $sales = self::sum(array_filter($recharges, fn ($r) => str_starts_with($r['recharge_date'], $key)), fn ($r) => $r['charge']);
                    $rows[] = ['month' => $month->format('M Y'), 'sort' => $key, 'rental' => $rental, 'resales' => $resales, 'recharges' => $sales, 'total' => round($rental + $resales + $sales, 2)];
                }
                return [
                    'title' => 'Total Income Summary', 'description' => 'Income for the last 12 months from rentals, vehicle resales and recharges.',
                    'columns' => [$c('month', 'Month', 'primary'), $m('rental', 'Rental Sales'), $m('resales', 'Vehicle Resales'), $m('recharges', 'Recharge Sales'), $m('total', 'Total Sales')],
                    'rows' => $rows,
                ];
        }
        Api::fail('Unknown report.', 404);
    }
}
