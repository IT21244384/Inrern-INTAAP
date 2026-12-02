-- VMS schema (SQLite). Types and constraints are kept close to MySQL so the
-- schema ports with small changes (AUTOINCREMENT -> AUTO_INCREMENT, TEXT -> VARCHAR).
-- Every business table is scoped by account_company_id (multi-tenant).

PRAGMA foreign_keys = OFF;

DROP TABLE IF EXISTS ticket_attachments;
DROP TABLE IF EXISTS ticket_types;
DROP TABLE IF EXISTS finance_companies;
DROP TABLE IF EXISTS attachments;
DROP TABLE IF EXISTS invoices;
DROP TABLE IF EXISTS po_lines;
DROP TABLE IF EXISTS purchase_orders;
DROP TABLE IF EXISTS budgets;
DROP TABLE IF EXISTS po_dimensions;
DROP TABLE IF EXISTS recharges;
DROP TABLE IF EXISTS job_cards;
DROP TABLE IF EXISTS service_types;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS tickets;
DROP TABLE IF EXISTS vehicles;
DROP TABLE IF EXISTS suppliers;
DROP TABLE IF EXISTS parties;
DROP TABLE IF EXISTS dropdown_items;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS account_companies;

PRAGMA foreign_keys = ON;

CREATE TABLE account_companies (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  address TEXT NOT NULL DEFAULT '',
  phone TEXT NOT NULL DEFAULT '',
  email TEXT NOT NULL DEFAULT '',
  website TEXT NOT NULL DEFAULT '',
  tax_number TEXT NOT NULL DEFAULT '',
  fy_start_month INTEGER NOT NULL DEFAULT 4,
  vehicle_reg_on_po TEXT NOT NULL DEFAULT 'optional' CHECK (vehicle_reg_on_po IN ('hidden', 'optional', 'required'))
);

CREATE TABLE users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  first_name TEXT NOT NULL,
  last_name TEXT NOT NULL,
  name TEXT NOT NULL,
  initials TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE,
  mobile TEXT NOT NULL DEFAULT '',
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'staff' CHECK (role IN ('admin', 'staff')),
  team TEXT NOT NULL DEFAULT '',
  avatar TEXT,
  active INTEGER NOT NULL DEFAULT 1,
  access_tickets INTEGER NOT NULL DEFAULT 1,
  access_vehicles INTEGER NOT NULL DEFAULT 1,
  access_po INTEGER NOT NULL DEFAULT 1,
  po_can_create INTEGER NOT NULL DEFAULT 1,
  po_can_approve INTEGER NOT NULL DEFAULT 0,
  po_approval_limit NUMERIC NOT NULL DEFAULT 0 -- 0 = no limit
);

-- Admin-managed lists. For the "Sub Type" list, value holds the main type it belongs to.
CREATE TABLE dropdown_items (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  module TEXT NOT NULL CHECK (module IN ('tickets', 'vehicles')),
  list TEXT NOT NULL,
  name TEXT NOT NULL,
  value TEXT NOT NULL,
  created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL
);

-- Vehicle companies, finance companies and customers share one shape.
CREATE TABLE parties (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  kind TEXT NOT NULL CHECK (kind IN ('vehicle-company', 'finance-company', 'customer')),
  name TEXT NOT NULL,
  address TEXT NOT NULL DEFAULT '',
  tel TEXT NOT NULL DEFAULT '',
  mobile TEXT NOT NULL DEFAULT '',
  fax TEXT NOT NULL DEFAULT '',
  email TEXT NOT NULL DEFAULT '',
  contact_person TEXT NOT NULL DEFAULT '',
  notes TEXT NOT NULL DEFAULT '',
  active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE vehicles (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  fleet_no TEXT NOT NULL,
  registration TEXT NOT NULL DEFAULT '',
  vehicle_company_id INTEGER NOT NULL REFERENCES parties(id),
  make TEXT NOT NULL,
  model TEXT NOT NULL,
  type TEXT NOT NULL,
  fuel_type TEXT NOT NULL DEFAULT '',
  engine_make TEXT NOT NULL DEFAULT '',
  axle_type TEXT NOT NULL DEFAULT '',
  tracker INTEGER NOT NULL DEFAULT 0,
  finance_type TEXT NOT NULL CHECK (finance_type IN ('Lease', 'HP', 'Cash')),
  finance_company_id INTEGER REFERENCES parties(id),
  customer_id INTEGER REFERENCES parties(id),
  fleet_status TEXT NOT NULL DEFAULT 'Current' CHECK (fleet_status IN ('Current', 'De-fleeted')),
  reg_date TEXT NOT NULL,
  contract_end TEXT,
  finance_start TEXT NOT NULL,
  finance_months INTEGER NOT NULL DEFAULT 48,
  purchase_price NUMERIC NOT NULL DEFAULT 0,
  monthly_cost NUMERIC NOT NULL DEFAULT 0,
  monthly_rental NUMERIC NOT NULL DEFAULT 0,
  balloon NUMERIC NOT NULL DEFAULT 0,
  resale_price NUMERIC NOT NULL DEFAULT 0,
  resale_date TEXT,
  notes TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL,
  UNIQUE (account_company_id, fleet_no)
);

CREATE TABLE tickets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  ref TEXT NOT NULL,
  kind TEXT NOT NULL DEFAULT 'Ticket' CHECK (kind IN ('Ticket', 'Task', 'Meeting', 'Staging')),
  project TEXT NOT NULL DEFAULT '',
  main_type TEXT NOT NULL,
  sub_type TEXT NOT NULL DEFAULT '',
  priority TEXT NOT NULL CHECK (priority IN ('Urgent', 'Standard')),
  status TEXT NOT NULL CHECK (status IN ('Pending', 'In Progress', 'Complete')),
  description TEXT NOT NULL,
  created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  assigned_to INTEGER REFERENCES users(id) ON DELETE SET NULL,
  assigned_team TEXT NOT NULL DEFAULT '',
  vehicle_id INTEGER REFERENCES vehicles(id) ON DELETE SET NULL,
  task_subject TEXT NOT NULL DEFAULT '',
  task_date TEXT,
  rating INTEGER NOT NULL DEFAULT 0, -- 0 = not rated
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  completed_at TEXT,
  UNIQUE (account_company_id, ref)
);

CREATE TABLE bookings (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  vehicle_id INTEGER NOT NULL REFERENCES vehicles(id) ON DELETE CASCADE,
  customer_id INTEGER REFERENCES parties(id),
  kind TEXT NOT NULL CHECK (kind IN ('Hire', 'Service', 'Off road')),
  title TEXT NOT NULL,
  start_date TEXT NOT NULL,
  end_date TEXT NOT NULL
);

CREATE TABLE service_types (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  name TEXT NOT NULL,
  short_name TEXT NOT NULL,
  type TEXT NOT NULL CHECK (type IN ('Service', 'Inspection', 'Repair')),
  interval_type TEXT NOT NULL CHECK (interval_type IN ('Days', 'Months', 'Km')),
  interval_value INTEGER NOT NULL DEFAULT 12,
  remind_before_days INTEGER NOT NULL DEFAULT 14,
  speedo_required INTEGER NOT NULL DEFAULT 0,
  bg_colour TEXT NOT NULL DEFAULT '#2f80ed'
);

CREATE TABLE job_cards (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  vehicle_id INTEGER NOT NULL REFERENCES vehicles(id) ON DELETE CASCADE,
  service_type_id INTEGER NOT NULL REFERENCES service_types(id),
  job_date TEXT NOT NULL,
  status TEXT NOT NULL CHECK (status IN ('Pending', 'Completed')),
  odometer INTEGER NOT NULL DEFAULT 0,
  cost NUMERIC NOT NULL DEFAULT 0,
  notes TEXT NOT NULL DEFAULT ''
);

CREATE TABLE suppliers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  code TEXT NOT NULL,
  name TEXT NOT NULL,
  contact TEXT NOT NULL DEFAULT '',
  email TEXT NOT NULL DEFAULT '',
  phone TEXT NOT NULL DEFAULT '',
  address TEXT NOT NULL DEFAULT '',
  payment_terms TEXT NOT NULL DEFAULT '30 days',
  active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL,
  UNIQUE (account_company_id, name),
  UNIQUE (account_company_id, code)
);

CREATE TABLE recharges (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  ref TEXT NOT NULL,
  vehicle_id INTEGER NOT NULL REFERENCES vehicles(id),
  customer_id INTEGER NOT NULL REFERENCES parties(id),
  supplier_id INTEGER REFERENCES suppliers(id),
  recharge_type TEXT NOT NULL,
  recharge_date TEXT NOT NULL,
  cost NUMERIC NOT NULL DEFAULT 0,
  charge NUMERIC NOT NULL DEFAULT 0,
  approved INTEGER NOT NULL DEFAULT 0,
  approved_at TEXT,
  checked INTEGER NOT NULL DEFAULT 0,
  paid INTEGER NOT NULL DEFAULT 0,
  status_note TEXT NOT NULL DEFAULT '',
  notes TEXT NOT NULL DEFAULT '',
  UNIQUE (account_company_id, ref)
);

-- Projects, departments and cost centres used to file POs and budgets.
CREATE TABLE po_dimensions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  kind TEXT NOT NULL CHECK (kind IN ('project', 'department', 'cost-centre')),
  name TEXT NOT NULL,
  code TEXT NOT NULL DEFAULT ''
);

CREATE TABLE budgets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  project_id INTEGER NOT NULL REFERENCES po_dimensions(id),
  department_id INTEGER NOT NULL REFERENCES po_dimensions(id),
  cost_centre_id INTEGER NOT NULL REFERENCES po_dimensions(id),
  month TEXT NOT NULL, -- YYYY-MM
  amount NUMERIC NOT NULL,
  UNIQUE (account_company_id, project_id, department_id, cost_centre_id, month)
);

CREATE TABLE purchase_orders (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  po_number TEXT NOT NULL,
  po_date TEXT NOT NULL,
  supplier_id INTEGER NOT NULL REFERENCES suppliers(id),
  project_id INTEGER NOT NULL REFERENCES po_dimensions(id),
  department_id INTEGER NOT NULL REFERENCES po_dimensions(id),
  cost_centre_id INTEGER NOT NULL REFERENCES po_dimensions(id),
  vehicle_reg TEXT NOT NULL DEFAULT '',
  notes TEXT NOT NULL DEFAULT '',
  total NUMERIC NOT NULL,
  status TEXT NOT NULL CHECK (status IN ('Draft', 'Awaiting approval', 'Approved', 'Closed', 'Rejected')),
  created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL,
  approved_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  approved_at TEXT,
  UNIQUE (account_company_id, po_number)
);

CREATE TABLE po_lines (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  po_id INTEGER NOT NULL REFERENCES purchase_orders(id) ON DELETE CASCADE,
  description TEXT NOT NULL,
  quantity NUMERIC NOT NULL,
  unit_price NUMERIC NOT NULL
);

CREATE TABLE invoices (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  number TEXT NOT NULL,
  invoice_date TEXT NOT NULL,
  po_id INTEGER NOT NULL REFERENCES purchase_orders(id),
  amount NUMERIC NOT NULL,
  paid NUMERIC NOT NULL DEFAULT 0,
  payment_method TEXT NOT NULL DEFAULT '',
  paid_date TEXT,
  notes TEXT NOT NULL DEFAULT ''
);

-- Files attached to tickets, recharges and invoices, stored outside the web root.
CREATE TABLE attachments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  entity TEXT NOT NULL CHECK (entity IN ('ticket', 'recharge', 'invoice')),
  entity_id INTEGER NOT NULL,
  original_name TEXT NOT NULL,
  stored_name TEXT NOT NULL,
  mime TEXT NOT NULL,
  size INTEGER NOT NULL,
  created_at TEXT NOT NULL
);

CREATE INDEX idx_tickets_company_status ON tickets (account_company_id, status);
CREATE INDEX idx_vehicles_company_status ON vehicles (account_company_id, fleet_status);
CREATE INDEX idx_po_company_date ON purchase_orders (account_company_id, po_date);
CREATE INDEX idx_attachments_entity ON attachments (entity, entity_id);
CREATE INDEX idx_dropdown_list ON dropdown_items (account_company_id, module, list);
