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

use Vms\Database as DB;

// Demo sign-in for local development only.
const DEMO_PASSWORD = 'fleetdemo-2026';

@mkdir(dirname(DB::path()), 0777, true);
$pdo = DB::connection();
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
$pdo->beginTransaction();

// --- Account companies (tenants) -------------------------------------------
$fleetco = DB::insert('account_companies', ['name' => 'Northwind Fleet Services']);
$other = DB::insert('account_companies', ['name' => 'Bluebird Coaches']);

// --- Users ------------------------------------------------------------------
$hash = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);
$users = [];
foreach ([
    ['Jordan Day', 'JD', 'jordan.day@northwind.test', 'admin'],
    ['Priya Nair', 'PN', 'priya.nair@northwind.test', 'staff'],
    ['Sam Okafor', 'SO', 'sam.okafor@northwind.test', 'staff'],
    ['Lena Brooks', 'LB', 'lena.brooks@northwind.test', 'staff'],
] as [$name, $initials, $email, $role]) {
    $users[$initials] = DB::insert('users', [
        'account_company_id' => $fleetco, 'name' => $name, 'initials' => $initials,
        'email' => $email, 'password_hash' => $hash, 'role' => $role,
    ]);
}
$otherUser = DB::insert('users', [
    'account_company_id' => $other, 'name' => 'Alex Morgan', 'initials' => 'AM',
    'email' => 'alex.morgan@bluebird.test', 'password_hash' => $hash, 'role' => 'admin',
]);
// A user who later left: tickets keep the ID but the account is deleted,
// which exercises the "Unknown user" fallback.
$leaver = DB::insert('users', [
    'account_company_id' => $fleetco, 'name' => 'Former Staff', 'initials' => 'FS',
    'email' => 'former.staff@northwind.test', 'password_hash' => $hash, 'role' => 'staff',
]);

// --- Ticket types -------------------------------------------------------------
$types = [];
foreach ([
    'Task' => ['Vehicle', 'Customer', 'Admin'],
    'Vehicle' => ['Off Hire', 'Dealer Recalls', 'Engine Warning Light', 'Flat Battery', 'Damage'],
    'Customer' => ['Reviews / Feedback', 'Complaint', 'Booking Change'],
    'Accounts' => ['Credit Control', 'Invoice Query'],
] as $main => $subs) {
    foreach ($subs as $sub) {
        $types["$main/$sub"] = DB::insert('ticket_types', [
            'account_company_id' => $fleetco, 'main_type' => $main, 'sub_type' => $sub,
        ]);
    }
}
$otherType = DB::insert('ticket_types', ['account_company_id' => $other, 'main_type' => 'Task', 'sub_type' => 'Vehicle']);

// --- Finance companies and vehicles ------------------------------------------
$finance = [];
foreach (['Meridian Leasing', 'Oakridge Finance', 'Summit Asset Finance', 'Harbourline Capital', 'Fernway Finance'] as $f) {
    $finance[$f] = DB::insert('finance_companies', ['account_company_id' => $fleetco, 'name' => $f]);
}

$vehicles = [];
foreach ([
    ['FL-001', 'KT19 RVA', 'Renault', 'D Wide', 'Truck', 'No GPS', 'Meridian Leasing', 'Current', 1240],
    ['FL-002', 'KT19 RVB', 'Renault', 'D Wide', 'Truck', 'No GPS', 'Oakridge Finance', 'Current', 1240],
    ['FL-003', 'LM68 TXC', 'Renault', 'D', 'Truck', 'Tracking', 'Summit Asset Finance', 'Current', 1090],
    ['FL-004', 'PN64 HDW', 'Volvo', 'FE', 'Truck', 'No GPS', 'Harbourline Capital', 'Current', 980],
    ['FL-005', 'OX15 BRT', 'MAN', 'TGL', 'Truck', 'Tracking', 'Meridian Leasing', 'Current', 1015],
    ['FL-006', 'LD70 VNX', 'Ford', 'Transit Custom', 'Van', 'Tracking', 'Fernway Finance', 'Current', 420],
    ['FL-007', 'YT19 MBS', 'Mercedes-Benz', 'Sprinter 9-seat', 'Bus', 'No GPS', 'Oakridge Finance', 'Current', 610],
    ['FL-008', null, 'Schmitz', 'S.KO', 'Trailer', 'No GPS', null, 'Current', 0],
    ['FL-009', 'KP22 CRL', 'Toyota', 'Corolla', 'Car', 'Tracking', 'Oakridge Finance', 'Current', 310],
    ['FL-010', 'RO21 CRF', 'Volkswagen', 'Crafter', 'Van', 'Tracking', 'Summit Asset Finance', 'Current', 455],
    ['FL-011', 'WV66 TRN', 'Ford', 'Transit', 'Van', 'Tracking', 'Fernway Finance', 'Current', 380],
    ['FL-012', 'BX20 FCS', 'Ford', 'Focus', 'Car', 'Tracking', 'Meridian Leasing', 'Current', 265],
    ['FL-013', 'SN63 OLD', 'Iveco', 'Daily', 'Van', 'No GPS', 'Harbourline Capital', 'De-fleeted', 0],
    ['FL-014', 'GL14 RTD', 'DAF', 'LF', 'Truck', 'No GPS', null, 'De-fleeted', 0],
    ['FL-015', 'MA65 XPR', 'Vauxhall', 'Vivaro', 'Van', 'No GPS', 'Fernway Finance', 'Expired', 340],
    ['FL-016', 'EF16 LSE', 'Peugeot', 'Boxer', 'Van', 'Tracking', 'Summit Asset Finance', 'Expired', 360],
] as [$no, $reg, $make, $model, $type, $tracker, $fin, $status, $cost]) {
    $vehicles[$no] = DB::insert('vehicles', [
        'account_company_id' => $fleetco, 'fleet_no' => $no, 'registration' => $reg, 'make' => $make,
        'model' => $model, 'type' => $type, 'tracker' => $tracker,
        'finance_company_id' => $fin ? $finance[$fin] : null, 'fleet_status' => $status, 'monthly_cost' => $cost,
    ]);
}
DB::insert('vehicles', [
    'account_company_id' => $other, 'fleet_no' => 'BB-01', 'registration' => 'BB21 COA', 'make' => 'Volvo',
    'model' => '9700', 'type' => 'Bus', 'tracker' => 'Tracking', 'finance_company_id' => null,
    'fleet_status' => 'Current', 'monthly_cost' => 2100,
]);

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
$base = new DateTimeImmutable('2026-11-06 09:00:00');
for ($i = 0; $i < 45; $i++) {
    [$type, $priority, $status, $desc, $by, $to, $veh] = $seedTickets[$i % count($seedTickets)];
    if ($i >= count($seedTickets) && $status === 'In Progress' && $i % 3 === 0) {
        $status = 'Complete';
    }
    $at = $base->modify('-' . intdiv($i, 2) . ' days')->modify('-' . ($i * 37 % 300) . ' minutes')->format('Y-m-d H:i:s');
    DB::insert('tickets', [
        'account_company_id' => $fleetco,
        'ref' => sprintf('RVS-%04d', 150 - $i),
        'ticket_type_id' => $types[$type],
        'priority' => $priority,
        'status' => $status,
        'description' => $desc,
        'created_by' => $by === 'LEAVER' ? $leaver : $users[$by],
        'assigned_to' => $users[$to],
        'vehicle_id' => $veh ? $vehicles[$veh] : null,
        'task_date' => null,
        'created_at' => $at,
        'updated_at' => $at,
    ]);
}
DB::insert('tickets', [
    'account_company_id' => $other, 'ref' => 'RVS-0001', 'ticket_type_id' => $otherType, 'priority' => 'Standard',
    'status' => 'Pending', 'description' => 'Coach valet before school trip', 'created_by' => $otherUser,
    'assigned_to' => $otherUser, 'vehicle_id' => null, 'task_date' => null,
    'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00',
]);

// The leaver's account is removed; their tickets keep created_by = NULL.
DB::connection()->prepare('DELETE FROM users WHERE id = ?')->execute([$leaver]);

// --- Suppliers, purchase orders, budgets --------------------------------------
$suppliers = [];
foreach ([
    ['Northfield Parts Ltd', 'Amira Shah', 'orders@northfield-parts.example', '01632 960101'],
    ['Brightline Logistics', 'Tom Reed', 'accounts@brightline.example', '01632 960202'],
    ['Kestrel IT Services', 'Hannah Cole', 'billing@kestrel-it.example', '01632 960303'],
    ['Harbour Tyres', 'Owen Price', 'sales@harbourtyres.example', '01632 960404'],
] as [$name, $contact, $email, $phone]) {
    $suppliers[$name] = DB::insert('suppliers', [
        'account_company_id' => $fleetco, 'name' => $name, 'contact' => $contact,
        'email' => $email, 'phone' => $phone, 'created_at' => '2026-07-01 09:00:00',
    ]);
}

foreach ([
    ['PO-2026-0018', '2026-10-27', 'Kestrel IT Services', 'IT', 1411.50, 0, 'Approved'],
    ['PO-2026-0017', '2026-10-27', 'Brightline Logistics', 'Garage', 300.40, 0, 'Approved'],
    ['PO-2026-0016', '2026-10-27', 'Northfield Parts Ltd', 'Garage', 60.30, 0, 'Awaiting approval'],
    ['PO-2026-0015', '2026-10-27', 'Northfield Parts Ltd', 'Garage', 30.42, 0, 'Approved'],
    ['PO-2026-0014', '2026-10-16', 'Northfield Parts Ltd', 'Garage', 65.00, 0, 'Approved'],
    ['PO-2026-0013', '2026-08-21', 'Brightline Logistics', 'Payroll', 7500.00, 1500.00, 'Approved'],
    ['PO-2026-0012', '2026-08-20', 'Harbour Tyres', 'Garage', 2280.00, 2280.00, 'Paid'],
    ['PO-2026-0011', '2026-08-20', 'Brightline Logistics', 'Payroll', 6000.00, 6000.00, 'Paid'],
    ['PO-2026-0010', '2026-08-19', 'Kestrel IT Services', 'IT', 950.00, 0, 'Rejected'],
    ['PO-2026-0009', '2026-08-18', 'Northfield Parts Ltd', 'Operations', 4200.00, 0, 'Draft'],
] as [$no, $date, $sup, $dept, $total, $inv, $status]) {
    DB::insert('purchase_orders', [
        'account_company_id' => $fleetco, 'po_number' => $no, 'po_date' => $date,
        'supplier_id' => $suppliers[$sup], 'department' => $dept, 'total' => $total,
        'invoiced' => $inv, 'status' => $status,
    ]);
}

foreach (['Payroll' => 15000, 'Operations' => 5000] as $dept => $amount) {
    DB::insert('budgets', [
        'account_company_id' => $fleetco, 'department' => $dept, 'month' => '2026-10', 'amount' => $amount,
    ]);
}

$pdo->commit();

$counts = [];
foreach (['users', 'tickets', 'vehicles', 'suppliers', 'purchase_orders'] as $t) {
    $counts[] = "$t=" . DB::scalar("SELECT COUNT(*) FROM $t");
}
echo 'Seeded ' . DB::path() . ' (' . implode(', ', $counts) . ")\n";
