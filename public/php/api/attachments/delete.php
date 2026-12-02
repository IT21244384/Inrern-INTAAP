<?php
/** POST /php/api/attachments/delete.php — JSON body: id. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
use Vms\Files;
Api::method('POST');
$user = Api::requireUser();
$a = DB::one('SELECT * FROM attachments WHERE id = ? AND account_company_id = ?', [(int) (Api::input()['id'] ?? 0), $user['account_company_id']]);
if (!$a) {
    Api::fail('File not found.', 404);
}
Api::requireUser(Entities::get($a['entity'])['module']);
DB::run('DELETE FROM attachments WHERE id = ?', [$a['id']]);
@unlink(Files::dir() . '/' . $a['stored_name']);
Api::ok(null, 'File removed.');
