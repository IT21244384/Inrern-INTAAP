<?php
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;

Api::method('GET');
Api::ok(['user' => Api::requireUser(), 'csrf' => Api::csrfToken()]);
