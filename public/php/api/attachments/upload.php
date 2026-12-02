<?php
/** POST /php/api/attachments/upload.php — multipart: entity, id, file (PNG, JPG or PDF up to 10 MB). */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
use Vms\Files;
Api::method('POST');
$entity = trim((string) ($_POST['entity'] ?? ''));
$id = (int) ($_POST['id'] ?? 0);
$def = Entities::get($entity);
$user = Api::requireUser($def['module']);
if (!$def['files'] || !DB::scalar("SELECT 1 FROM {$def['table']} WHERE id = ? AND account_company_id = ?", [$id, $user['account_company_id']])) {
    Api::fail('Record not found.', 404);
}
$file = Files::receive('file', Files::DOCUMENTS, 10, 'PNG, JPG and PDF');
$fileId = DB::insert('attachments', [
    'account_company_id' => $user['account_company_id'], 'entity' => $entity, 'entity_id' => $id,
    'original_name' => $file['name'], 'stored_name' => $file['stored'], 'mime' => $file['mime'], 'size' => $file['size'],
    'created_at' => date('Y-m-d H:i:s'),
]);
Api::ok(['id' => $fileId], 'File attached.');
