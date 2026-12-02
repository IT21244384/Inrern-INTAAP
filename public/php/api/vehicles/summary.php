<?php
/**
 * GET /php/api/vehicles/summary.php
 * Every figure is derived from the same fleet rows (current plus expired hires),
 * so the dashboard and the reports cannot disagree.
 */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
Api::method('GET');
$user = Api::requireUser('vehicles');
$c = $user['account_company_id'];
$fleet = DB::all(
    "SELECT v.*, fc.name AS finance_company, cu.name AS customer
       FROM vehicles v LEFT JOIN parties fc ON fc.id = v.finance_company_id LEFT JOIN parties cu ON cu.id = v.customer_id
      WHERE v.account_company_id = ? AND v.fleet_status = 'Current'",
    [$c]
);
$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$recent = date('Y-m-d', strtotime('-30 days'));
$group = function (array $rows, string $key, string $value): array {
    $out = [];
    foreach ($rows as $r) {
        $out[$r[$key]] = ($out[$r[$key]] ?? 0) + $r[$value];
    }
    arsort($out);
    return array_filter($out, fn ($n) => $n > 0);
};
$total = count($fleet);
$hired = array_filter($fleet, fn ($v) => $v['customer_id']);
$types = [];
foreach ($fleet as $v) {
    $t = &$types[$v['type']];
    $t ??= ['type' => $v['type'], 'count' => 0, 'rental' => 0, 'cost' => 0];
    $t['count']++;
    $t['rental'] += $v['monthly_rental'];
    $t['cost'] += $v['monthly_cost'];
    unset($t);
}
usort($types, fn ($a, $b) => $b['count'] <=> $a['count']);
$recharges = (float) DB::scalar('SELECT COALESCE(SUM(charge), 0) FROM recharges WHERE account_company_id = ? AND approved = 1 AND recharge_date BETWEEN ? AND ?', [$c, $monthStart, $today]);

Api::ok([
    'total' => $total,
    'on_hire' => count($hired),
    'new' => count(array_filter($fleet, fn ($v) => $v['reg_date'] >= $recent)),
    'sales' => round(array_sum(array_column($hired, 'monthly_rental')) + $recharges, 2),
    'recharges' => $recharges,
    'finances' => (float) array_sum(array_column($fleet, 'monthly_cost')),
    'financed' => count(array_filter($fleet, fn ($v) => $v['monthly_cost'] > 0)),
    'untracked' => count(array_filter($fleet, fn ($v) => !$v['tracker'])),
    'expired' => count(array_filter($fleet, fn ($v) => $v['contract_end'] && $v['contract_end'] < $today)),
    'with_open_tickets' => (int) DB::scalar("SELECT COUNT(DISTINCT vehicle_id) FROM tickets WHERE account_company_id = ? AND vehicle_id IS NOT NULL AND status <> 'Complete'", [$c]),
    'by_type' => $types,
    'by_customer' => $group(array_filter($hired, fn ($v) => $v['customer']), 'customer', 'monthly_rental'),
    'by_finance' => $group(array_filter($fleet, fn ($v) => $v['finance_company']), 'finance_company', 'monthly_cost'),
    'sales_by_type' => $group($hired, 'type', 'monthly_rental'),
]);
