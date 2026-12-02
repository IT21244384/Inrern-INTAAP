<?php
/** POST /php/api/account/password.php — JSON body: current, next, confirm. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Users;
use Vms\Validator;
Api::method('POST');
$user = Api::requireUser();
$in = Api::input();
$get = fn (string $k): string => is_string($in[$k] ?? null) ? $in[$k] : '';
$hash = (string) DB::scalar('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
$v = new Validator();
if (!password_verify($get('current'), $hash)) {
    $v->add('current', 'Your current password is incorrect.');
}
Users::checkPassword('next', $get('next'), $v);
if ($get('next') === $get('current')) {
    $v->add('next', 'Choose a different password.');
}
if ($get('next') !== $get('confirm')) {
    $v->add('confirm', "The passwords don't match.");
}
$v->failIfInvalid();
DB::update('users', ['password_hash' => password_hash($get('next'), PASSWORD_DEFAULT)], $user['id'], $user['account_company_id']);
Api::ok(null, 'Password changed.');
