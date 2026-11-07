<?php
/** POST /php/api/tickets/create.php — JSON body; returns the new ticket. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Validator;

Api::method('POST');
$user = Api::requireUser();
$company = $user['account_company_id'];
$in = Api::input();

$typeId = (int) ($in['ticket_type_id'] ?? 0);
$priority = Api::str($in, 'priority');
$description = Api::str($in, 'description');
$assignedTo = (int) ($in['assigned_to'] ?? 0) ?: $user['id'];
$vehicleId = (int) ($in['vehicle_id'] ?? 0) ?: null;
$taskDate = Api::str($in, 'task_date');

$v = new Validator();
if (!$typeId || !DB::scalar('SELECT 1 FROM ticket_types WHERE id = ? AND account_company_id = ?', [$typeId, $company])) {
    $v->add('ticket_type_id', 'Choose a main type and sub type.');
}
$v->required('priority', $priority, 'Choose a priority.')
  ->oneOf('priority', $priority, ['Urgent', 'Standard'], 'Choose a priority.')
  ->required('description', $description, 'Describe the issue.')
  ->length('description', $description, 10, 500, 'Use between 10 and 500 characters.')
  ->date('task_date', $taskDate, 'Enter a valid date.');
if (!DB::scalar('SELECT 1 FROM users WHERE id = ? AND account_company_id = ?', [$assignedTo, $company])) {
    $v->add('assigned_to', 'Choose someone from your company.');
}
if ($vehicleId && !DB::scalar('SELECT 1 FROM vehicles WHERE id = ? AND account_company_id = ?', [$vehicleId, $company])) {
    $v->add('vehicle_id', 'Choose a vehicle from your fleet.');
}
$v->failIfInvalid();

$pdo = DB::connection();
$pdo->beginTransaction();
$next = (int) DB::scalar(
    "SELECT COALESCE(MAX(CAST(SUBSTR(ref, 5) AS INTEGER)), 0) + 1 FROM tickets WHERE account_company_id = ?",
    [$company]
);
$now = date('Y-m-d H:i:s');
$id = DB::insert('tickets', [
    'account_company_id' => $company,
    'ref' => sprintf('RVS-%04d', $next),
    'ticket_type_id' => $typeId,
    'priority' => $priority,
    'status' => 'Pending',
    'description' => $description,
    'created_by' => $user['id'],
    'assigned_to' => $assignedTo,
    'vehicle_id' => $vehicleId,
    'task_date' => $taskDate ?: null,
    'created_at' => $now,
    'updated_at' => $now,
]);
$pdo->commit();

Api::ok(DB::one('SELECT id, ref FROM tickets WHERE id = ?', [$id]), sprintf('Ticket RVS-%04d created.', $next));
