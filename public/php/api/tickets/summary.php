<?php
/** GET /php/api/tickets/summary.php?scope=all|mine|assigned|group — figures for the Support Ticket dashboard. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
Api::method('GET');
$user = Api::requireUser('tickets');
$params = ['c' => $user['account_company_id']];
$scopes = ['all' => '', 'mine' => ' AND created_by = :me', 'assigned' => ' AND assigned_to = :me', 'group' => ' AND assigned_team = :team'];
$scope = Api::query('scope', 'all');
if (!isset($scopes[$scope])) {
    Api::fail('Unknown scope.', 400);
}
if ($scope === 'mine' || $scope === 'assigned') {
    $params['me'] = $user['id'];
} elseif ($scope === 'group') {
    $params['team'] = $user['team'];
}
$where = 'WHERE account_company_id = :c' . $scopes[$scope];

$status = ['Pending' => 0, 'In Progress' => 0, 'Complete' => 0];
$types = [];
foreach (DB::all("SELECT main_type, sub_type, status, COUNT(*) AS n FROM tickets $where GROUP BY main_type, sub_type, status ORDER BY main_type, sub_type", $params) as $r) {
    $status[$r['status']] += $r['n'];
    $types[$r['main_type']][$r['sub_type'] ?: 'Not set'][$r['status']] = $r['n'];
}
Api::ok([
    'open' => $status['Pending'] + $status['In Progress'],
    'urgent_open' => (int) DB::scalar("SELECT COUNT(*) FROM tickets $where AND status <> 'Complete' AND priority = 'Urgent'", $params),
    'by_status' => $status,
    'types' => $types,
    'urgent_queue' => DB::all("SELECT ref, status, description, updated_at FROM tickets $where AND status <> 'Complete' AND priority = 'Urgent' ORDER BY updated_at DESC LIMIT 5", $params),
]);
