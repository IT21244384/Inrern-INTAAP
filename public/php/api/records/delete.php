<?php
/** POST /php/api/records/delete.php — JSON body: entity, id. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
use Vms\Records;
Api::method('POST');
$in = Api::input();
$entity = Api::str($in, 'entity');
$def = Entities::get($entity);
$user = Api::requireUser($def['module'], $def['adminOnly']);
$id = (int) ($in['id'] ?? 0);

$where = 'id = :id AND account_company_id = :c';
foreach (array_keys($def['fixed']) as $k) {
    $where .= " AND $k = :$k";
}
if ($entity === 'recharge' && DB::scalar('SELECT approved FROM recharges WHERE id = ? AND account_company_id = ?', [$id, $user['account_company_id']])) {
    Api::fail('An approved recharge can no longer be deleted.', 409);
}
try {
    $n = DB::run("DELETE FROM {$def['table']} WHERE $where", ['id' => $id, 'c' => $user['account_company_id']] + $def['fixed']);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        Api::fail('This record is used by other records, so it cannot be deleted.', 409);
    }
    throw $e;
}
if (!$n) {
    Api::fail('That record no longer exists.', 404);
}
if ($def['files']) {
    Records::dropFiles($entity, $id);
}
Api::ok(null, $def['title'] . ' deleted.');
