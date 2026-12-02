<?php
/** GET /php/api/users/list.php — staff accounts with access and PO permissions. Administrators only. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
use Vms\Users;
Api::method('GET');
$user = Api::requireUser('', true);
$rows = DB::all(
    'SELECT id, first_name, last_name, name, email, mobile, role, team, active, access_tickets, access_vehicles, access_po,
            po_can_create, po_can_approve, po_approval_limit
       FROM users WHERE account_company_id = ? ORDER BY name',
    [$user['account_company_id']]
);
Api::ok($rows, '', [
    'fields' => Users::fields(true), 'edit_fields' => Users::fields(false), 'permission_fields' => Users::permissionFields(),
    'options' => ['Team' => Entities::listOptions('Team', $user['account_company_id'])],
]);
