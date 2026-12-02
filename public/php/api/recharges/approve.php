<?php
/** POST /php/api/recharges/approve.php — JSON body: ids. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
Api::method('POST');
$user = Api::requireUser('vehicles');
$ids = array_filter(array_map('intval', (array) (Api::input()['ids'] ?? [])));
if (!$ids || count($ids) > 500) {
    Api::fail('Select at least one recharge.', 422);
}
$marks = implode(',', array_fill(0, count($ids), '?'));
$n = DB::run(
    "UPDATE recharges SET approved = 1, approved_at = ? WHERE account_company_id = ? AND approved = 0 AND id IN ($marks)",
    [date('Y-m-d H:i:s'), $user['account_company_id'], ...array_values($ids)]
);
Api::ok(['count' => $n], $n === 1 ? '1 recharge approved.' : "$n recharges approved.");
