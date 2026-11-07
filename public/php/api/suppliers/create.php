<?php
/** POST /php/api/suppliers/create.php — JSON body: name, contact, email, phone. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Validator;

Api::method('POST');
$user = Api::requireUser();
$company = $user['account_company_id'];
$in = Api::input();

$name = Api::str($in, 'name');
$contact = Api::str($in, 'contact');
$email = strtolower(Api::str($in, 'email'));
$phone = Api::str($in, 'phone');

$v = (new Validator())
    ->required('name', $name, 'Enter the supplier name.')
    ->length('name', $name, 2, 120, 'Use between 2 and 120 characters.')
    ->required('email', $email, 'Enter an email address.')
    ->email('email', $email, 'Enter a valid email address, e.g. name@supplier.co.uk')
    ->pattern('phone', $phone, '/^[0-9 +()\-]{7,20}$/', 'Use digits, spaces, + or brackets only.');
if ($name !== '' && DB::scalar(
    'SELECT 1 FROM suppliers WHERE account_company_id = ? AND LOWER(name) = LOWER(?)',
    [$company, $name]
)) {
    $v->add('name', 'A supplier with this name already exists.');
}
$v->failIfInvalid();

$id = DB::insert('suppliers', [
    'account_company_id' => $company,
    'name' => $name,
    'contact' => $contact ?: null,
    'email' => $email,
    'phone' => $phone ?: null,
    'created_at' => date('Y-m-d H:i:s'),
]);

Api::ok(['id' => $id, 'name' => $name], "$name added.");
