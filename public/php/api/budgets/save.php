<?php
/** POST /php/api/budgets/save.php — JSON body: project_id, department_id, cost_centre_id, year, months[], amount. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Form;
use Vms\Po;
use Vms\Validator;
Api::method('POST');
$user = Api::requireUser('po');
if (!Po::canApprove($user)) {
    Api::fail('Only approvers and administrators can set budgets.', 403);
}
$c = $user['account_company_id'];
$in = Api::input();
$req = ['required' => true];
$v = new Validator();
$data = Form::read([
    ['name' => 'project_id', 'label' => 'Project', 'type' => 'relation', 'list' => 'projects'] + $req,
    ['name' => 'department_id', 'label' => 'Department', 'type' => 'relation', 'list' => 'departments'] + $req,
    ['name' => 'cost_centre_id', 'label' => 'Cost centre', 'type' => 'relation', 'list' => 'costCentres'] + $req,
    ['name' => 'year', 'label' => 'Year', 'type' => 'number', 'min' => 2000, 'max' => 2100, 'integer' => true] + $req,
    ['name' => 'amount', 'label' => 'Monthly amount', 'type' => 'money'] + $req,
], $in, $c, $v);
$months = array_unique(array_filter(array_map('intval', (array) ($in['months'] ?? [])), fn ($m) => $m >= 1 && $m <= 12));
if (!$months) {
    $v->add('months', 'Pick at least one month.');
}
$v->failIfInvalid();
$year = $data['year'];
unset($data['year']);
foreach ($months as $m) {
    DB::run(
        'INSERT INTO budgets (account_company_id, project_id, department_id, cost_centre_id, month, amount) VALUES (?, ?, ?, ?, ?, ?)
         ON CONFLICT (account_company_id, project_id, department_id, cost_centre_id, month) DO UPDATE SET amount = excluded.amount',
        [$c, $data['project_id'], $data['department_id'], $data['cost_centre_id'], sprintf('%d-%02d', $year, $m), $data['amount']]
    );
}
Api::ok(null, 'Budget set for ' . count($months) . (count($months) === 1 ? ' month.' : ' months.'));
