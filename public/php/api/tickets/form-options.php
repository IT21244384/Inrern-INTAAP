<?php
/** GET /php/api/tickets/form-options.php — dropdown data for the New Ticket form. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;

Api::method('GET');
$user = Api::requireUser();
$c = ['c' => $user['account_company_id']];

$types = [];
foreach (DB::all('SELECT id, main_type, sub_type FROM ticket_types WHERE account_company_id = :c ORDER BY main_type, sub_type', $c) as $t) {
    $types[$t['main_type']][] = ['id' => (int) $t['id'], 'label' => $t['sub_type']];
}

Api::ok([
    'types' => $types,
    'users' => DB::all('SELECT id, name, initials FROM users WHERE account_company_id = :c ORDER BY name', $c),
    'vehicles' => DB::all(
        "SELECT id, fleet_no, registration, make, model FROM vehicles
          WHERE account_company_id = :c AND fleet_status = 'Current' ORDER BY fleet_no",
        $c
    ),
]);
