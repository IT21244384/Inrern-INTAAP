<?php
/** POST /php/api/vehicles/fleet-status.php — JSON body: id, status, and for De-fleeted: resale_date, resale_price. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Form;
use Vms\Validator;
Api::method('POST');
$user = Api::requireUser('vehicles');
$in = Api::input();
$id = (int) ($in['id'] ?? 0);
$v = (new Validator())->oneOf('status', Api::str($in, 'status') ?: '?', ['Current', 'De-fleeted'], 'Choose a fleet status.');
$data = ['fleet_status' => Api::str($in, 'status')];
if ($data['fleet_status'] === 'De-fleeted') {
    $data += Form::read([
        ['name' => 'resale_date', 'label' => 'Date sold', 'type' => 'date'],
        ['name' => 'resale_price', 'label' => 'Resale price', 'type' => 'money'],
    ], $in, $user['account_company_id'], $v);
    // a vehicle that leaves the fleet is off hire
    $data += ['customer_id' => null, 'contract_end' => null, 'monthly_rental' => 0];
} else {
    $data += ['resale_date' => null, 'resale_price' => 0];
}
$v->failIfInvalid();
if (!DB::update('vehicles', $data, $id, $user['account_company_id'])) {
    Api::fail('Vehicle not found.', 404);
}
Api::ok(null, $data['fleet_status'] === 'Current' ? 'Vehicle returned to the fleet.' : 'Vehicle de-fleeted.');
