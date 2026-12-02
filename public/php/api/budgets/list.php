<?php
/** GET /php/api/budgets/list.php?year=YYYY — budget and counted PO spend per project, department, cost centre and month. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
use Vms\Po;
Api::method('GET');
$user = Api::requireUser('po');
$c = $user['account_company_id'];
$year = (int) Api::query('year', date('Y'));
if ($year < 2000 || $year > 2100) {
    Api::fail('Choose a year between 2000 and 2100.', 400);
}
$names = 'JOIN po_dimensions pr ON pr.id = x.project_id JOIN po_dimensions d ON d.id = x.department_id JOIN po_dimensions cc ON cc.id = x.cost_centre_id';
$cols = 'pr.name AS project, d.name AS department, cc.name AS cost_centre, x.project_id, x.department_id, x.cost_centre_id';
$lines = [];
$add = function (array $rows, string $key) use (&$lines): void {
    foreach ($rows as $r) {
        $k = $r['project_id'] . '-' . $r['department_id'] . '-' . $r['cost_centre_id'];
        $lines[$k] ??= ['project' => $r['project'], 'department' => $r['department'], 'cost_centre' => $r['cost_centre'],
            'project_id' => $r['project_id'], 'department_id' => $r['department_id'], 'cost_centre_id' => $r['cost_centre_id'],
            'budget' => array_fill(0, 12, 0), 'spent' => array_fill(0, 12, 0)];
        $lines[$k][$key][(int) $r['m'] - 1] = round((float) $r['amount'], 2);
    }
};
$add(DB::all("SELECT $cols, SUBSTR(x.month, 6, 2) AS m, x.amount FROM budgets x $names WHERE x.account_company_id = ? AND SUBSTR(x.month, 1, 4) = ?", [$c, (string) $year]), 'budget');
$add(DB::all(
    "SELECT $cols, SUBSTR(x.po_date, 6, 2) AS m, SUM(x.total) AS amount FROM purchase_orders x $names
      WHERE x.account_company_id = ? AND SUBSTR(x.po_date, 1, 4) = ? AND " . Po::countedSql('x') . ' GROUP BY x.project_id, x.department_id, x.cost_centre_id, m',
    [$c, (string) $year]
), 'spent');
usort($lines, fn ($a, $b) => [$a['project'], $a['department'], $a['cost_centre']] <=> [$b['project'], $b['department'], $b['cost_centre']]);
$options = [];
foreach (['projects', 'departments', 'costCentres'] as $list) {
    $options[$list] = Entities::listOptions($list, $c);
}
Api::ok($lines, '', ['year' => $year, 'options' => $options, 'can_set' => Po::canApprove($user)]);
