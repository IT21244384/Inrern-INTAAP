<?php
/** GET /php/api/po/get.php?id= — one PO with its lines, invoices and what this user may do with it. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Po;
Api::method('GET');
$user = Api::requireUser('po');
$po = Po::find((int) Api::query('id'), $user['account_company_id']);
$po['lines'] = DB::all('SELECT description, quantity, unit_price FROM po_lines WHERE po_id = ? ORDER BY id', [$po['id']]);
$po['invoices'] = DB::all('SELECT number, invoice_date, amount, paid FROM invoices WHERE po_id = ? ORDER BY invoice_date', [$po['id']]);
Api::ok($po, '', [
    'can_edit' => Po::canCreate($user) && in_array($po['status'], Po::EDITABLE, true),
    'can_decide' => Po::canApprove($user) && $po['status'] === 'Awaiting approval',
    'can_close' => Po::canApprove($user) && $po['status'] === 'Approved',
    'can_delete' => Po::canCreate($user) && in_array($po['status'], ['Draft', 'Rejected'], true),
]);
