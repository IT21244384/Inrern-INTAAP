<?php
/**
 * POST /php/api/tickets/upload.php — multipart: ticket_id, file.
 * Used by Dropzone after the ticket is created. Files are stored outside the
 * web root under storage/uploads with a random name.
 */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;

const MAX_BYTES = 10 * 1024 * 1024;
const ALLOWED = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'application/pdf' => 'pdf'];

Api::method('POST');
$user = Api::requireUser();

$ticketId = (int) ($_POST['ticket_id'] ?? 0);
if (!DB::scalar('SELECT 1 FROM tickets WHERE id = ? AND account_company_id = ?', [$ticketId, $user['account_company_id']])) {
    Api::fail('Ticket not found.', 404);
}

$file = $_FILES['file'] ?? null;
if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
    Api::fail('The file did not upload. Try again.', 400);
}
if ($file['size'] > MAX_BYTES) {
    Api::fail('Files must be 10 MB or smaller.', 422);
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
if (!isset(ALLOWED[$mime])) {
    Api::fail('Only PNG, JPG and PDF files can be attached.', 422);
}

$stored = bin2hex(random_bytes(16)) . '.' . ALLOWED[$mime];
$dir = dirname(__DIR__, 4) . '/storage/uploads';
if (!move_uploaded_file($file['tmp_name'], "$dir/$stored")) {
    Api::fail('The file could not be saved.', 500);
}

$id = DB::insert('ticket_attachments', [
    'ticket_id' => $ticketId,
    'original_name' => mb_substr(basename((string) $file['name']), 0, 200),
    'stored_name' => $stored,
    'mime' => $mime,
    'size' => (int) $file['size'],
    'created_at' => date('Y-m-d H:i:s'),
]);

Api::ok(['id' => $id], 'File attached.');
