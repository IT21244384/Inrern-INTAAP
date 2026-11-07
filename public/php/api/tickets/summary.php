<?php
/** GET /php/api/tickets/summary.php — figures for the Support Ticket dashboard. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;

Api::method('GET');
$user = Api::requireUser();
$c = ['c' => $user['account_company_id']];

$byStatus = [];
foreach (DB::all('SELECT status, COUNT(*) AS n FROM tickets WHERE account_company_id = :c GROUP BY status', $c) as $r) {
    $byStatus[$r['status']] = (int) $r['n'];
}

Api::ok([
    'open' => ($byStatus['Pending'] ?? 0) + ($byStatus['In Progress'] ?? 0),
    'urgent_open' => (int) DB::scalar(
        "SELECT COUNT(*) FROM tickets WHERE account_company_id = :c AND status <> 'Complete' AND priority = 'Urgent'",
        $c
    ),
    'by_status' => [
        'Pending' => $byStatus['Pending'] ?? 0,
        'In Progress' => $byStatus['In Progress'] ?? 0,
        'Complete' => $byStatus['Complete'] ?? 0,
    ],
    'open_by_type' => DB::all(
        "SELECT tt.main_type AS label, COUNT(*) AS value
           FROM tickets t JOIN ticket_types tt ON tt.id = t.ticket_type_id
          WHERE t.account_company_id = :c AND t.status <> 'Complete'
       GROUP BY tt.main_type ORDER BY value DESC",
        $c
    ),
    'urgent_queue' => DB::all(
        "SELECT ref, status, description, updated_at FROM tickets
          WHERE account_company_id = :c AND status <> 'Complete' AND priority = 'Urgent'
       ORDER BY updated_at DESC LIMIT 5",
        $c
    ),
]);
