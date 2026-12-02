<?php
/**
 * Rebuilds storage/vms.sqlite from schema.sql and loads fictional sample data.
 * Run with: npm run db:seed
 *
 * Everything here is invented: companies, people, suppliers, finance companies
 * and registrations do not describe real records.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Database.php';

date_default_timezone_set('Europe/London');
mt_srand(20261203); // same sample data on every run, dated relative to today

use Vms\Database as DB;

// Demo sign-in for local development only.
const DEMO_PASSWORD = 'fleetdemo-2026';

@mkdir(dirname(DB::path()), 0777, true);
$pdo = DB::connection();
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
$pdo->beginTransaction();

$one = fn (array $a) => $a[mt_rand(0, count($a) - 1)];
$money = fn (int $min, int $max): float => mt_rand($min * 100, $max * 100) / 100;
$day = fn (int $n): string => (new DateTimeImmutable('today'))->modify("$n days")->format('Y-m-d');
$month = fn (int $n): string => (new DateTimeImmutable('first day of this month'))->modify("$n months")->modify('+9 days')->format('Y-m-d');
$at = fn (int $n): string => $day($n) . sprintf(' %02d:%02d:00', mt_rand(8, 17), mt_rand(0, 59));
$now = date('Y-m-d H:i:s');

// --- Account companies (tenants) -------------------------------------------
$c = DB::insert('account_companies', [
    'name' => 'Northwind Fleet Services', 'address' => 'Unit 4, Harbour Trade Park, Southport', 'phone' => '01632 960123',
    'email' => 'office@northwind.test', 'website' => 'https://northwind.test', 'tax_number' => 'GB 000 1234 56',
]);
$other = DB::insert('account_companies', ['name' => 'Bluebird Coaches']);

// --- Users ------------------------------------------------------------------
$hash = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);
$addUser = fn (int $company, string $first, string $last, string $email, string $role, string $team, array $extra = []): int => DB::insert('users', [
    'account_company_id' => $company, 'first_name' => $first, 'last_name' => $last, 'name' => "$first $last",
    'initials' => $first[0] . $last[0], 'email' => $email, 'password_hash' => $hash, 'role' => $role, 'team' => $team,
] + $extra);
$users = [
    'JD' => $addUser($c, 'Jordan', 'Day', 'jordan.day@northwind.test', 'admin', 'Operations', ['po_can_approve' => 1, 'mobile' => '07700 900101']),
    'PN' => $addUser($c, 'Priya', 'Nair', 'priya.nair@northwind.test', 'staff', 'Support'),
    'SO' => $addUser($c, 'Sam', 'Okafor', 'sam.okafor@northwind.test', 'staff', 'Workshop', ['po_can_approve' => 1, 'po_approval_limit' => 100]),
    'LB' => $addUser($c, 'Lena', 'Brooks', 'lena.brooks@northwind.test', 'staff', 'Support', ['access_po' => 0]),
];
$team = ['JD' => 'Operations', 'PN' => 'Support', 'SO' => 'Workshop', 'LB' => 'Support'];
$otherUser = $addUser($other, 'Alex', 'Morgan', 'alex.morgan@bluebird.test', 'admin', 'Support');
// A user who later left: their tickets keep created_by = NULL, which exercises the "Unknown user" fallback.
$leaver = $addUser($c, 'Former', 'Staff', 'former.staff@northwind.test', 'staff', 'Support');

// --- Dropdown lists -----------------------------------------------------------
$subTypes = [
    'Task' => ['Vehicle', 'Customer', 'Admin'],
    'Vehicle' => ['Off Hire', 'Dealer Recalls', 'Engine Warning Light', 'Flat Battery', 'Damage'],
    'Customer' => ['Reviews / Feedback', 'Complaint', 'Booking Change'],
    'Accounts' => ['Credit Control', 'Invoice Query'],
];
$lists = [
    'tickets' => [
        'Project' => ['Fleet Support', 'Customer Care', 'Workshop'],
        'Main Type' => array_keys($subTypes),
        'Team' => ['Operations', 'Support', 'Workshop'],
    ],
    'vehicles' => [
        'Axle Type' => ['4x2', '6x2', '6x4', 'Single', 'Tandem'],
        'Engine Make' => ['Cummins', 'Ford EcoBlue', 'MAN', 'Renault', 'Volvo'],
        'Fuel Type' => ['Diesel', 'Electric', 'HVO', 'Petrol'],
        'Vehicle Make' => ['DAF', 'Ford', 'Iveco', 'MAN', 'Mercedes-Benz', 'Peugeot', 'Renault', 'Schmitz', 'Toyota', 'Vauxhall', 'Volkswagen', 'Volvo'],
        'Vehicle Model' => ['Boxer', 'Corolla', 'Crafter', 'D', 'D Wide', 'Daily', 'FE', 'Focus', 'LF', 'S.KO', 'Sprinter 9-seat', 'TGL', 'Transit', 'Transit Custom', 'Vivaro'],
        'Vehicle Type' => ['Bus', 'Car', 'Trailer', 'Truck', 'Van'],
        'Recharge Type' => ['Body Damage', 'Congestion Charge', 'Fuel Top-up', 'Late Return', 'Tyre Damage', 'Valeting'],
    ],
];
$item = fn (int $company, ?int $by, string $module, string $list, string $name, string $value) => DB::insert('dropdown_items', [
    'account_company_id' => $company, 'module' => $module, 'list' => $list, 'name' => $name, 'value' => $value,
    'created_by' => $by, 'created_at' => $at(-120),
]);
foreach ($lists as $module => $groups) {
    foreach ($groups as $list => $names) {
        foreach ($names as $name) {
            $item($c, $users['JD'], $module, $list, $name, $name);
        }
    }
}
foreach ($subTypes as $main => $subs) {
    foreach ($subs as $sub) {
        $item($c, $users['JD'], 'tickets', 'Sub Type', $sub, $main);
    }
}
$item($other, $otherUser, 'tickets', 'Main Type', 'Task', 'Task');

// --- Vehicle companies, finance companies, customers ---------------------------
$party = fn (int $company, string $kind, string $name, string $contact): int => DB::insert('parties', [
    'account_company_id' => $company, 'kind' => $kind, 'name' => $name, 'contact_person' => $contact,
    'address' => mt_rand(1, 90) . ' ' . $one(['Mill Lane', 'Station Road', 'Quay Street']) . ', ' . $one(['Leeds', 'Bristol', 'York']),
    'tel' => '01632 960' . mt_rand(400, 999), 'mobile' => '07700 900' . mt_rand(200, 999),
    'email' => 'office@' . strtolower((string) preg_replace('/[^a-z]/i', '', $name)) . '.example',
]);
$owners = [];
foreach (['Northwind Rentals', 'Northwind Logistics'] as $n) {
    $owners[] = $party($c, 'vehicle-company', $n, 'Jordan Day');
}
$finance = [];
foreach (['Meridian Leasing', 'Oakridge Finance', 'Summit Asset Finance', 'Harbourline Capital', 'Fernway Finance'] as $n) {
    $finance[$n] = $party($c, 'finance-company', $n, $one(['Alex Hart', 'Bea Lowe', 'Chris Penn']));
}
$customers = [];
foreach (['Cedar Foods', 'Pioneer Builders', 'Riverside Retail', 'Atlas Parcel', 'Greenfield Farms', 'Lakeside Brewing'] as $n) {
    $customers[$n] = $party($c, 'customer', $n, $one(['Dana Fox', 'Eli Shaw', 'Fern Cole']));
}
$customerIds = array_values($customers);

// --- Vehicles --------------------------------------------------------------------
// The last value is the hire: a customer index, or null when off hire. "Expired" = hire contract already ended.
$vehicles = [];
foreach ([
    ['FL-001', 'KT19 RVA', 'Renault', 'D Wide', 'Truck', 0, 'Meridian Leasing', 'Lease', 'Current', 1240, 0],
    ['FL-002', 'KT19 RVB', 'Renault', 'D Wide', 'Truck', 0, 'Oakridge Finance', 'Lease', 'Current', 1240, 1],
    ['FL-003', 'LM68 TXC', 'Renault', 'D', 'Truck', 1, 'Summit Asset Finance', 'HP', 'Current', 1090, 2],
    ['FL-004', 'PN64 HDW', 'Volvo', 'FE', 'Truck', 0, 'Harbourline Capital', 'HP', 'Current', 980, null],
    ['FL-005', 'OX15 BRT', 'MAN', 'TGL', 'Truck', 1, 'Meridian Leasing', 'Lease', 'Current', 1015, 3],
    ['FL-006', 'LD70 VNX', 'Ford', 'Transit Custom', 'Van', 1, 'Fernway Finance', 'Lease', 'Current', 420, 4],
    ['FL-007', 'YT19 MBS', 'Mercedes-Benz', 'Sprinter 9-seat', 'Bus', 0, 'Oakridge Finance', 'HP', 'Current', 610, 5],
    ['FL-008', '', 'Schmitz', 'S.KO', 'Trailer', 0, null, 'Cash', 'Current', 0, 0],
    ['FL-009', 'KP22 CRL', 'Toyota', 'Corolla', 'Car', 1, 'Oakridge Finance', 'Lease', 'Current', 310, 1],
    ['FL-010', 'RO21 CRF', 'Volkswagen', 'Crafter', 'Van', 1, 'Summit Asset Finance', 'Lease', 'Current', 455, 2],
    ['FL-011', 'WV66 TRN', 'Ford', 'Transit', 'Van', 1, 'Fernway Finance', 'HP', 'Current', 380, null],
    ['FL-012', 'BX20 FCS', 'Ford', 'Focus', 'Car', 1, 'Meridian Leasing', 'Lease', 'Current', 265, 3],
    ['FL-013', 'SN63 OLD', 'Iveco', 'Daily', 'Van', 0, 'Harbourline Capital', 'HP', 'De-fleeted', 0, null],
    ['FL-014', 'GL14 RTD', 'DAF', 'LF', 'Truck', 0, null, 'Cash', 'De-fleeted', 0, null],
    ['FL-015', 'MA65 XPR', 'Vauxhall', 'Vivaro', 'Van', 0, 'Fernway Finance', 'Lease', 'Expired', 340, 4],
    ['FL-016', 'EF16 LSE', 'Peugeot', 'Boxer', 'Van', 1, 'Summit Asset Finance', 'Lease', 'Expired', 360, 5],
] as $i => [$no, $reg, $make, $model, $type, $tracker, $fin, $financeType, $status, $cost, $hire]) {
    $start = $month(-mt_rand(2, 30));
    $sold = $status === 'De-fleeted';
    $vehicles[$no] = DB::insert('vehicles', [
        'account_company_id' => $c, 'fleet_no' => $no, 'registration' => $reg, 'vehicle_company_id' => $owners[$i % 2],
        'make' => $make, 'model' => $model, 'type' => $type, 'fuel_type' => $type === 'Trailer' ? '' : 'Diesel',
        'engine_make' => in_array($make, ['MAN', 'Renault', 'Volvo'], true) ? $make : '', 'axle_type' => $type === 'Truck' ? '4x2' : '',
        'tracker' => $tracker, 'finance_type' => $financeType, 'finance_company_id' => $fin ? $finance[$fin] : null,
        'customer_id' => $hire === null ? null : $customerIds[$hire], 'fleet_status' => $sold ? 'De-fleeted' : 'Current',
        'reg_date' => $start, 'finance_start' => $start, 'finance_months' => $one([36, 48, 60]),
        'contract_end' => $hire === null ? null : ($status === 'Expired' ? $month(-2) : $month(mt_rand(3, 20))),
        'purchase_price' => $cost ? $cost * 44 : 12000, 'monthly_cost' => $cost,
        'monthly_rental' => $hire === null ? 0 : ($cost ? round($cost * 1.35) : 180),
        'balloon' => $financeType === 'HP' && !$sold ? $cost * 5 : 0,
        'resale_price' => $sold ? 6500 + $i * 100 : 0, 'resale_date' => $sold ? $month(-3) : null, 'created_at' => "$start 09:00:00",
    ]);
}
$otherOwner = $party($other, 'vehicle-company', 'Bluebird Fleet', 'Alex Morgan');
DB::insert('vehicles', [
    'account_company_id' => $other, 'fleet_no' => 'BB-01', 'registration' => 'BB21 COA', 'vehicle_company_id' => $otherOwner,
    'make' => 'Volvo', 'model' => '9700', 'type' => 'Bus', 'finance_type' => 'Cash', 'reg_date' => $day(-900),
    'finance_start' => $day(-900), 'monthly_cost' => 2100, 'created_at' => $now,
]);
$fleet = array_values(array_slice($vehicles, 0, 12));

// --- Tickets -------------------------------------------------------------------
$seedTickets = [
    ['Task/Vehicle', 'Urgent', 'In Progress', 'Replace nearside mirror before Monday hire', 'JD', 'PN', 'FL-005'],
    ['Task/Vehicle', 'Urgent', 'In Progress', 'Book MOT and tachograph calibration', 'PN', 'JD', 'FL-001'],
    ['Task/Customer', 'Urgent', 'Complete', 'Call customer about damage photos', 'JD', 'JD', null],
    ['Customer/Reviews / Feedback', 'Standard', 'In Progress', 'Feedback on 9-seater fleet comfort', 'SO', 'LB', null],
    ['Vehicle/Off Hire', 'Standard', 'Pending', 'Collect van from depot after off-hire', 'LEAVER', 'PN', 'FL-006'],
    ['Task/Vehicle', 'Urgent', 'Pending', 'Check AdBlue warning on truck FL-005', 'PN', 'SO', 'FL-005'],
    ['Vehicle/Dealer Recalls', 'Standard', 'Pending', 'Seven recall notices awaiting dealer slots', 'SO', 'PN', null],
    ['Vehicle/Dealer Recalls', 'Standard', 'In Progress', 'Recall: brake hose inspection', 'LEAVER', 'LB', 'FL-003'],
    ['Vehicle/Engine Warning Light', 'Standard', 'In Progress', 'Engine light on, customer reports power loss', 'LB', 'JD', 'FL-002'],
    ['Vehicle/Flat Battery', 'Standard', 'In Progress', 'Jump start failed, battery replacement needed', 'PN', 'PN', 'FL-010'],
    ['Accounts/Credit Control', 'Standard', 'Complete', 'Chase overdue rental invoice', 'SO', 'SO', null],
    ['Customer/Complaint', 'Urgent', 'Pending', 'Customer reports late delivery of replacement van', 'JD', 'LB', null],
    ['Vehicle/Damage', 'Standard', 'Complete', 'Rear bumper scuff logged at return inspection', 'LB', 'SO', 'FL-009'],
    ['Accounts/Invoice Query', 'Standard', 'Pending', 'Query on duplicate fuel surcharge', 'PN', 'JD', null],
    ['Customer/Booking Change', 'Standard', 'In Progress', 'Extend minibus hire by three days', 'SO', 'PN', 'FL-007'],
];
$projectFor = ['Task' => 'Workshop', 'Vehicle' => 'Fleet Support', 'Customer' => 'Customer Care', 'Accounts' => 'Customer Care'];
for ($i = 0; $i < 45; $i++) {
    [$type, $priority, $status, $desc, $by, $to, $veh] = $seedTickets[$i % count($seedTickets)];
    [$main, $sub] = explode('/', $type, 2);
    if ($i >= count($seedTickets) && $status === 'In Progress' && $i % 3 === 0) {
        $status = 'Complete';
    }
    $kind = $main === 'Task' ? 'Task' : ($i % 11 === 3 ? 'Meeting' : ($i % 13 === 7 ? 'Staging' : 'Ticket'));
    $when = $at(-intdiv($i, 2));
    $dated = in_array($kind, ['Task', 'Meeting'], true);
    DB::insert('tickets', [
        'account_company_id' => $c, 'ref' => sprintf('TK-%04d', 150 - $i), 'kind' => $kind, 'project' => $projectFor[$main],
        'main_type' => $main, 'sub_type' => $sub, 'priority' => $priority, 'status' => $status, 'description' => $desc,
        'created_by' => $by === 'LEAVER' ? $leaver : $users[$by], 'assigned_to' => $users[$to], 'assigned_team' => $team[$to],
        'vehicle_id' => $veh ? $vehicles[$veh] : null, 'task_subject' => $dated ? 'Follow up' : '',
        'task_date' => $dated ? $day(mt_rand(-5, 10)) : null, 'rating' => $status === 'Complete' ? mt_rand(3, 5) : 0,
        'created_at' => $when, 'updated_at' => $when, 'completed_at' => $status === 'Complete' ? $when : null,
    ]);
}
DB::insert('tickets', [
    'account_company_id' => $other, 'ref' => 'TK-0001', 'main_type' => 'Task', 'priority' => 'Standard', 'status' => 'Pending',
    'description' => 'Coach valet before school trip', 'created_by' => $otherUser, 'assigned_to' => $otherUser,
    'created_at' => $now, 'updated_at' => $now,
]);
DB::connection()->prepare('DELETE FROM users WHERE id = ?')->execute([$leaver]);

// --- Bookings, service types, job cards --------------------------------------
$n = 0;
foreach ($fleet as $vehicleId) {
    $start = mt_rand(-10, 2);
    while ($start < 28) {
        $length = mt_rand(2, 8);
        $kind = $n++ % 4 === 3 ? $one(['Service', 'Off road']) : 'Hire';
        $name = $one(array_keys($customers));
        DB::insert('bookings', [
            'account_company_id' => $c, 'vehicle_id' => $vehicleId, 'kind' => $kind,
            'customer_id' => $kind === 'Hire' ? $customers[$name] : null,
            'title' => $kind === 'Hire' ? $name : ($kind === 'Service' ? 'Workshop' : 'Off road'),
            'start_date' => $day($start), 'end_date' => $day($start + $length),
        ]);
        $start += $length + mt_rand(1, 6);
    }
}
$services = [];
foreach ([
    ['Annual MOT', 'MOT', 'Inspection', 'Months', 12, 30, 0, '#2563eb'],
    ['Safety Inspection', 'PMI', 'Inspection', 'Days', 42, 7, 1, '#15803d'],
    ['Full Service', 'SRV', 'Service', 'Km', 60000, 14, 1, '#7e22ce'],
    ['Tyre Replacement', 'TYRE', 'Repair', 'Km', 80000, 7, 1, '#b45309'],
] as [$name, $short, $type, $interval, $value, $remind, $speedo, $colour]) {
    $services[] = DB::insert('service_types', [
        'account_company_id' => $c, 'name' => $name, 'short_name' => $short, 'type' => $type, 'interval_type' => $interval,
        'interval_value' => $value, 'remind_before_days' => $remind, 'speedo_required' => $speedo, 'bg_colour' => $colour,
    ]);
}
for ($i = 0; $i < 40; $i++) {
    $offset = mt_rand(-21, 21);
    DB::insert('job_cards', [
        'account_company_id' => $c, 'vehicle_id' => $one($fleet), 'service_type_id' => $one($services), 'job_date' => $day($offset),
        'status' => $offset < 0 ? 'Completed' : 'Pending', 'odometer' => mt_rand(20000, 300000), 'cost' => $offset < 0 ? $money(80, 1500) : 0,
    ]);
}

// --- Suppliers and recharges ----------------------------------------------------
$suppliers = [];
foreach ([
    ['Northfield Parts Ltd', 'Amira Shah', 'orders@northfield-parts.example', '01632 960101'],
    ['Brightline Logistics', 'Tom Reed', 'accounts@brightline.example', '01632 960202'],
    ['Kestrel IT Services', 'Hannah Cole', 'billing@kestrel-it.example', '01632 960303'],
    ['Harbour Tyres', 'Owen Price', 'sales@harbourtyres.example', '01632 960404'],
] as $i => [$name, $contact, $email, $phone]) {
    $suppliers[] = DB::insert('suppliers', [
        'account_company_id' => $c, 'code' => sprintf('SUP-%04d', $i + 1), 'name' => $name, 'contact' => $contact,
        'email' => $email, 'phone' => $phone, 'payment_terms' => $one(['14 days', '30 days']), 'created_at' => $at(-200),
    ]);
}
$hired = DB::all('SELECT id, customer_id FROM vehicles WHERE account_company_id = ? AND customer_id IS NOT NULL ORDER BY id', [$c]);
for ($i = 0; $i < 26; $i++) {
    $v = $one($hired);
    $cost = $money(40, 700);
    $approved = $i < 16 ? 1 : 0;
    DB::insert('recharges', [
        'account_company_id' => $c, 'ref' => sprintf('RC-%05d', $i + 1), 'vehicle_id' => $v['id'], 'customer_id' => $v['customer_id'],
        'supplier_id' => $i % 3 ? $one($suppliers) : null, 'recharge_type' => $one($lists['vehicles']['Recharge Type']),
        'recharge_date' => $approved ? $day(-mt_rand(0, 150)) : $day(-mt_rand(0, 14)), 'cost' => $cost, 'charge' => round($cost * 1.25, 2),
        'approved' => $approved, 'approved_at' => $approved ? $at(-1) : null, 'checked' => $approved && $i % 2 ? 1 : 0,
        'paid' => $approved && $i % 3 === 0 ? 1 : 0, 'status_note' => $approved && $i % 4 === 0 ? 'Sent to customer' : '',
    ]);
}

// --- PO structure, budgets, purchase orders, invoices ------------------------
$dims = [];
foreach ([
    'project' => ['Rental', 'Workshop', 'Head Office'],
    'department' => ['IT', 'Garage', 'Payroll', 'Operations'],
    'cost-centre' => ['Parts', 'Software', 'Hardware', 'Staff cost'],
] as $kind => $names) {
    foreach ($names as $i => $name) {
        $dims[$kind][$name] = DB::insert('po_dimensions', [
            'account_company_id' => $c, 'kind' => $kind, 'name' => $name, 'code' => strtoupper($kind[0]) . sprintf('-%03d', $i + 1),
        ]);
    }
}
// project, department, cost centre, monthly budget. One line has no budget, to show the "No budget set" warning.
$combos = [
    ['Workshop', 'Garage', 'Parts', 900], ['Head Office', 'IT', 'Software', 1200], ['Head Office', 'IT', 'Hardware', 0],
    ['Head Office', 'Payroll', 'Staff cost', 6000], ['Rental', 'Operations', 'Parts', 0],
];
$dimIds = fn (array $x): array => [
    'project_id' => $dims['project'][$x[0]], 'department_id' => $dims['department'][$x[1]], 'cost_centre_id' => $dims['cost-centre'][$x[2]],
];
$year = (int) date('Y');
foreach ([$year - 1, $year, $year + 1] as $y) {
    foreach ($combos as $x) {
        for ($m = 1; $x[3] && $m <= 12; $m++) {
            DB::insert('budgets', ['account_company_id' => $c] + $dimIds($x) + ['month' => sprintf('%d-%02d', $y, $m), 'amount' => $x[3]]);
        }
    }
}
$items = ['Brake pads set', 'Engine oil 205L', 'Laptop', 'Tyres 315/80 R22.5', 'Workshop tools', 'Software licence', 'Vehicle wash'];
$invoiceNo = 5000;
for ($i = 35; $i >= 0; $i--) {
    $x = $combos[$i % count($combos)];
    $age = $i < 6 ? -intdiv($i, 3) : -(($i - 5) * 9 + mt_rand(0, 6));
    $date = $day($age);
    $lines = [];
    for ($k = mt_rand(1, 3); $k > 0; $k--) {
        $lines[] = ['description' => $one($items), 'quantity' => mt_rand(1, 4), 'unit_price' => $money(20, 300)];
    }
    $total = round(array_sum(array_map(fn ($l) => $l['quantity'] * $l['unit_price'], $lines)), 2);
    $status = $i < 10 && $i % 2 ? 'Awaiting approval' : ($i % 9 === 8 ? 'Rejected' : ($i % 12 === 4 ? 'Draft' : ($i % 4 === 2 && $i > 6 ? 'Closed' : 'Approved')));
    $decided = in_array($status, ['Approved', 'Closed', 'Rejected'], true);
    $po = DB::insert('purchase_orders', [
        'account_company_id' => $c, 'po_number' => sprintf('PO-%s-%04d', substr($date, 0, 4), 36 - $i), 'po_date' => $date,
        'supplier_id' => $one($suppliers),
    ] + $dimIds($x) + [
        'vehicle_reg' => $x[0] === 'Workshop' ? 'KT19 RVA' : '', 'total' => $total, 'status' => $status,
        'created_by' => $users[$one(['JD', 'PN', 'SO'])], 'created_at' => "$date 09:30:00",
        'approved_by' => $decided ? $users['JD'] : null, 'approved_at' => $decided ? "$date 15:00:00" : null,
    ]);
    foreach ($lines as $l) {
        DB::insert('po_lines', ['po_id' => $po] + $l);
    }
    if ($status === 'Closed' || ($status === 'Approved' && $i % 3 === 0)) {
        $amount = $status === 'Closed' ? $total : round($total / 2, 2);
        $paid = $status === 'Closed' ? $amount : ($i % 2 ? round($amount / 2, 2) : 0);
        DB::insert('invoices', [
            'account_company_id' => $c, 'number' => 'INV-' . ++$invoiceNo, 'invoice_date' => $day(min(0, $age + 5)), 'po_id' => $po, 'amount' => $amount,
            'paid' => $paid, 'payment_method' => $paid ? $one(['Bank', 'Bank', 'Card', 'Cash']) : '', 'paid_date' => $paid ? $day(min(0, $age + 20)) : null,
        ]);
    }
}

$pdo->commit();

$counts = [];
foreach (['users', 'tickets', 'vehicles', 'bookings', 'job_cards', 'recharges', 'suppliers', 'purchase_orders', 'invoices', 'budgets'] as $t) {
    $counts[] = "$t=" . DB::scalar("SELECT COUNT(*) FROM $t");
}
echo 'Seeded ' . DB::path() . ' (' . implode(', ', $counts) . ")\n";
