<?php
/**
 * GET /php/api/tickets/list.php?scope=open|mine|assigned|closed
 * Returns the tickets for the scope plus counts for every scope in meta.
 * Search, filters and paging run client-side in the DataTable.
 */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;

Api::method('GET');
$user = Api::requireUser();
$company = $user['account_company_id'];
$me = $user['id'];

$scopes = [
    'open' => ["t.status <> 'Complete'", []],
    'mine' => ["t.status <> 'Complete' AND t.created_by = :me", ['me' => $me]],
    'assigned' => ["t.status <> 'Complete' AND t.assigned_to = :me", ['me' => $me]],
    'closed' => ["t.status = 'Complete'", []],
];
$scope = Api::query('scope', 'open');
if (!isset($scopes[$scope])) {
    Api::fail('Unknown scope.', 400);
}

[$where, $params] = $scopes[$scope];
$rows = DB::all(
    "SELECT t.id, t.ref, tt.main_type, tt.sub_type, t.priority, t.status, t.description,
            t.created_by, cb.name AS created_by_name, cb.initials AS created_by_initials,
            t.assigned_to, ab.name AS assigned_to_name, ab.initials AS assigned_to_initials,
            v.fleet_no AS vehicle, t.task_date, t.updated_at,
            (SELECT COUNT(*) FROM ticket_attachments a WHERE a.ticket_id = t.id) AS attachments
       FROM tickets t
       JOIN ticket_types tt ON tt.id = t.ticket_type_id
  LEFT JOIN users cb ON cb.id = t.created_by
  LEFT JOIN users ab ON ab.id = t.assigned_to
  LEFT JOIN vehicles v ON v.id = t.vehicle_id
      WHERE t.account_company_id = :company AND $where
   ORDER BY t.ref DESC",
    ['company' => $company] + $params
);

$counts = [];
foreach ($scopes as $name => [$w, $p]) {
    $counts[$name] = (int) DB::scalar(
        "SELECT COUNT(*) FROM tickets t WHERE t.account_company_id = :company AND $w",
        ['company' => $company] + $p
    );
}

Api::ok($rows, '', ['scope' => $scope, 'counts' => $counts, 'total' => count($rows)]);
