<?php
/** GET returns the company profile. POST saves it (administrators only). */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Form;
use Vms\Validator;
$fields = [
    ['name' => 'name', 'label' => 'Company name', 'type' => 'text', 'required' => true, 'minLength' => 2, 'maxLength' => 120],
    ['name' => 'tax_number', 'label' => 'Tax number', 'type' => 'text', 'maxLength' => 40],
    ['name' => 'phone', 'label' => 'Telephone', 'type' => 'tel'],
    ['name' => 'email', 'label' => 'Email', 'type' => 'email'],
    ['name' => 'website', 'label' => 'Website', 'type' => 'text', 'maxLength' => 200, 'help' => 'Starts with https://'],
    ['name' => 'address', 'label' => 'Address', 'type' => 'textarea', 'maxLength' => 300, 'wide' => true],
];
$user = Api::requireUser();
$c = $user['account_company_id'];
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    Api::ok(DB::one('SELECT name, tax_number, phone, email, website, address FROM account_companies WHERE id = ?', [$c]), '', [
        'fields' => $fields,
        'admins' => DB::all("SELECT name, email, mobile FROM users WHERE account_company_id = ? AND role = 'admin' AND active = 1 ORDER BY name", [$c]),
        'can_edit' => $user['role'] === 'admin',
    ]);
}
Api::method('POST');
Api::requireUser('', true);
$v = new Validator();
$data = Form::read($fields, Api::input(), $c, $v);
$v->pattern('website', $data['website'], '~^https?://[^\s/.]+\.[^\s]+$~i', 'Enter a full web address starting with https://');
$v->failIfInvalid();
DB::run('UPDATE account_companies SET name = ?, tax_number = ?, phone = ?, email = ?, website = ?, address = ? WHERE id = ?', [...array_values($data), $c]);
Api::ok(['user' => Api::currentUser()], 'Company profile saved.');
