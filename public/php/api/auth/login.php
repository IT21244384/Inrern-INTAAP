<?php
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Validator;

Api::method('POST');
$in = Api::input();
$email = strtolower(Api::str($in, 'email'));
$password = (string) ($in['password'] ?? '');

(new Validator())
    ->required('email', $email, 'Enter your email address.')
    ->email('email', $email, 'Enter a valid email address.')
    ->required('password', $password, 'Enter your password.')
    ->failIfInvalid();

$user = DB::one('SELECT id, password_hash FROM users WHERE email = ? AND active = 1', [$email]);
if (!$user || !password_verify($password, $user['password_hash'])) {
    Api::fail('That email and password combination is not recognised.', 401);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['csrf'] = bin2hex(random_bytes(16));

Api::ok(['user' => Api::currentUser(), 'csrf' => $_SESSION['csrf']], 'Signed in.');
