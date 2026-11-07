<?php
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;

Api::method('POST');
$_SESSION = [];
session_destroy();
Api::ok(null, 'Signed out.');
