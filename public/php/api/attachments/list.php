<?php
/** GET /php/api/attachments/list.php?entity=ticket|recharge|invoice&id= */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Database as DB;
use Vms\Entities;
Api::method('GET');
$entity = Api::query('entity');
$user = Api::requireUser(Entities::get($entity)['module']);
Api::ok(DB::all(
    'SELECT id, original_name, mime, size, created_at FROM attachments WHERE account_company_id = ? AND entity = ? AND entity_id = ? ORDER BY id',
    [$user['account_company_id'], $entity, (int) Api::query('id')]
));
