<?php
/** POST /php/api/users/permissions.php — JSON body: id, po_can_create, po_can_approve, po_approval_limit. Administrators only. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Form;
use Vms\Users;
use Vms\Validator;
Api::method('POST');
$admin = Api::requireUser('po', true);
$in = Api::input();
$v = new Validator();
$data = Form::read(Users::permissionFields(), $in, $admin['account_company_id'], $v);
$v->failIfInvalid();
if (!DB::update('users', $data, (int) ($in['id'] ?? 0), $admin['account_company_id'])) {
    Api::fail('User not found.', 404);
}
Api::ok(null, 'Permissions saved.');
