<?php
/** POST /php/api/po/decide.php — JSON body: id, action (approve | reject | close). */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Po;
Api::method('POST');
$user = Api::requireUser('po');
if (!Po::canApprove($user)) {
    Api::fail("You can't approve purchase orders.", 403);
}
$in = Api::input();
$po = Po::find((int) ($in['id'] ?? 0), $user['account_company_id']);
$action = Api::str($in, 'action');
$rules = ['approve' => ['Awaiting approval', 'Approved'], 'reject' => ['Awaiting approval', 'Rejected'], 'close' => ['Approved', 'Closed']];
if (!isset($rules[$action])) {
    Api::fail('Unknown action.', 400);
}
[$from, $to] = $rules[$action];
if ($po['status'] !== $from) {
    Api::fail('Only an order that is ' . strtolower($from) . ' can be ' . strtolower($to) . '.', 409);
}
$limit = (float) $user['po_approval_limit'];
if ($action === 'approve' && $limit > 0 && $po['total'] > $limit) {
    Api::fail('This order is over your approval limit of £' . number_format($limit, 2) . '.', 403);
}
$data = ['status' => $to];
if ($action !== 'close') {
    $data += ['approved_by' => $user['id'], 'approved_at' => date('Y-m-d H:i:s')];
}
DB::update('purchase_orders', $data, $po['id'], $user['account_company_id']);
Api::ok(null, $po['po_number'] . ' ' . strtolower($to) . '.');
