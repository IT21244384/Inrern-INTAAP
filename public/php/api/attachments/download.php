<?php
/** GET /php/api/attachments/download.php?id= — only for users of the same company with access to the module. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
use Vms\Files;
Api::method('GET');
$user = Api::requireUser();
$a = DB::one('SELECT * FROM attachments WHERE id = ? AND account_company_id = ?', [(int) Api::query('id'), $user['account_company_id']]);
if (!$a) {
    Api::fail('File not found.', 404);
}
Api::requireUser(Entities::get($a['entity'])['module']);
Files::send($a['stored_name'], $a['mime'], $a['original_name']);
