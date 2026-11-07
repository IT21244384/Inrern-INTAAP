<?php
/** GET /php/api/suppliers/list.php */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Po;

Api::method('GET');
$user = Api::requireUser();

$rows = DB::all(
    "SELECT s.id, s.name, s.contact, s.email, s.phone,
            (SELECT COUNT(*) FROM purchase_orders p
              WHERE p.supplier_id = s.id AND p.status IN ('Awaiting approval', 'Approved')) AS open_pos
       FROM suppliers s
      WHERE s.account_company_id = ?
   ORDER BY s.name",
    [$user['account_company_id']]
);

Api::ok($rows, '', ['count' => count($rows)]);
