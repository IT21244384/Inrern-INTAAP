<?php
// Placeholder entry point; replaced by the app shell in a later commit.
declare(strict_types=1);

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/Api.php';

$csrf = Vms\Api::csrfToken();
?><!doctype html>
<html lang="en">
<head><meta name="csrf-token" content="<?= htmlspecialchars($csrf) ?>"><title>VMS</title></head>
<body>VMS</body>
</html>
