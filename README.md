# NexaBank Online Banking System

NexaBank is an independent, advanced **PHP/MySQL educational banking simulation** with its own source tree, database, and visual identity. It uses a dark navy sidebar, royal-purple actions, and cyan data accents. It does not reuse the GasConnect or AllocEdu projects or their databases.

> **Important:** NexaBank is a fictional institution. Every balance, deposit, withdrawal, transfer, account number, and notification is simulated. The project does not connect to UPI, NEFT, IMPS, SWIFT, a payment gateway, or any real banking network. Simulated funds have no monetary value.

## Included workflows

### Public website
- Responsive informational home, platform, security, and contact pages
- Local MySQL support inbox; no external email is sent
- Customer registration with administrator verification

### Customer workspace
- Dashboard with settled, available, and held balances
- Multiple savings/current accounts per customer
- Beneficiary creation, removal, and transfer quick-fill
- Immediate internal transfers with a separate transaction PIN
- High-value transfers reserved for administrator review
- Future-dated transfers with available-balance holds
- Simulated external deposits and withdrawals, explicitly labelled as fictional
- Cancellation of pending/scheduled transfers with atomic hold release
- Searchable/filterable activity, transaction events, and ledger details
- Dated statements with exact opening, running, and closing balances
- CSV export with spreadsheet-formula injection protection
- Notifications, profile photos, profile editing, password changes, and PIN changes

### Administrator console
- Operational dashboard and review queue
- Customer verification and first-account creation
- Customer activation/suspension and linked-account access control
- Account creation with zero or positive simulated opening deposits
- Account suspension and guarded closure (zero balance and no open holds)
- High-value approval, rejection, and scheduled-hold rejection
- Due-schedule processing from the console
- Transaction, customer, account, and support-message management
- Reports, portfolio summaries, policy settings, and activity logs

### Financial and security model
- Integer-paise calculations for transfers, holds, adjustments, statements, and account closure
- PDO prepared statements with native prepares
- InnoDB transactions and deterministic ascending-ID account locking
- `READ COMMITTED` sessions so limit aggregates remain fresh after lock waits
- Available balance = settled balance − active holds
- Balanced debit/credit ledger entries for internal transfers
- Unique idempotency tokens; a token reused with different payload details is rejected
- Role checks **and** record-ownership checks
- CSRF tokens on every state-changing form
- Password/PIN hashing, session ID regeneration, login throttling, and PIN throttling
- HttpOnly/SameSite session cookies and restrictive security headers/CSP
- Protected avatar storage outside the public directory, with MIME and image-dimension checks
- Output escaping and CSV formula neutralization

## Requirements

- PHP **8.1+** (release-tested on PHP 8.4.29)
- PDO MySQL, session, fileinfo, openssl, and standard PHP extensions
- MySQL **8+** or MariaDB **10.4+** (release-tested on MariaDB 11.8.9)
- InnoDB with foreign-key and `CHECK` constraint support
- Apache with `mod_rewrite` optional; the supplied query-string routes do not require rewriting
- Node.js is **not** an application requirement; it is only useful for optional JavaScript syntax checking

## Installation

### 1. Place the project

Extract the ZIP into a local directory, for example:

```text
htdocs/nexabank/
├── app/
├── config/
├── database/
├── public/
├── scripts/
├── storage/
└── tests/
```

For a production-like Apache virtual host, set the document root to `public/`. If using a shared XAMPP `htdocs` directory without a virtual host, open `http://localhost/nexabank/public/`; the root `index.php` also redirects to `public/`.

Keep `app/`, `config/`, `database/`, `scripts/`, `storage/`, and `tests/` outside the public document root. The supplied storage `.htaccess` files deny direct access as defense in depth.

### 2. Create and import the database

#### Option A: phpMyAdmin or another MySQL client

Import `database/schema.sql` as a database administrator. The script creates/uses `online_banking`, resets the ten NexaBank tables, and inserts demo data.

**Warning:** importing the schema resets existing NexaBank tables and demo data. Back up first.

#### Option B: safe CLI installer

The installer refuses to run unless `--fresh` is explicitly supplied:

```bash
cd /path/to/nexabank
export DB_HOST=127.0.0.1
export DB_PORT=3306
export DB_NAME=online_banking
export DB_ADMIN_USER=root
export DB_ADMIN_PASS='your-admin-password'
php scripts/install.php --fresh
```

For socket-based local administration:

```bash
export DB_SOCKET=/var/run/mysqld/mysqld.sock
export DB_NAME=online_banking
export DB_ADMIN_USER=root
php scripts/install.php --fresh
```

The installer verifies that exactly ten tables exist. `DB_NAME` may contain only letters, numbers, and underscores.

### 3. Configure a least-privilege application user

Example administrator SQL (replace the password and host as appropriate):

```sql
CREATE USER 'nexabank_app'@'localhost' IDENTIFIED BY 'replace-with-a-long-random-password';
GRANT SELECT, INSERT, UPDATE, DELETE ON online_banking.* TO 'nexabank_app'@'localhost';
FLUSH PRIVILEGES;
```

Set runtime environment variables in the web-server/PHP-FPM configuration:

```text
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=online_banking
DB_USER=nexabank_app
DB_PASS=replace-with-a-long-random-password
APP_DEBUG=false
```

`DB_SOCKET` can be used instead of host/port. Defaults are in `config/database.php`; environment variables are preferred so credentials are not committed. Do not use the administrator account for routine application requests.

### 4. Set writable storage permissions

The web-server user needs write access only to:

```text
storage/sessions/
storage/logs/
storage/uploads/avatars/
```

Do not make the entire project world-writable. Sessions and uploaded avatars must not be publicly downloadable.

### 5. Open NexaBank

For a quick local demonstration only:

```bash
export DB_HOST=127.0.0.1
export DB_PORT=3306
export DB_NAME=online_banking
export DB_USER=nexabank_app
export DB_PASS='replace-with-a-long-random-password'
php -S 127.0.0.1:8000 -t public
```

Then open `http://127.0.0.1:8000/`. PHP's built-in server is not intended for production.

## Demo access

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@nexabank.local` | `Admin@123` |
| Customer — Aarav | `customer@example.com` | `Customer@123` |
| Customer — Diya | `second@example.com` | `Customer@123` |
| Customer — Kabir | `third@example.com` | `Customer@123` |
| Pending customer | `pending@example.com` | `Customer@123` |

**Demo transaction PIN:** `2468`

The pending profile cannot sign in until an administrator verifies it. Seeded customer accounts:

| Customer | Account number | Type | Balance | Held |
|---|---:|---|---:|---:|
| Aarav | `100000000001` | Savings | ₹92,500.00 | ₹12,000.00 |
| Aarav | `100000000002` | Current | ₹18,000.00 | ₹1,500.00 |
| Diya | `100000000003` | Savings | ₹56,200.00 | ₹0.00 |
| Kabir | `100000000004` | Savings | ₹28,800.00 | ₹0.00 |

Transaction `NBDEMO1010` is pending high-value review. `NBDEMO1011` is scheduled two days after import. The holds reconcile to those records.

**Change all seeded credentials before any shared deployment.**

## Scheduled transfers

Due schedules are processed automatically when a signed-in user opens a dashboard or transaction route. An administrator can also choose **Process due schedules**.

For reliable processing without web traffic, configure a trusted CLI scheduler:

```bash
php /path/to/nexabank/scripts/process_scheduled.php
```

Example cron entry (provide database environment variables through a protected service/cron configuration):

```cron
* * * * * /usr/bin/php /path/to/nexabank/scripts/process_scheduled.php >> /path/to/nexabank/storage/logs/scheduler.log 2>&1
```

A due low-value transfer settles automatically. A due transfer above the review threshold moves to `pending` and keeps its hold until an administrator approves or rejects it. Failed validation never partially settles a transfer.

## Repeatable checks

With the demo database configured:

```bash
php tests/money_test.php
php tests/verify_install.php
php -l public/index.php
node --check public/assets/js/app.js   # optional; requires Node.js
```

`verify_install.php` expects pristine seed data. After experimenting, reset with the installer or schema import before running it again. See [TESTING.md](TESTING.md) for the release-verification evidence and scope.

## Project structure

```text
app/Core/                 PDO, authentication, helpers, and atomic BankService
app/Controllers/          Public, authentication, customer, and admin workflows
app/Views/                Escaped PHP views and shared components
config/                   Session/security bootstrap and environment DB config
database/schema.sql       Ten-table schema, constraints, and reconciling demo seed
public/                   Front controller, protected media endpoint, local assets
public/assets/css/        Original responsive navy/purple/cyan theme
public/assets/js/         Progressive enhancement and same-origin polling
scripts/install.php       Explicit --fresh CLI installer
scripts/process_scheduled.php
storage/                  Protected sessions, logs, and avatars
tests/                    Repeatable money and installation checks
```

## Troubleshooting

- **Database connection failed:** import the schema, verify environment variables, and confirm the application user has `SELECT/INSERT/UPDATE/DELETE` privileges.
- **HTTP 419:** the session/CSRF token expired. Refresh the form and retry; do not disable CSRF validation.
- **Avatar or session errors:** check write permissions on the specific storage subdirectories.
- **Scheduled item remains scheduled:** inspect its due time, account/customer status, available hold, and policy limits. An administrator can reject its hold if appropriate.
- **HTTP 500:** keep `APP_DEBUG=false` publicly and inspect the protected PHP/web-server log. Financial service exceptions roll back their database transaction.
- **Need pristine demo data:** back up anything important, then run `php scripts/install.php --fresh` with administrator credentials.

## Deployment boundary

This is an educational reference project, not a penetration-tested banking product. Before any public deployment, add HTTPS, infrastructure rate limiting, centralized monitoring, protected secrets, backups, security headers appropriate to the host, and an independent security review. Never enter real banking credentials or treat simulated balances as real money.
