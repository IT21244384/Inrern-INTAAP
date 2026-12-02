<?php
/** POST /php/api/account/profile.php — JSON body: first_name, last_name, email, mobile. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Form;
use Vms\Users;
use Vms\Validator;
Api::method('POST');
$user = Api::requireUser();
$v = new Validator();
$fields = array_filter(Users::fields(false), fn ($f) => in_array($f['name'], ['first_name', 'last_name', 'email', 'mobile'], true));
$data = Form::read($fields, Api::input(), $user['account_company_id'], $v);
Users::checkEmail($data['email'], $user['id'], $v);
$v->failIfInvalid();
DB::update('users', $data + Users::names($data['first_name'], $data['last_name']), $user['id'], $user['account_company_id']);
Api::ok(['user' => Api::currentUser()], 'Profile saved.');
