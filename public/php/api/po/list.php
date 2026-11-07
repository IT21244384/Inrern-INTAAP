<?php
/**
 * GET /php/api/po/list.php?status=active|all|<status>&department=<dept>
 * "active" (the default) returns only POs that count toward spend.
 * meta.totals sums the returned rows.
 */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Po;

Api::method('GET');
$user = Api::requireUser();

$status = Api::query('status', 'active');
$department = Api::query('department');
$where = ['p.account_company_id = :c'];
$params = ['c' => $user['account_company_id']];

if ($status === 'active') {
    $where[] = Po::countedSql();
} elseif ($status !== 'all') {
    if (!in_array($status, Po::STATUSES, true)) {
        Api::fail('Unknown status.', 400);
    }
    $where[] = 'p.status = :status';
    $params['status'] = $status;
}
if ($department !== '') {
    if (!in_array($department, Po::DEPARTMENTS, true)) {
        Api::fail('Unknown department.', 400);
    }
    $where[] = 'p.department = :dept';
    $params['dept'] = $department;
}

$rows = DB::all(
    'SELECT p.id, p.po_number, p.po_date, s.name AS supplier, p.department, p.total, p.invoiced,
            p.total - p.invoiced AS balance, p.status
       FROM purchase_orders p JOIN suppliers s ON s.id = p.supplier_id
      WHERE ' . implode(' AND ', $where) . '
   ORDER BY p.po_date DESC, p.po_number DESC',
    $params
);

$totals = ['total' => 0.0, 'invoiced' => 0.0, 'balance' => 0.0];
foreach ($rows as &$row) {
    foreach (['total', 'invoiced', 'balance'] as $k) {
        $row[$k] = round((float) $row[$k], 2);
        $totals[$k] += $row[$k];
    }
}
unset($row);
$totals = array_map(fn ($n) => round($n, 2), $totals);

Api::ok($rows, '', ['count' => count($rows), 'totals' => $totals, 'status' => $status]);
