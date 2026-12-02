<?php
/**
 * GET /php/api/po/summary.php?month=YYYY-MM (default: this month)
 * Departments with POs but no budget are flagged "no_budget" rather than shown as a negative balance.
 */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Po;
Api::method('GET');
$user = Api::requireUser('po');
$c = $user['account_company_id'];
$month = Api::query('month', date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    Api::fail('Month must look like 2026-10.', 400);
}
$pos = DB::all(Po::SELECT . ' AND ' . Po::countedSql(), ['c' => $c]);
$inMonth = array_filter($pos, fn ($p) => str_starts_with($p['po_date'], $month));
$sum = fn (array $rows, string $k): float => round((float) array_sum(array_column($rows, $k)), 2);

$budgetRows = DB::all(
    'SELECT d.name AS dept, SUM(b.amount) AS amount FROM budgets b JOIN po_dimensions d ON d.id = b.department_id
      WHERE b.account_company_id = ? AND b.month = ? GROUP BY d.name',
    [$c, $month]
);
$budgetBy = array_column($budgetRows, 'amount', 'dept');
$budgets = [];
foreach (array_column(DB::all("SELECT name FROM po_dimensions WHERE account_company_id = ? AND kind = 'department' ORDER BY name", [$c]), 'name') as $dept) {
    $budget = (float) ($budgetBy[$dept] ?? 0);
    $raised = $sum(array_filter($inMonth, fn ($p) => $p['department'] === $dept), 'total');
    $remaining = round($budget - $raised, 2);
    $state = $budget == 0 ? ($raised > 0 ? 'no_budget' : 'ok') : ($remaining < 0 ? 'over' : 'ok');
    $budgets[] = compact('dept', 'budget', 'raised', 'remaining', 'state');
}

$fy = Po::financialYear((int) $user['fy_start_month']);
$today = date('Y-m-d');
$inFy = array_filter($pos, fn ($p) => in_array(substr($p['po_date'], 0, 7), $fy, true));
$invoices = DB::all('SELECT * FROM invoices WHERE account_company_id = ?', [$c]);
$monthInvoices = array_filter($invoices, fn ($i) => str_starts_with($i['invoice_date'], $month));
$payments = [];
foreach (['Bank', 'Card', 'Cash'] as $method) {
    $of = array_filter($invoices, fn ($i) => $i['payment_method'] === $method && in_array(substr($i['invoice_date'], 0, 7), $fy, true));
    $payments[$method] = ['paid' => $sum($of, 'paid'), 'total' => $sum($of, 'amount'), 'outstanding' => round($sum($of, 'amount') - $sum($of, 'paid'), 2), 'count' => count($of)];
}
$fyBudget = DB::all('SELECT month, SUM(amount) AS amount FROM budgets WHERE account_company_id = ? AND month BETWEEN ? AND ? GROUP BY month', [$c, $fy[0], $fy[11]]);
$fyBudget = array_column($fyBudget, 'amount', 'month');
$awaiting = array_filter($pos, fn ($p) => $p['status'] === 'Awaiting approval');

Api::ok([
    'month' => $month,
    'month_label' => (new DateTimeImmutable("$month-01"))->format('F Y'),
    'budget' => round((float) array_sum($budgetBy), 2),
    'month_total' => $sum($inMonth, 'total'),
    'month_count' => count($inMonth),
    'invoices_received' => $sum($monthInvoices, 'amount'),
    'invoices_pending' => $sum(array_filter($pos, fn ($p) => $p['status'] === 'Approved'), 'balance'),
    'awaiting_count' => count($awaiting),
    'awaiting_total' => $sum($awaiting, 'total'),
    'fy_label' => (new DateTimeImmutable($fy[0] . '-01'))->format('M Y') . ' – ' . (new DateTimeImmutable($fy[11] . '-01'))->format('M Y'),
    'fy_past' => $sum(array_filter($inFy, fn ($p) => $p['po_date'] < $today), 'total'),
    'fy_future' => $sum(array_filter($inFy, fn ($p) => $p['po_date'] >= $today), 'total'),
    'fy_chart' => array_map(fn ($m) => [
        'label' => (new DateTimeImmutable("$m-01"))->format('M y'), 'budget' => (float) ($fyBudget[$m] ?? 0),
        'po' => $sum(array_filter($inFy, fn ($p) => str_starts_with($p['po_date'], $m)), 'total'),
    ], $fy),
    'payments' => $payments,
    'budgets' => $budgets,
]);
