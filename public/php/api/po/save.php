<?php
/**
 * POST /php/api/po/save.php — JSON body: id (empty to create), po_date, supplier_id, project_id, department_id,
 * cost_centre_id, vehicle_reg, notes, submit (true = send for approval, false = draft), lines[].
 * Line errors come back as lines.<n>.<field>. The total is always worked out here.
 */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
use Vms\Form;
use Vms\Po;
use Vms\Validator;
Api::method('POST');
$user = Api::requireUser('po');
if (!Po::canCreate($user)) {
    Api::fail("You don't have permission to raise purchase orders.", 403);
}
$c = $user['account_company_id'];
$in = Api::input();
$id = (int) ($in['id'] ?? 0);
$current = $id ? Po::find($id, $c) : null;
if ($current && !in_array($current['status'], Po::EDITABLE, true)) {
    Api::fail("This order is {$current['status']}, so it can no longer be edited.", 409);
}

$req = ['required' => true];
$v = new Validator();
$data = Form::read([
    ['name' => 'po_date', 'label' => 'PO date', 'type' => 'date'] + $req,
    ['name' => 'supplier_id', 'label' => 'Supplier', 'type' => 'relation', 'list' => 'suppliers'] + $req,
    ['name' => 'project_id', 'label' => 'Project', 'type' => 'relation', 'list' => 'projects'] + $req,
    ['name' => 'department_id', 'label' => 'Department', 'type' => 'relation', 'list' => 'departments'] + $req,
    ['name' => 'cost_centre_id', 'label' => 'Cost centre', 'type' => 'relation', 'list' => 'costCentres'] + $req,
    ['name' => 'vehicle_reg', 'label' => 'Vehicle reg', 'type' => 'text', 'maxLength' => 15, 'required' => $user['vehicle_reg_on_po'] === 'required'],
    ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'maxLength' => 1000],
], $in, $c, $v, $current);
$data['vehicle_reg'] = $user['vehicle_reg_on_po'] === 'hidden' ? ($current['vehicle_reg'] ?? '') : strtoupper($data['vehicle_reg']);

$lines = array_values(array_filter((array) ($in['lines'] ?? []), 'is_array'));
if (!$lines || count($lines) > 100) {
    $v->add('lines', 'Add between 1 and 100 lines.');
}
$clean = [];
foreach ($lines as $i => $line) {
    $lv = new Validator();
    $row = Form::read([
        ['name' => 'description', 'label' => 'Description', 'type' => 'text', 'maxLength' => 200] + $req,
        ['name' => 'quantity', 'label' => 'Quantity', 'type' => 'money', 'min' => 0.01, 'max' => 100000] + $req,
        ['name' => 'unit_price', 'label' => 'Unit price', 'type' => 'money', 'max' => 10000000] + $req,
    ], $line, $c, $lv);
    foreach ($lv->errors() as $k => $message) {
        $v->add("lines.$i.$k", $message);
    }
    $clean[] = $row;
}
$v->failIfInvalid();

$data['total'] = round(array_sum(array_map(fn ($l) => round($l['quantity'] * $l['unit_price'], 2), $clean)), 2);
$data['status'] = empty($in['submit']) ? 'Draft' : 'Awaiting approval';
$data['approved_by'] = null;
$data['approved_at'] = null;

$pdo = DB::connection();
$pdo->beginTransaction();
if ($current) {
    DB::update('purchase_orders', $data, $id, $c);
    DB::run('DELETE FROM po_lines WHERE po_id = ?', [$id]);
    $number = $current['po_number'];
} else {
    $next = (int) DB::scalar('SELECT COALESCE(MAX(CAST(SUBSTR(po_number, 9) AS INTEGER)), 0) + 1 FROM purchase_orders WHERE account_company_id = ?', [$c]);
    $number = sprintf('PO-%s-%04d', substr($data['po_date'], 0, 4), $next);
    $id = DB::insert('purchase_orders', $data + ['account_company_id' => $c, 'po_number' => $number, 'created_by' => $user['id'], 'created_at' => date('Y-m-d H:i:s')]);
}
foreach ($clean as $l) {
    DB::insert('po_lines', ['po_id' => $id] + $l);
}
$pdo->commit();
Api::ok(['id' => $id, 'po_number' => $number], "$number " . ($data['status'] === 'Draft' ? 'saved as a draft.' : 'sent for approval.'));
