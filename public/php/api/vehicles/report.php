<?php
/** GET /php/api/vehicles/report.php?report=<slug> — see src/Fleet.php for the eight reports. */
declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/bootstrap.php';

use Vms\Api;
use Vms\Fleet;
Api::method('GET');
$user = Api::requireUser('vehicles');
$report = Fleet::report(Api::query('report'), $user['account_company_id']);
Api::ok($report['rows'], '', ['title' => $report['title'], 'description' => $report['description'], 'columns' => $report['columns']]);
