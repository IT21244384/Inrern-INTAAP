<?php
declare(strict_types=1);

namespace Vms;

/**
 * Every record type that uses the shared list page and add/edit window.
 * One definition drives the form on screen, the table columns and the checks
 * made by records/save.php, so they cannot drift apart.
 *
 * field:  name, label, type (text|email|tel|number|money|date|textarea|select|relation|checkbox|colour)
 *         + required, max, min, maxLength, options (fixed), list (dropdown list / relation key),
 *         wide, help, showWhen [field, [values]], dependsOn (field whose value filters the list)
 * column: key, label, type (text|primary|plate|money|number|date|datetime|bool|badge|colour|percent) + total, hidden
 */
final class Entities
{
    public const TICKET_LISTS = ['Project', 'Main Type', 'Sub Type', 'Team'];
    public const VEHICLE_LISTS = ['Axle Type', 'Engine Make', 'Fuel Type', 'Vehicle Make', 'Vehicle Model', 'Vehicle Type', 'Recharge Type'];
    public const PAYMENT_TERMS = ['On receipt', '7 days', '14 days', '30 days', '60 days'];

    /** SQL for the status tabs on the Vehicles page. */
    public const FLEET = "CASE WHEN t.fleet_status = 'De-fleeted' THEN 'De-fleeted'
                               WHEN t.contract_end < date('now', 'localtime') THEN 'Expired' ELSE 'Current' END";

    public static function get(string $key): array
    {
        $all = self::all();
        if (!isset($all[$key])) {
            Api::fail('Unknown record type.', 404);
        }
        return $all[$key] + ['fixed' => [], 'adminOnly' => false, 'files' => false, 'delete' => true, 'order' => 't.id DESC', 'joins' => '', 'extra' => ''];
    }

    private static function f(string $name, string $label, string $type = 'text', array $more = []): array
    {
        return ['name' => $name, 'label' => $label, 'type' => $type] + $more;
    }

    private static function c(string $key, string $label, string $type = 'text', array $more = []): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type] + $more;
    }

    private static function party(string $kind, string $title): array
    {
        $req = ['required' => true];
        return [
            'title' => $title, 'module' => 'vehicles', 'table' => 'parties', 'fixed' => ['kind' => $kind], 'order' => 't.name',
            'fields' => [
                self::f('name', 'Name', 'text', $req + ['maxLength' => 120, 'wide' => true]),
                self::f('address', 'Address', 'textarea', ['maxLength' => 300, 'wide' => true]),
                self::f('tel', 'Telephone', 'tel'),
                self::f('mobile', 'Mobile', 'tel'),
                self::f('fax', 'Fax', 'tel'),
                self::f('email', 'Email', 'email'),
                self::f('contact_person', 'Contact person', 'text', ['maxLength' => 80]),
                self::f('active', 'Active', 'checkbox', ['default' => 1]),
                self::f('notes', 'Notes', 'textarea', ['maxLength' => 1000, 'wide' => true]),
            ],
            'columns' => [
                self::c('name', 'Name', 'primary'), self::c('address', 'Address'), self::c('tel', 'Tel No'), self::c('mobile', 'Mobile No'),
                self::c('fax', 'Fax No', 'text', ['hidden' => true]), self::c('email', 'Email'), self::c('contact_person', 'Contact Person'),
                self::c('notes', 'Notes', 'text', ['hidden' => true]), self::c('active', 'Active', 'bool'),
            ],
        ];
    }

    private static function dropdown(string $module, array $lists): array
    {
        return [
            'title' => 'Dropdown item', 'module' => $module, 'table' => 'dropdown_items', 'fixed' => ['module' => $module], 'order' => 't.list, t.name',
            'joins' => 'LEFT JOIN users u ON u.id = t.created_by', 'extra' => ', u.name AS created_by_name',
            'fields' => [
                self::f('list', 'List', 'select', ['options' => $lists, 'required' => true]),
                self::f('name', 'Item name', 'text', ['required' => true, 'maxLength' => 80]),
                self::f('value', 'Value', 'text', ['required' => true, 'maxLength' => 80,
                    'help' => $module === 'tickets' ? 'Usually the same as the name. For a sub type, enter the main type it belongs to.' : 'Usually the same as the name.']),
            ],
            'columns' => [
                self::c('list', 'List', 'badge'), self::c('name', 'Item Name', 'primary'), self::c('value', 'Value'),
                self::c('created_by_name', 'Created By'), self::c('created_at', 'Created', 'datetime'),
            ],
        ];
    }

    private static function dimension(string $kind, string $title): array
    {
        return [
            'title' => $title, 'module' => 'po', 'adminOnly' => true, 'table' => 'po_dimensions', 'fixed' => ['kind' => $kind], 'order' => 't.name',
            'fields' => [self::f('name', 'Name', 'text', ['required' => true, 'maxLength' => 80]), self::f('code', 'Code', 'text', ['maxLength' => 20])],
            'columns' => [self::c('name', $title, 'primary'), self::c('code', 'Code')],
        ];
    }

    private static function all(): array
    {
        $req = ['required' => true];
        $wide = ['wide' => true];
        $files = fn (string $entity): string => ", (SELECT COUNT(*) FROM attachments a WHERE a.entity = '$entity' AND a.entity_id = t.id) AS files";

        return [
            'ticket' => [
                'title' => 'Ticket', 'module' => 'tickets', 'table' => 'tickets', 'files' => true, 'order' => 't.ref DESC',
                'joins' => 'LEFT JOIN users cb ON cb.id = t.created_by LEFT JOIN users ab ON ab.id = t.assigned_to LEFT JOIN vehicles v ON v.id = t.vehicle_id',
                'extra' => ', cb.name AS created_by_name, cb.initials AS created_by_initials, ab.name AS assigned_to_name, ab.initials AS assigned_to_initials, v.fleet_no AS vehicle' . $files('ticket'),
                'fields' => [
                    self::f('kind', 'Record type', 'select', $req + ['options' => ['Ticket', 'Task', 'Meeting', 'Staging'], 'default' => 'Ticket']),
                    self::f('project', 'Project', 'select', ['list' => 'Project']),
                    self::f('main_type', 'Main type', 'select', $req + ['list' => 'Main Type']),
                    self::f('sub_type', 'Sub type', 'select', ['list' => 'Sub Type', 'dependsOn' => 'main_type']),
                    self::f('priority', 'Priority', 'select', $req + ['options' => ['Standard', 'Urgent']]),
                    self::f('status', 'Status', 'select', $req + ['options' => ['Pending', 'In Progress', 'Complete'], 'default' => 'Pending']),
                    self::f('description', 'Description', 'textarea', $req + $wide + ['minLength' => 10, 'maxLength' => 500]),
                    self::f('vehicle_id', 'Vehicle', 'relation', ['list' => 'vehicles']),
                    self::f('assigned_to', 'Assign to', 'relation', ['list' => 'users']),
                    self::f('assigned_team', 'Assign to group', 'select', ['list' => 'Team']),
                    self::f('task_subject', 'Task subject', 'text', ['maxLength' => 150, 'showWhen' => ['kind', ['Task', 'Meeting']]]),
                    self::f('task_date', 'Task date', 'date', ['showWhen' => ['kind', ['Task', 'Meeting']]]),
                    self::f('rating', 'Satisfaction (1 to 5)', 'number', ['min' => 0, 'max' => 5, 'integer' => true, 'default' => 0, 'help' => '0 = not rated', 'showWhen' => ['status', ['Complete']]]),
                ],
                'columns' => [],
            ],
            'ticketDropdown' => self::dropdown('tickets', self::TICKET_LISTS),
            'vehicleDropdown' => self::dropdown('vehicles', self::VEHICLE_LISTS),
            'vehicleCompany' => self::party('vehicle-company', 'Vehicle company'),
            'financeCompany' => self::party('finance-company', 'Finance company'),
            'customer' => self::party('customer', 'Customer'),
            'serviceType' => [
                'title' => 'Service type', 'module' => 'vehicles', 'table' => 'service_types', 'order' => 't.name',
                'fields' => [
                    self::f('name', 'Service type', 'text', $req + ['maxLength' => 80]),
                    self::f('short_name', 'Short name', 'text', $req + ['maxLength' => 12]),
                    self::f('type', 'Type', 'select', $req + ['options' => ['Service', 'Inspection', 'Repair']]),
                    self::f('interval_type', 'Interval type', 'select', $req + ['options' => ['Days', 'Months', 'Km']]),
                    self::f('interval_value', 'Interval value', 'number', $req + ['min' => 1, 'max' => 1000000, 'integer' => true, 'default' => 12]),
                    self::f('remind_before_days', 'Remind before (days)', 'number', ['min' => 0, 'max' => 365, 'integer' => true, 'default' => 14]),
                    self::f('speedo_required', 'Speedometer reading required', 'checkbox'),
                    self::f('bg_colour', 'Calendar colour', 'colour', ['default' => '#2f80ed']),
                ],
                'columns' => [
                    self::c('name', 'Service Type', 'primary'), self::c('short_name', 'Short Name'), self::c('type', 'Type', 'badge'),
                    self::c('interval_type', 'Interval Type'), self::c('interval_value', 'Interval Value', 'number'),
                    self::c('remind_before_days', 'Remind Before In Days', 'number'), self::c('speedo_required', 'Speedometer Required', 'bool'),
                    self::c('bg_colour', 'BG Colour', 'colour'),
                ],
            ],
            'vehicle' => [
                'title' => 'Vehicle', 'module' => 'vehicles', 'table' => 'vehicles', 'order' => 't.fleet_no',
                'joins' => 'LEFT JOIN parties vc ON vc.id = t.vehicle_company_id LEFT JOIN parties fc ON fc.id = t.finance_company_id LEFT JOIN parties cu ON cu.id = t.customer_id',
                'extra' => ", vc.name AS vehicle_company, COALESCE(fc.name, 'Owned') AS finance_company, COALESCE(cu.name, 'Off hire') AS customer, " . self::FLEET . ' AS fleet',
                'fields' => [
                    self::f('fleet_no', 'Vehicle ID', 'text', $req + ['maxLength' => 20, 'help' => 'Must be unique, e.g. FL-017']),
                    self::f('registration', 'Registration', 'text', ['maxLength' => 15, 'help' => 'Leave blank for a trailer']),
                    self::f('vehicle_company_id', 'Vehicle company', 'relation', $req + ['list' => 'vehicleCompanies']),
                    self::f('type', 'Vehicle type', 'select', $req + ['list' => 'Vehicle Type']),
                    self::f('make', 'Vehicle make', 'select', $req + ['list' => 'Vehicle Make']),
                    self::f('model', 'Vehicle model', 'select', $req + ['list' => 'Vehicle Model']),
                    self::f('fuel_type', 'Fuel type', 'select', ['list' => 'Fuel Type']),
                    self::f('engine_make', 'Engine make', 'select', ['list' => 'Engine Make']),
                    self::f('axle_type', 'Axle type', 'select', ['list' => 'Axle Type']),
                    self::f('tracker', 'GPS tracker fitted', 'checkbox'),
                    self::f('finance_type', 'Finance type', 'select', $req + ['options' => ['Lease', 'HP', 'Cash']]),
                    self::f('finance_company_id', 'Finance company', 'relation', ['list' => 'financeCompanies']),
                    self::f('customer_id', 'On hire to (customer)', 'relation', ['list' => 'customers']),
                    self::f('contract_end', 'Hire contract end', 'date'),
                    self::f('reg_date', 'Registration date', 'date', $req),
                    self::f('finance_start', 'Finance start', 'date', $req),
                    self::f('finance_months', 'Finance term (months)', 'number', $req + ['min' => 1, 'max' => 120, 'integer' => true, 'default' => 48]),
                    self::f('purchase_price', 'Purchase price (£)', 'money'),
                    self::f('monthly_cost', 'Monthly finance cost (£)', 'money'),
                    self::f('monthly_rental', 'Monthly rental charged (£)', 'money'),
                    self::f('balloon', 'Balloon payment (£)', 'money'),
                    self::f('notes', 'Notes', 'textarea', $wide + ['maxLength' => 1000]),
                ],
                'columns' => [
                    self::c('fleet_no', 'Vehicle ID', 'primary'), self::c('registration', 'Registration', 'plate'), self::c('vehicle_company', 'Vehicle Company'),
                    self::c('make', 'Vehicle Make'), self::c('model', 'Vehicle Model'), self::c('type', 'Vehicle Type'), self::c('tracker', 'Tracker', 'tracker'),
                    self::c('finance_company', 'Finance Company'), self::c('finance_type', 'Finance Type', 'badge', ['hidden' => true]),
                    self::c('customer', 'Customer'), self::c('contract_end', 'Contract End', 'date', ['hidden' => true]),
                    self::c('fuel_type', 'Fuel Type', 'text', ['hidden' => true]), self::c('engine_make', 'Engine Make', 'text', ['hidden' => true]), self::c('axle_type', 'Axle Type', 'text', ['hidden' => true]),
                    self::c('reg_date', 'Registered', 'date', ['hidden' => true]), self::c('balloon', 'Balloon', 'money', ['hidden' => true]), self::c('notes', 'Notes', 'text', ['hidden' => true]),
                    self::c('monthly_cost', 'Cost (M)', 'money', ['total' => true]), self::c('monthly_rental', 'Rental (M)', 'money', ['total' => true]),
                ],
            ],
            'booking' => [
                'title' => 'Booking', 'module' => 'vehicles', 'table' => 'bookings', 'order' => 't.start_date',
                'joins' => 'JOIN vehicles v ON v.id = t.vehicle_id', 'extra' => ', v.fleet_no, v.registration',
                'fields' => [
                    self::f('vehicle_id', 'Vehicle', 'relation', $req + ['list' => 'vehicles']),
                    self::f('kind', 'Booking type', 'select', $req + ['options' => ['Hire', 'Service', 'Off road']]),
                    self::f('customer_id', 'Customer', 'relation', ['list' => 'customers', 'showWhen' => ['kind', ['Hire']]]),
                    self::f('title', 'Title', 'text', $req + ['maxLength' => 80]),
                    self::f('start_date', 'Start', 'date', $req),
                    self::f('end_date', 'End', 'date', $req),
                ],
                'columns' => [],
            ],
            'jobCard' => [
                'title' => 'Job card', 'module' => 'vehicles', 'table' => 'job_cards', 'order' => 't.job_date',
                'joins' => 'JOIN vehicles v ON v.id = t.vehicle_id JOIN service_types s ON s.id = t.service_type_id',
                'extra' => ', v.fleet_no, v.registration, s.name AS service_type, s.short_name, s.bg_colour, s.speedo_required',
                'fields' => [
                    self::f('vehicle_id', 'Vehicle', 'relation', $req + ['list' => 'vehicles']),
                    self::f('service_type_id', 'Service type', 'relation', $req + ['list' => 'serviceTypes']),
                    self::f('job_date', 'Date', 'date', $req),
                    self::f('status', 'Status', 'select', $req + ['options' => ['Pending', 'Completed'], 'default' => 'Pending']),
                    self::f('odometer', 'Odometer (km)', 'number', ['min' => 0, 'max' => 5000000, 'integer' => true, 'default' => 0]),
                    self::f('cost', 'Cost (£)', 'money'),
                    self::f('notes', 'Notes', 'textarea', $wide + ['maxLength' => 1000]),
                ],
                'columns' => [],
            ],
            'recharge' => [
                'title' => 'Recharge', 'module' => 'vehicles', 'table' => 'recharges', 'files' => true, 'order' => 't.recharge_date DESC',
                'joins' => 'JOIN vehicles v ON v.id = t.vehicle_id JOIN parties cu ON cu.id = t.customer_id LEFT JOIN suppliers s ON s.id = t.supplier_id',
                'extra' => ", COALESCE(NULLIF(v.registration, ''), v.fleet_no) AS registration, cu.name AS customer, s.name AS supplier" . $files('recharge'),
                'fields' => [
                    self::f('vehicle_id', 'Vehicle', 'relation', $req + ['list' => 'vehicles']),
                    self::f('customer_id', 'Customer', 'relation', $req + ['list' => 'customers']),
                    self::f('recharge_type', 'Recharge type', 'select', $req + ['list' => 'Recharge Type']),
                    self::f('supplier_id', 'Supplier', 'relation', ['list' => 'suppliers']),
                    self::f('recharge_date', 'Recharge date', 'date', $req),
                    self::f('cost', 'Recharge cost (£)', 'money', ['help' => 'What it cost us']),
                    self::f('charge', 'Recharge charge (£)', 'money', ['help' => 'What we bill the customer']),
                    self::f('notes', 'Notes', 'textarea', $wide + ['maxLength' => 1000]),
                ],
                'columns' => [
                    self::c('ref', 'Ref', 'primary'), self::c('customer', 'Customer Name'), self::c('recharge_date', 'Recharge Date', 'date'),
                    self::c('registration', 'Vehicle Reg', 'plate'), self::c('recharge_type', 'Recharge Type Name'), self::c('supplier', 'Supplier Name'),
                    self::c('cost', 'Recharge Cost', 'money', ['total' => true]), self::c('charge', 'Recharge Charge', 'money', ['total' => true]),
                    self::c('files', 'Files', 'number'),
                ],
            ],
            'supplier' => [
                'title' => 'Supplier', 'module' => 'po', 'table' => 'suppliers', 'order' => 't.name',
                'extra' => ", (SELECT COUNT(*) FROM purchase_orders p WHERE p.supplier_id = t.id AND p.status IN ('Awaiting approval', 'Approved')) AS open_pos",
                'fields' => [
                    self::f('name', 'Supplier name', 'text', $req + $wide + ['minLength' => 2, 'maxLength' => 120]),
                    self::f('code', 'Code', 'text', ['maxLength' => 20, 'help' => 'Leave blank to generate one']),
                    self::f('payment_terms', 'Payment terms', 'select', $req + ['options' => self::PAYMENT_TERMS, 'default' => '30 days']),
                    self::f('contact', 'Contact name', 'text', ['maxLength' => 80]),
                    self::f('email', 'Email', 'email', $req),
                    self::f('phone', 'Phone', 'tel'),
                    self::f('active', 'Active', 'checkbox', ['default' => 1]),
                    self::f('address', 'Address', 'textarea', $wide + ['maxLength' => 300]),
                ],
                'columns' => [
                    self::c('name', 'Supplier', 'primary'), self::c('code', 'Code'), self::c('contact', 'Contact'), self::c('email', 'Email'),
                    self::c('phone', 'Phone'), self::c('payment_terms', 'Payment Terms'), self::c('open_pos', 'Open POs', 'number'), self::c('active', 'Active', 'bool'),
                ],
            ],
            'invoice' => [
                'title' => 'Invoice', 'module' => 'po', 'table' => 'invoices', 'files' => true, 'order' => 't.invoice_date DESC',
                'joins' => 'JOIN purchase_orders p ON p.id = t.po_id JOIN suppliers s ON s.id = p.supplier_id JOIN po_dimensions d ON d.id = p.department_id',
                'extra' => ", p.po_number, s.name AS supplier, d.name AS department, ROUND(t.amount - t.paid, 2) AS balance,
                    CASE WHEN t.paid >= t.amount THEN 'Paid' WHEN t.paid > 0 THEN 'Part paid' ELSE 'Pending' END AS status" . $files('invoice'),
                'fields' => [
                    self::f('number', 'Invoice number', 'text', $req + ['maxLength' => 40]),
                    self::f('po_id', 'Purchase order', 'relation', $req + ['list' => 'pos', 'help' => 'Approved and closed orders']),
                    self::f('invoice_date', 'Invoice date', 'date', $req),
                    self::f('amount', 'Amount (£)', 'money', $req + ['min' => 0.01]),
                    self::f('paid', 'Paid so far (£)', 'money'),
                    self::f('payment_method', 'Payment method', 'select', ['options' => ['Bank', 'Card', 'Cash']]),
                    self::f('paid_date', 'Paid date', 'date'),
                    self::f('notes', 'Notes', 'textarea', $wide + ['maxLength' => 1000]),
                ],
                'columns' => [
                    self::c('number', 'Invoice', 'primary'), self::c('invoice_date', 'Date', 'date'), self::c('po_number', 'PO Number'), self::c('supplier', 'Supplier'),
                    self::c('department', 'Department'), self::c('amount', 'Amount', 'money', ['total' => true]), self::c('paid', 'Paid', 'money', ['total' => true]),
                    self::c('balance', 'Balance', 'money', ['total' => true]), self::c('status', 'Status', 'badge'), self::c('files', 'Files', 'number', ['hidden' => true]),
                ],
            ],
            'project' => self::dimension('project', 'Project'),
            'department' => self::dimension('department', 'Department'),
            'costCentre' => self::dimension('cost-centre', 'Cost centre'),
        ];
    }

    /** Choices for every list the given fields use: [list => [{value, label, parent?}]]. */
    public static function options(array $fields, int $company): array
    {
        $out = [];
        foreach ($fields as $f) {
            if (isset($f['list'])) {
                $out[$f['list']] ??= self::listOptions($f['list'], $company);
            }
        }
        return $out;
    }

    public static function listOptions(string $list, int $company): array
    {
        $veh = "fleet_no || CASE WHEN registration <> '' THEN ' · ' || registration ELSE '' END || ' · ' || make || ' ' || model";
        $sql = match ($list) {
            'users' => 'SELECT id AS value, name AS label FROM users WHERE account_company_id = ? AND active = 1 ORDER BY name',
            'vehicles' => "SELECT id AS value, $veh AS label FROM vehicles WHERE account_company_id = ? AND fleet_status = 'Current' ORDER BY fleet_no",
            'vehicleCompanies' => "SELECT id AS value, name AS label FROM parties WHERE account_company_id = ? AND kind = 'vehicle-company' AND active = 1 ORDER BY name",
            'financeCompanies' => "SELECT id AS value, name AS label FROM parties WHERE account_company_id = ? AND kind = 'finance-company' AND active = 1 ORDER BY name",
            'customers' => "SELECT id AS value, name AS label FROM parties WHERE account_company_id = ? AND kind = 'customer' AND active = 1 ORDER BY name",
            'serviceTypes' => 'SELECT id AS value, name AS label FROM service_types WHERE account_company_id = ? ORDER BY name',
            'suppliers' => 'SELECT id AS value, name AS label FROM suppliers WHERE account_company_id = ? AND active = 1 ORDER BY name',
            'pos' => "SELECT id AS value, po_number AS label FROM purchase_orders WHERE account_company_id = ? AND status IN ('Approved', 'Closed') ORDER BY po_number DESC",
            'projects' => "SELECT id AS value, name AS label FROM po_dimensions WHERE account_company_id = ? AND kind = 'project' ORDER BY name",
            'departments' => "SELECT id AS value, name AS label FROM po_dimensions WHERE account_company_id = ? AND kind = 'department' ORDER BY name",
            'costCentres' => "SELECT id AS value, name AS label FROM po_dimensions WHERE account_company_id = ? AND kind = 'cost-centre' ORDER BY name",
            default => null,
        };
        if ($sql) {
            return DatabaseRows::stringValues(Database::all($sql, [$company]));
        }
        $rows = Database::all('SELECT name, value FROM dropdown_items WHERE account_company_id = ? AND list = ? ORDER BY name', [$company, $list]);
        return array_map(fn ($r) => $list === 'Sub Type'
            ? ['value' => $r['name'], 'label' => $r['name'], 'parent' => $r['value']]
            : ['value' => $r['value'], 'label' => $r['name']], $rows);
    }
}
