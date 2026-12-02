<?php
/**
 * Single-page entry. Every non-file URL lands here; the client router in
 * assets/js/core/router.js decides which page to render.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/Api.php';

$csrf = Vms\Api::csrfToken();
$user = is_file(Vms\Database::path()) ? Vms\Api::currentUser() : null;
$v = '0.2.2'; // cache-busting for app assets
$e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= $e($csrf) ?>">
  <title>VMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap">

  <link rel="stylesheet" href="/vendor/smart/smart.default.css">
  <link rel="stylesheet" href="/vendor/datatables/dataTables.dataTables.min.css">
  <link rel="stylesheet" href="/vendor/datatables/buttons.dataTables.min.css">
  <link rel="stylesheet" href="/vendor/datatables/responsive.dataTables.min.css">
  <link rel="stylesheet" href="/vendor/dropzone/dropzone.css">
  <link rel="stylesheet" href="/assets/css/tokens.css?v=<?= $v ?>">
  <link rel="stylesheet" href="/assets/css/app.css?v=<?= $v ?>">
</head>
<body>
  <div id="app" aria-live="polite"></div>
  <smart-toast id="toast" position="bottom-right" auto-close auto-close-delay="3500" show-close-button></smart-toast>

  <script>
    window.VMS = { boot: { user: <?= json_encode($user, JSON_HEX_TAG | JSON_HEX_AMP) ?> } };
  </script>
  <script src="/vendor/jquery/jquery.min.js"></script>
  <script src="/vendor/smart/smart.button.js"></script>
  <script src="/vendor/smart/smart.dropdownlist.js"></script>
  <script src="/vendor/smart/smart.tabs.js"></script>
  <script src="/vendor/smart/smart.window.js"></script>
  <script src="/vendor/smart/smart.toast.js"></script>
  <script src="/vendor/jszip/jszip.min.js"></script>
  <script src="/vendor/datatables/dataTables.min.js"></script>
  <script src="/vendor/datatables/dataTables.buttons.min.js"></script>
  <script src="/vendor/datatables/buttons.html5.min.js"></script>
  <script src="/vendor/datatables/buttons.colVis.min.js"></script>
  <script src="/vendor/datatables/dataTables.responsive.min.js"></script>
  <script src="/vendor/chartjs/chart.umd.min.js"></script>
  <script src="/vendor/dropzone/dropzone-min.js"></script>

  <script src="/assets/js/core/api.js?v=<?= $v ?>"></script>
  <script src="/assets/js/core/ui.js?v=<?= $v ?>"></script>
  <script src="/assets/js/core/router.js?v=<?= $v ?>"></script>
  <script src="/assets/js/core/widgets.js?v=<?= $v ?>"></script>
  <script src="/assets/js/core/form.js?v=<?= $v ?>"></script>
  <script src="/assets/js/core/crud.js?v=<?= $v ?>"></script>
  <script src="/assets/js/layout.js?v=<?= $v ?>"></script>
  <script src="/assets/js/pages/overview.js?v=<?= $v ?>"></script>
  <script src="/assets/js/pages/tickets.js?v=<?= $v ?>"></script>
  <script src="/assets/js/pages/vehicles.js?v=<?= $v ?>"></script>
  <script src="/assets/js/pages/fleet-ops.js?v=<?= $v ?>"></script>
  <script src="/assets/js/pages/po.js?v=<?= $v ?>"></script>
  <script src="/assets/js/pages/account.js?v=<?= $v ?>"></script>
  <script src="/assets/js/app.js?v=<?= $v ?>"></script>
</body>
</html>
