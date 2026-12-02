<?php
/** GET /php/api/overview/summary.php — one card per module; figures only for modules the user may open. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
Api::method('GET');
$user = Api::requireUser();
$c = $user['account_company_id'];
$count = fn (string $sql, array $p = []): int => (int) DB::scalar($sql, [$c, ...$p]);

$out = [];
if ($user['access_tickets']) {
    $out['tickets'] = [
        'open' => $count("SELECT COUNT(*) FROM tickets WHERE account_company_id = ? AND status <> 'Complete'"),
        'mine' => $count("SELECT COUNT(*) FROM tickets WHERE account_company_id = ? AND status <> 'Complete' AND assigned_to = ?", [$user['id']]),
    ];
}
if ($user['access_vehicles']) {
    $out['vehicles'] = [
        'fleet' => $count("SELECT COUNT(*) FROM vehicles WHERE account_company_id = ? AND fleet_status = 'Current'"),
        'hire' => $count("SELECT COUNT(*) FROM vehicles WHERE account_company_id = ? AND fleet_status = 'Current' AND customer_id IS NOT NULL"),
    ];
}
if ($user['access_po']) {
    $out['po'] = [
        'awaiting' => $count("SELECT COUNT(*) FROM purchase_orders WHERE account_company_id = ? AND status = 'Awaiting approval'"),
        'approved' => (float) DB::scalar("SELECT COALESCE(SUM(total), 0) FROM purchase_orders WHERE account_company_id = ? AND status IN ('Approved', 'Closed')", [$c]),
    ];
}
Api::ok($out);
