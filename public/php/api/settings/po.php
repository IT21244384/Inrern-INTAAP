<?php
/** POST /php/api/settings/po.php — JSON body: fy_start_month (1-12), vehicle_reg_on_po (hidden | optional | required). Administrators only. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Validator;
Api::method('POST');
$user = Api::requireUser('po', true);
$in = Api::input();
$data = ['fy_start_month' => (int) ($in['fy_start_month'] ?? 0), 'vehicle_reg_on_po' => Api::str($in, 'vehicle_reg_on_po')];
(new Validator())
    ->oneOf('fy_start_month', (string) $data['fy_start_month'], array_map('strval', range(1, 12)), 'Choose a month.')
    ->required('vehicle_reg_on_po', $data['vehicle_reg_on_po'], 'Choose an option.')
    ->oneOf('vehicle_reg_on_po', $data['vehicle_reg_on_po'], ['hidden', 'optional', 'required'], 'Choose an option.')
    ->failIfInvalid();
DB::run('UPDATE account_companies SET fy_start_month = ?, vehicle_reg_on_po = ? WHERE id = ?', [$data['fy_start_month'], $data['vehicle_reg_on_po'], $user['account_company_id']]);
Api::ok($data, 'Settings saved.');
