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

With the server running:

```bash
bash tests/api-smoke.sh
```

## How it works

```
public/
  index.php                 single page: loads libraries, embeds the CSRF token and the signed-in user
  assets/js/core/           api.js ($.ajax + CSRF), router.js, ui.js (formatting/snippets), widgets.js (DataTables, Chart.js, Smart UI)
  assets/js/layout.js       sign-in screen and app shell (sidebar, topbar)
  assets/js/pages/          tickets.js, vehicles.js, po.js. Each registers its routes.
  php/api/<module>/*.php    JSON endpoints
src/                        Database (PDO helpers), Api (envelope, session, CSRF), Validator, Po rules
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
| `tickets/list.php?scope=open\|mine\|assigned\|closed` | Ticket list, with counts for every scope in `meta.counts` |
| `tickets/summary.php` | Dashboard figures |
| `tickets/form-options.php` | Types, users and vehicles for the New Ticket form |
| `tickets/create.php`, `tickets/upload.php` | Create a ticket, then attach files (PNG/JPG/PDF up to 10 MB) |
| `vehicles/list.php?fleet_status=…`, `vehicles/summary.php` | Fleet list and dashboard |
| `po/list.php?status=active\|all\|…&department=…` | Purchase orders, with totals in `meta.totals` |
| `po/summary.php?month=YYYY-MM` | Budget by department, flagging `no_budget` and `over` |
| `suppliers/list.php`, `suppliers/create.php` | Suppliers, with email, phone and duplicate-name validation |

## Design decisions

- **Names, not IDs.** When a ticket's creator account has been deleted, the ticket shows "Unknown user" instead of a raw ID.
- **One source for vehicle totals.** Every dashboard figure is derived from the same current-fleet query.
- **Budgets.** A department with POs but no budget gets a warning, not a negative balance.
- **PO totals.** Draft and rejected POs are excluded unless "All statuses" is chosen.
- **Visible states.** Loading, empty and error states appear on every list and dashboard, and errors offer a Retry button.

## Licences

- Smart UI Community is the free, Apache-2.0 edition of Smart UI. The Grid, Chart and Scheduler components are commercial, so this project uses DataTables and Chart.js (both MIT) instead.
- jQuery, DataTables, Chart.js and Dropzone are MIT-licensed. JSZip is dual-licensed MIT/GPLv3.
