# VMS: PHP + jQuery prototype

A Vehicle Management System prototype covering three modules: Support Ticket, Vehicle Management and Supplier PO. It uses a classic stack:

| Layer | Technology |
| --- | --- |
| Front end | jQuery 3.7, Smart UI Community web components (tabs, drop-downs, windows, toasts) |
| Tables | DataTables 2 with Responsive and Buttons (Excel export via JSZip) |
| Charts and uploads | Chart.js 4, Dropzone 6 |
| Routing | A small history-API router (`public/assets/js/core/router.js`) |
| Back end | Plain PHP 8 JSON endpoints: `public/php/api/<module>/<action>.php` |
| Database | SQLite through PDO. The schema stays close to MySQL. |
| Web server | PHP's built-in server for development, nginx + PHP-FPM in production (`deploy/nginx.conf.example`) |

> All data is fictional. The companies, people, suppliers, finance companies and registrations in `database/seed.php` are invented.

## Run it locally

Requirements: PHP 8.1+ and Node 18+. Node is only used to copy library files and start the server.

```bash
npm install          # installs the libraries and copies them into public/vendor
npm run db:seed      # creates storage/vms.sqlite with sample data
npm run dev          # http://127.0.0.1:8080
```

Sign in with any seeded account, for example `jordan.day@northwind.test`. The password for every demo account is the `DEMO_PASSWORD` constant in `database/seed.php`. These accounts are for local development only.

`npm run dev` enables the `pdo_sqlite`, `mbstring` and `fileinfo` extensions on the command line, so your global `php.ini` doesn't need editing. If `php` isn't on your PATH, set `PHP_BINARY` to the executable.

### API smoke test

With the server running (it creates and removes its own test records):

```bash
bash tests/api-smoke.sh
```

## How it works

```
public/
  index.php                 single page: loads libraries, embeds the CSRF token and the signed-in user
  assets/js/core/           api.js ($.ajax + CSRF), router.js, ui.js (formatting/snippets), widgets.js (DataTables, Chart.js, Smart UI),
                            form.js (record windows, attachments), crud.js (standard list pages)
  assets/js/layout.js       sign-in screen and app shell (sidebar, topbar)
  assets/js/pages/          overview, tickets, vehicles, fleet-ops, po, account. Each registers its routes.
  php/api/<module>/*.php    JSON endpoints
src/                        Database (PDO helpers), Api (envelope, session, CSRF), Validator, Entities (record definitions),
                            Form, Records (rules per type), Fleet (reports), Po, Users
database/                   schema.sql, seed.php
storage/                    SQLite file and uploaded attachments (outside the web root)
router.php                  dev-server rules matching the nginx config
```

**API conventions**

- Every response is `{ success, message, data, meta }`.
- Validation errors return HTTP 422 with `meta.errors` keyed by field.
- Sessions use `password_hash`. Every POST needs the `X-CSRF-Token` header.
- Every query is filtered by the signed-in user's `account_company_id`, so one company can never see another's data.

| Endpoint | Purpose |
| --- | --- |
| `auth/login.php`, `auth/logout.php`, `auth/me.php` | Session sign-in |
| `records/list.php?entity=…`, `records/save.php`, `records/delete.php` | Every record type in `src/Entities.php`: tickets, vehicles, bookings, job cards, recharges, invoices, suppliers, customers, settings lists and more. The list also returns the form fields, columns and choices |
| `attachments/*.php` | Files on tickets, recharges and invoices (PNG/JPG/PDF up to 10 MB) |
| `overview/summary.php` | System Overview cards |
| `tickets/summary.php?scope=…`, `tickets/performance.php?user=&from=&to=` | Ticket dashboard and Staff Performance |
| `vehicles/summary.php`, `vehicles/report.php?report=…`, `vehicles/fleet-status.php` | Fleet dashboard, the eight reports, de-fleet and restore |
| `recharges/approve.php`, `recharges/billing.php` | Bulk actions on recharges |
| `po/list.php`, `po/get.php`, `po/save.php`, `po/decide.php`, `po/delete.php`, `po/summary.php?month=…` | Purchase orders, approval and dashboard |
| `budgets/list.php?year=…`, `budgets/save.php`, `settings/po.php` | Budgets and PO settings |
| `users/*.php` | Staff accounts, module access and PO permissions (administrators) |
| `account/*.php` | Own profile, password, photo and the company profile |

## Pages

| Area | Pages |
| --- | --- |
| General | System Overview |
| Support Ticket | Dashboard, Ticket List, Staff Performance, Dropdown Items |
| Vehicle Management | Dashboard, Vehicles, Scheduler, Recharge Invoicing, Recharge Billing, Job Card |
| Vehicle reports | Lease, HP, Income, Recharge, Sub Company, Finance Liability, Total Income, P&L |
| Vehicle settings | Vehicle Companies, Finance Companies, Customers, Dropdown Items, Service Types |
| Supplier PO | Dashboard, Purchase Orders, Invoices, Suppliers, Reports, Budgets, PO Settings |
| Account | User Profile, Company Profile, Staff Access |

Pages are hidden, and their endpoints refuse requests, when a user has no access to the module. Staff Access and PO Settings are for administrators.

## Design decisions

- **Names, not IDs.** When a ticket's creator account has been deleted, the ticket shows "Unknown user" instead of a raw ID.
- **One source for vehicle totals.** Every dashboard figure is derived from the same current-fleet query.
- **Budgets.** A department with POs but no budget gets a warning, not a negative balance.
- **PO totals.** Draft and rejected POs are excluded unless "All statuses" is chosen.
- **Visible states.** Loading, empty and error states appear on every list and dashboard, and errors offer a Retry button.

## Licences

- Smart UI Community is the free, Apache-2.0 edition of Smart UI. The Grid, Chart and Scheduler components are commercial, so this project uses DataTables and Chart.js (both MIT) instead.
- jQuery, DataTables, Chart.js and Dropzone are MIT-licensed. JSZip is dual-licensed MIT/GPLv3.
