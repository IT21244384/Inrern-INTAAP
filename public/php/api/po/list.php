<?php
/** GET /php/api/po/list.php — every PO with its totals; the page filters by status and department. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
use Vms\Po;
Api::method('GET');
$user = Api::requireUser('po');
$c = $user['account_company_id'];
$rows = DB::all(Po::SELECT . ' ORDER BY p.po_date DESC, p.po_number DESC', ['c' => $c]);
$lists = [];
foreach (['suppliers', 'projects', 'departments', 'costCentres'] as $list) {
    $lists[$list] = Entities::listOptions($list, $c);
}
Api::ok($rows, '', [
    'counted' => Po::COUNTED, 'statuses' => Po::STATUSES, 'options' => $lists, 'vehicle_reg' => $user['vehicle_reg_on_po'],
    'regs' => array_column(DB::all("SELECT registration FROM vehicles WHERE account_company_id = ? AND registration <> '' AND fleet_status = 'Current' ORDER BY registration", [$c]), 'registration'),
    'can_create' => Po::canCreate($user),
]);
