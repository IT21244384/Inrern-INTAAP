-- VMS schema (SQLite). Types and constraints are kept close to MySQL so the
-- schema ports with small changes (AUTOINCREMENT -> AUTO_INCREMENT, TEXT -> VARCHAR).
-- Every business table is scoped by account_company_id (multi-tenant).

PRAGMA foreign_keys = ON;

DROP TABLE IF EXISTS ticket_attachments;
DROP TABLE IF EXISTS tickets;
DROP TABLE IF EXISTS ticket_types;
DROP TABLE IF EXISTS purchase_orders;
DROP TABLE IF EXISTS budgets;
DROP TABLE IF EXISTS suppliers;
DROP TABLE IF EXISTS vehicles;
DROP TABLE IF EXISTS finance_companies;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS account_companies;

CREATE TABLE account_companies (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL
);

CREATE TABLE users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  name TEXT NOT NULL,
  initials TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'staff' CHECK (role IN ('admin', 'staff'))
);

CREATE TABLE ticket_types (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  main_type TEXT NOT NULL,
  sub_type TEXT NOT NULL,
  UNIQUE (account_company_id, main_type, sub_type)
);

CREATE TABLE finance_companies (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  name TEXT NOT NULL
);

CREATE TABLE vehicles (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  fleet_no TEXT NOT NULL,
  registration TEXT,
  make TEXT NOT NULL,
  model TEXT NOT NULL,
  type TEXT NOT NULL CHECK (type IN ('Truck', 'Van', 'Bus', 'Car', 'Trailer')),
  tracker TEXT NOT NULL CHECK (tracker IN ('Tracking', 'No GPS')),
  finance_company_id INTEGER REFERENCES finance_companies(id),
  fleet_status TEXT NOT NULL CHECK (fleet_status IN ('Current', 'De-fleeted', 'Expired')),
  monthly_cost NUMERIC NOT NULL DEFAULT 0,
  UNIQUE (account_company_id, fleet_no)
);

CREATE TABLE tickets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  ref TEXT NOT NULL,
  ticket_type_id INTEGER NOT NULL REFERENCES ticket_types(id),
  priority TEXT NOT NULL CHECK (priority IN ('Urgent', 'Standard')),
  status TEXT NOT NULL CHECK (status IN ('Pending', 'In Progress', 'Complete')),
  description TEXT NOT NULL,
  created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  assigned_to INTEGER REFERENCES users(id),
  vehicle_id INTEGER REFERENCES vehicles(id),
  task_date TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE (account_company_id, ref)
);

CREATE TABLE ticket_attachments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER NOT NULL REFERENCES tickets(id) ON DELETE CASCADE,
  original_name TEXT NOT NULL,
  stored_name TEXT NOT NULL,
  mime TEXT NOT NULL,
  size INTEGER NOT NULL,
  created_at TEXT NOT NULL
);

CREATE TABLE suppliers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  name TEXT NOT NULL,
  contact TEXT,
  email TEXT NOT NULL,
  phone TEXT,
  created_at TEXT NOT NULL,
  UNIQUE (account_company_id, name)
);

CREATE TABLE purchase_orders (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  po_number TEXT NOT NULL,
  po_date TEXT NOT NULL,
  supplier_id INTEGER NOT NULL REFERENCES suppliers(id),
  department TEXT NOT NULL CHECK (department IN ('IT', 'Garage', 'Payroll', 'Operations')),
  total NUMERIC NOT NULL,
  invoiced NUMERIC NOT NULL DEFAULT 0,
  status TEXT NOT NULL CHECK (status IN ('Draft', 'Awaiting approval', 'Approved', 'Paid', 'Rejected')),
  UNIQUE (account_company_id, po_number)
);

CREATE TABLE budgets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_company_id INTEGER NOT NULL REFERENCES account_companies(id),
  department TEXT NOT NULL,
  month TEXT NOT NULL, -- YYYY-MM
  amount NUMERIC NOT NULL,
  UNIQUE (account_company_id, department, month)
);

CREATE INDEX idx_tickets_company_status ON tickets (account_company_id, status);
CREATE INDEX idx_vehicles_company_status ON vehicles (account_company_id, fleet_status);
CREATE INDEX idx_po_company_date ON purchase_orders (account_company_id, po_date);
