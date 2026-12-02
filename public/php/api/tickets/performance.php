<?php
/** GET /php/api/tickets/performance.php?user=&from=YYYY-MM-DD&to=YYYY-MM-DD */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
Api::method('GET');
$me = Api::requireUser('tickets');
$c = $me['account_company_id'];
$valid = fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$to = $valid(Api::query('to')) ? Api::query('to') : date('Y-m-d');
$from = $valid(Api::query('from')) ? Api::query('from') : date('Y-m-d', strtotime("$to -90 days"));
if ($from > $to) {
    Api::fail('From must be on or before To.', 422, ['from' => 'From must be on or before To.']);
}

$users = DB::all('SELECT id, name, email, mobile, team FROM users WHERE account_company_id = ? AND active = 1 ORDER BY name', [$c]);
$id = (int) (Api::query('user') ?: $me['id']);
$person = array_values(array_filter($users, fn ($u) => $u['id'] === $id))[0] ?? null;
if (!$person) {
    Api::fail('Staff member not found.', 404);
}

$rows = DB::all(
    'SELECT t.id, t.ref, t.kind, t.description, t.main_type, t.priority, t.status, t.rating, t.created_at, t.updated_at, t.completed_at,
            t.created_by, t.assigned_to, t.assigned_team, ab.name AS assigned_to_name
       FROM tickets t LEFT JOIN users ab ON ab.id = t.assigned_to
      WHERE t.account_company_id = :c AND DATE(t.created_at) BETWEEN :f AND :t
        AND (t.created_by = :id OR t.assigned_to = :id2 OR (t.assigned_team = :team AND t.assigned_team <> \'\'))
   ORDER BY t.updated_at DESC',
    ['c' => $c, 'f' => $from, 't' => $to, 'id' => $id, 'id2' => $id, 'team' => $person['team']]
);
$kpi = [];
foreach (['Ticket', 'Task', 'Meeting', 'Staging'] as $kind) {
    $of = array_filter($rows, fn ($r) => $r['kind'] === $kind);
    $kpi[] = [
        'kind' => $kind,
        'created' => count(array_filter($of, fn ($r) => $r['created_by'] === $id)),
        'assigned' => count(array_filter($of, fn ($r) => $r['assigned_to'] === $id)),
        'group' => count(array_filter($of, fn ($r) => $person['team'] !== '' && $r['assigned_team'] === $person['team'])),
    ];
}
$mine = array_filter($rows, fn ($r) => $r['assigned_to'] === $id);
$rated = array_filter($mine, fn ($r) => $r['rating'] > 0);
$done = array_filter($mine, fn ($r) => $r['status'] === 'Complete');
$days = array_map(fn ($r) => (strtotime($r['completed_at'] ?? $r['created_at']) - strtotime($r['created_at'])) / 86400, $done);

Api::ok($rows, '', [
    'users' => $users, 'person' => $person, 'from' => $from, 'to' => $to, 'kpi' => $kpi,
    'rating' => $rated ? round(array_sum(array_column($rated, 'rating')) / count($rated), 1) : null, 'rated' => count($rated),
    'completed' => count($done), 'avg_days' => $days ? round(array_sum($days) / count($days), 1) : null,
]);
