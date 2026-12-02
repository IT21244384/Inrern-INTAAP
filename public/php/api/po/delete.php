<?php
/** POST /php/api/po/delete.php — JSON body: id. Only draft and rejected orders can be deleted. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Po;
Api::method('POST');
$user = Api::requireUser('po');
$po = Po::find((int) (Api::input()['id'] ?? 0), $user['account_company_id']);
if (!Po::canCreate($user) || !in_array($po['status'], ['Draft', 'Rejected'], true)) {
    Api::fail('Only a draft or rejected order can be deleted.', 409);
}
DB::run('DELETE FROM purchase_orders WHERE id = ? AND account_company_id = ?', [$po['id'], $user['account_company_id']]);
Api::ok(null, $po['po_number'] . ' deleted.');
