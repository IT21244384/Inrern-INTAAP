<?php
/**
 * GET /php/api/po/summary.php?month=YYYY-MM
 * Defaults to the latest month with PO activity. Departments with POs but no
 * budget are flagged "no_budget" rather than reported as a negative balance.
 */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Po;

Api::method('GET');
$user = Api::requireUser();
$c = $user['account_company_id'];
$counted = Po::countedSql();

$month = Api::query('month') ?: (string) DB::scalar(
    "SELECT SUBSTR(MAX(po_date), 1, 7) FROM purchase_orders p WHERE p.account_company_id = ? AND $counted",
    [$c]
);
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    Api::fail('Month must look like 2026-10.', 400);
}

$budgets = [];
foreach (Po::DEPARTMENTS as $dept) {
    $budget = (float) (DB::scalar(
        'SELECT amount FROM budgets WHERE account_company_id = ? AND department = ? AND month = ?',
        [$c, $dept, $month]
    ) ?: 0);
    $raised = round((float) DB::scalar(
        "SELECT COALESCE(SUM(total), 0) FROM purchase_orders p
          WHERE p.account_company_id = ? AND p.department = ? AND SUBSTR(p.po_date, 1, 7) = ? AND $counted",
        [$c, $dept, $month]
    ), 2);
    $remaining = round($budget - $raised, 2);
    $state = $budget == 0 ? ($raised > 0 ? 'no_budget' : 'ok') : ($remaining < 0 ? 'over' : 'ok');
    $budgets[] = compact('dept', 'budget', 'raised', 'remaining', 'state');
}

$all = DB::one(
    "SELECT COALESCE(SUM(total), 0) AS total, COALESCE(SUM(invoiced), 0) AS invoiced
       FROM purchase_orders p WHERE p.account_company_id = ? AND $counted",
    [$c]
);
$monthRow = DB::one(
    "SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS total FROM purchase_orders p
      WHERE p.account_company_id = ? AND SUBSTR(p.po_date, 1, 7) = ? AND $counted",
    [$c, $month]
);
$awaiting = DB::one(
    "SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS total FROM purchase_orders
      WHERE account_company_id = ? AND status = 'Awaiting approval'",
    [$c]
);

Api::ok([
    'month' => $month,
    'month_label' => (new DateTimeImmutable("$month-01"))->format('F Y'),
    'month_total' => round((float) $monthRow['total'], 2),
    'month_count' => (int) $monthRow['n'],
    'total' => round((float) $all['total'], 2),
    'invoiced' => round((float) $all['invoiced'], 2),
    'awaiting_count' => (int) $awaiting['n'],
    'awaiting_total' => round((float) $awaiting['total'], 2),
    'budgets' => $budgets,
]);
