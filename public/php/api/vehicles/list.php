<?php
/** GET /php/api/vehicles/list.php?fleet_status=Current|De-fleeted|Expired */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;

Api::method('GET');
$user = Api::requireUser();
$c = $user['account_company_id'];

$status = Api::query('fleet_status', 'Current');
if (!in_array($status, ['Current', 'De-fleeted', 'Expired'], true)) {
    Api::fail('Unknown fleet status.', 400);
}

$rows = DB::all(
    'SELECT v.id, v.fleet_no, v.registration, v.make, v.model, v.type, v.tracker,
            COALESCE(f.name, \'Owned\') AS finance_company, v.monthly_cost, v.fleet_status
       FROM vehicles v LEFT JOIN finance_companies f ON f.id = v.finance_company_id
      WHERE v.account_company_id = ? AND v.fleet_status = ?
   ORDER BY v.fleet_no',
    [$c, $status]
);
foreach ($rows as &$row) {
    $row['monthly_cost'] = (float) $row['monthly_cost'];
}
unset($row); // break the reference before $rows is used again

$counts = [];
foreach (DB::all('SELECT fleet_status, COUNT(*) AS n FROM vehicles WHERE account_company_id = ? GROUP BY fleet_status', [$c]) as $r) {
    $counts[$r['fleet_status']] = (int) $r['n'];
}

Api::ok($rows, '', [
    'fleet_status' => $status,
    'counts' => ['Current' => $counts['Current'] ?? 0, 'De-fleeted' => $counts['De-fleeted'] ?? 0, 'Expired' => $counts['Expired'] ?? 0],
]);
