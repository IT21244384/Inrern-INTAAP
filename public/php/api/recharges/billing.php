<?php
/** POST /php/api/recharges/billing.php — JSON body: ids and any of checked, paid, status_note. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
Api::method('POST');
$user = Api::requireUser('vehicles');
$in = Api::input();
$ids = array_filter(array_map('intval', (array) ($in['ids'] ?? [])));
if (!$ids || count($ids) > 500) {
    Api::fail('Select at least one recharge.', 422);
}
$set = [];
foreach (['checked', 'paid'] as $k) {
    if (isset($in[$k])) {
        $set[$k] = $in[$k] ? 1 : 0;
    }
}
if (isset($in['status_note'])) {
    $set['status_note'] = Api::str($in, 'status_note');
    if (mb_strlen($set['status_note']) > 200) {
        Api::fail('Use 200 characters or fewer.', 422, ['status_note' => 'Use 200 characters or fewer.']);
    }
}
if (!$set) {
    Api::fail('Nothing to update.', 422);
}
$marks = implode(',', array_fill(0, count($ids), '?'));
$n = DB::run(
    'UPDATE recharges SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($set))) . " WHERE account_company_id = ? AND approved = 1 AND id IN ($marks)",
    [...array_values($set), $user['account_company_id'], ...array_values($ids)]
);
Api::ok(['count' => $n], $n === 1 ? '1 recharge updated.' : "$n recharges updated.");
