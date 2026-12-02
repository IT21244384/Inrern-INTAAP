<?php
/** POST /php/api/users/save.php — JSON body: id (empty to create) and the Users::fields(). Administrators only. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Form;
use Vms\Users;
use Vms\Validator;
Api::method('POST');
$admin = Api::requireUser('', true);
$c = $admin['account_company_id'];
$in = Api::input();
$id = (int) ($in['id'] ?? 0);
$current = $id ? DB::one('SELECT * FROM users WHERE id = ? AND account_company_id = ?', [$id, $c]) : null;
if ($id && !$current) {
    Api::fail('User not found.', 404);
}
$v = new Validator();
$password = is_string($in['password'] ?? null) ? $in['password'] : '';
$fields = array_filter(Users::fields(!$id), fn ($f) => $f['name'] !== 'password');
$data = Form::read($fields, $in, $c, $v, $current);
Users::checkEmail($data['email'], $id, $v);
if ($password !== '') {
    Users::checkPassword('password', $password, $v);
} elseif (!$id) {
    $v->add('password', 'Set a temporary password.');
}
if ($id === $admin['id'] && ($data['role'] !== 'admin' || !$data['active'])) {
    $v->add($data['active'] ? 'role' : 'active', "You can't remove your own administrator access.");
}
$v->failIfInvalid();
$data += Users::names($data['first_name'], $data['last_name']);
if ($password !== '') {
    $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
}
if ($id) {
    DB::update('users', $data, $id, $c);
} else {
    $id = DB::insert('users', $data + ['account_company_id' => $c]);
}
Api::ok(['id' => $id], 'User saved.');
