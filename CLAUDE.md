# TJC Tax

Thai web app for tax and accounting: free tax calculators, a directory of accountants with paid consultations, and a marketplace for accounting files. UI text is Thai. TJC Tax is a project of the company TJC (TJC Corporation in the site footer), and TJC comes from the company name: do not rename it. The site shows users the name "AccSpace" (`app_name` in `config/config.php`). The default database name is `acct_market`. All three names mean this project.

## Stack

- PHP 8.1+ (tested with 8.5) without a framework, Composer or build step. MariaDB 10.6+ through PDO.
- Vanilla JavaScript and plain CSS split by area, served as written.

## Architecture

`public/<page>.php` → `src/bootstrap.php` (config, classes, session, security headers) → static service classes in `src/` → `Database::pdo()` → HTML, a redirect, or JSON.

There is no router and no autoloader: one file per page, and every class is listed in `src/bootstrap.php`.

| Path | Holds |
|---|---|
| `public/` | Pages. `account/` = signed-in users, `admin/` = back office, `api/` = address lookup, `webhooks/` = Opn |
| `src/` | Services, `helpers.php`, `views/` (layouts and partials), `emails/` (templates) |
| `config/` | `config.php` = defaults and env vars; `local.php` = local overrides and secrets, gitignored |
| `database/` | `schema.sql` (full schema), `seed.sql`, numbered `migrations/` |
| `tools/` | CLI scripts: `cron/` (mail queue, payment sync, backup, file scan), `admin/` (admin creation, 2FA reset, mail test), `setup/` (address import, share image), `dev/` (finding PHP, demo data, test cleanup, tax rules dump, Dev panel) |
| `tests/` | Suites grouped by area (`calculators`, `accounts`, `directory`, `shop`, `payments`, `site`); `support/` = HTTP client and fake Opn/SMTP/clamd servers |
| `storage/` | Private files, mail output, logs, `secret.key` |

## Modules

| Module | Main code | Status |
|---|---|---|
| Personal tax calculator | `tax-engine.js`, `tax-ui.js`, `TaxRules` | Implemented; rates come from the DB, except the 0.5% method in the engine. The 2569 (2026) rules are marked unverified there |
| SME tax calculators | `src/views/sme_calculators.php`, `sme-calculators.js` | Implemented; rates are hard-coded in the JS |
| Accountant directory, leads, reviews | `Accountants`, `Providers` | Implemented |
| Accountant plans (free/pro/premium) | `accountant_profiles.plan` | Partial: an admin sets the plan; no purchase or expiry |
| File marketplace | `Shop`, `Uploads`, `Scanner` | Implemented |
| Order payments | `Payments`, `OmiseClient` | Implemented (Opn/Omise, or `mock` by default) |
| Seller payouts and withholding tax | `Payouts` | Implemented; an admin makes the bank transfer by hand |
| Refunds | `Shop::refundOrder` | Partial: records a refund that was made in Opn by hand |
| Consultations | `Consultations`, `ConsultationPayments` | Partial: booking and payment work; no emails, admin page, refund or payout to the accountant, and account deletion and export do not handle bookings |
| Users, 2FA, team permissions, audit log | `Auth`, `TwoFactor`, `Team`, `AdminLog` | Implemented; there is no way to suspend a user |
| Saved tax plans | `tax_plans` table | Declared only: account deletion and export touch it, no feature uses it |
| `public/sme-calculators.php` | | Deprecated: redirects to `tax-calculator.php?type=business` |

## Find PHP and MySQL

Every developer installs them in a different place, so never assume a path or write one into a file. On Windows, in PowerShell from the repository root:

```powershell
$php = powershell -NoProfile -ExecutionPolicy Bypass -File tools/dev/find-php.ps1
```

- It checks `PHP_BIN`, PATH, a running XAMPP, then common folders on every drive. If it finds nothing, ask the user where PHP is and suggest `setx PHP_BIN "<path to php.exe>"`.
- In XAMPP, `mysql.exe` is in `mysql\bin` next to the `php` folder.
- Variables do not carry over between tool calls: set `$php` in the same call that uses it.
- On macOS or Linux use `php` and `mysql`.

## First run after cloning

1. Start MySQL (XAMPP Control Panel). PHP needs the extensions listed in `DEPLOY.md` section 1.
2. Create the database: use the dump the team shares, or follow `DEPLOY.md` section 3 for an empty one. Ask before importing over an existing database.
3. The defaults are host `127.0.0.1`, user `root`, no password, database `acct_market`. Only if yours differ, create `config/local.php` with just the differing keys:

   ```php
   <?php
   return ['db' => ['name' => 'your_database']];
   ```

   Do not copy `local.example.php` as it is for development: it switches payments to Opn with placeholder keys.
4. Optional demo data, for a disposable database only: `& $php tools/dev/seed-demo.php`.
5. For an admin account, the user runs `tools/admin/make-admin.php <email>`; it prints the password once.

Uploaded product files, images and `storage/secret.key` are not in Git, so products from a shared dump can lack their files.

## Run it

```powershell
& $php -S 127.0.0.1:8090 tests/app-router.php
```

Open http://127.0.0.1:8090/. Check whether something already answers on 8090 before starting a server. This router ignores `.htaccess`.

By default mail is written to `storage/mail/`, sign-up and login codes appear on screen, and payments are simulated.

### With the Dev panel

```powershell
& $php -S 127.0.0.1:8091 tools/dev/panel/router.php
```

Open http://127.0.0.1:8091/ and press the floating **Dev** button at the bottom right. It switches between test accounts (buyer, seller, admin, signed out), sets the test seller's products to 0, 5 or 45, compares screen sizes, opens written mail, shows error pages as on the live site, and runs a fixed list of commands. The panel appears only on this address, not on 8090 or Apache, and only from this machine.

Switching accounts or products creates `dev-*@example.test` accounts in the connected database, one of them an admin. Delete them before sharing a dump or going live.

## Check a change

```powershell
& $php -l <file.php>
node tests/calculators/sme-calculators.test.js
node tests/calculators/tax-engine.test.js   # finds PHP itself; reads tax rules from the DB
```

The `tests/*/*-e2e.php` suites create and delete rows in the connected database. Read `.claude/rules/testing.md` before running one.

## Database

- `config/local.php` decides which database is used. It holds secrets: do not read it, print it or copy from it. To learn the database name, run `SELECT DATABASE()` through `Database::pdo()`.
- A shared dump may contain real people's details. Do not modify or quote it without approval.
- Money is an integer number of satang. Times are Asia/Bangkok.

## Always

- Ask before committing or pushing, and include only the files the user named. Unrelated uncommitted work stays uncommitted. `.claude/rules/git-workflow.md` is authoritative.
- Match the surrounding code; do not add a framework, dependency or build step.
- `DEPLOY.md` covers installation, cron jobs, ClamAV and the launch checklist. It is written in Thai.

## Rules and skills

Path-specific rules load when you work on matching files: `php-pages`, `database`, `payments`, `frontend`, `testing`. `git-workflow` always loads.

Skills: `ui-style`, `git-review-commit-push`, `review-changes`, `change-database`, `investigate-bug`.
