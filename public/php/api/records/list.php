<?php
/**
 * GET /php/api/records/list.php?entity=<key>
 * Rows for any record type in src/Entities.php, with the form fields, table
 * columns and drop-down choices the page needs. Search and paging run in the DataTable.
 */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
Api::method('GET');
$def = Entities::get(Api::query('entity'));
$user = Api::requireUser($def['module'], $def['adminOnly']);

$where = 't.account_company_id = :c';
foreach (array_keys($def['fixed']) as $k) {
    $where .= " AND t.$k = :$k";
}
$rows = DB::all(
    "SELECT t.*{$def['extra']} FROM {$def['table']} t {$def['joins']} WHERE $where ORDER BY {$def['order']}",
    ['c' => $user['account_company_id']] + $def['fixed']
);

Api::ok($rows, '', [
    'title' => $def['title'],
    'fields' => $def['fields'],
    'columns' => $def['columns'],
    'files' => $def['files'],
    'options' => Entities::options($def['fields'], $user['account_company_id']),
]);
