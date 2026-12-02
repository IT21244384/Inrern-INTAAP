<?php
/** POST /php/api/records/save.php — JSON body: entity, id (empty to create), then one key per field. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
use Vms\Form;
use Vms\Records;
use Vms\Validator;
Api::method('POST');
$in = Api::input();
$entity = Api::str($in, 'entity');
$def = Entities::get($entity);
$user = Api::requireUser($def['module'], $def['adminOnly']);
$c = $user['account_company_id'];
$id = (int) ($in['id'] ?? 0);

$current = null;
if ($id) {
    $current = DB::one("SELECT * FROM {$def['table']} WHERE id = ? AND account_company_id = ?", [$id, $c]);
    foreach ($def['fixed'] as $k => $value) {
        if ($current && $current[$k] !== $value) {
            $current = null;
        }
    }
    if (!$current) {
        Api::fail('That record no longer exists.', 404);
    }
}

$v = new Validator();
$data = Form::read($def['fields'], $in, $c, $v, $current);
$data = Records::prepare($entity, $data, $current, $user, $v);
$v->failIfInvalid();

if ($current) {
    DB::update($def['table'], $data, $id, $c);
} else {
    $id = DB::insert($def['table'], $data + $def['fixed'] + ['account_company_id' => $c]);
}
Api::ok(['id' => $id], $def['title'] . ($current ? ' saved.' : ' added.'));
