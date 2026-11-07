<?php
/**
 * GET /php/api/vehicles/summary.php
 * Every figure is derived from the same current-fleet query, so dashboard and
 * reports cannot disagree; expired agreements are counted once per vehicle.
 */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;

Api::method('GET');
$user = Api::requireUser();
$c = ['c' => $user['account_company_id']];
$current = "FROM vehicles v LEFT JOIN finance_companies f ON f.id = v.finance_company_id
             WHERE v.account_company_id = :c AND v.fleet_status = 'Current'";

$total = (int) DB::scalar("SELECT COUNT(*) $current", $c);
$untracked = (int) DB::scalar("SELECT COUNT(*) $current AND v.tracker = 'No GPS'", $c);

Api::ok([
    'current' => $total,
    'monthly_cost' => (float) DB::scalar("SELECT COALESCE(SUM(v.monthly_cost), 0) $current", $c),
    'untracked' => $untracked,
    'untracked_pct' => $total ? (int) round($untracked / $total * 100) : 0,
    'expired' => (int) DB::scalar(
        "SELECT COUNT(DISTINCT id) FROM vehicles WHERE account_company_id = :c AND fleet_status = 'Expired'",
        $c
    ),
    'with_open_tickets' => (int) DB::scalar(
        "SELECT COUNT(DISTINCT vehicle_id) FROM tickets
          WHERE account_company_id = :c AND vehicle_id IS NOT NULL AND status <> 'Complete'",
        $c
    ),
    'by_type' => DB::all("SELECT v.type AS label, COUNT(*) AS value $current GROUP BY v.type ORDER BY value DESC", $c),
    'by_finance' => DB::all(
        "SELECT COALESCE(f.name, 'Owned') AS label, COUNT(*) AS value $current GROUP BY label ORDER BY value DESC",
        $c
    ),
]);
