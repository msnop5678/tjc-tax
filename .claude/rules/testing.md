---
paths:
  - "tests/**"
  - "tools/dev/seed-demo.php"
  - "tools/dev/lib-cleanup.php"
---

# Testing

## Which checks are safe

| Check | Touches the DB |
|---|---|
| `php -l`, `node tests/calculators/sme-calculators.test.js`, `php tests/site/csrf.test.php` | No |
| `node tests/calculators/tax-engine.test.js` | Reads tax rules |
| `tests/*/*-e2e.php` | **Creates and deletes rows**, and mail files |

Run end-to-end suites only against a disposable development database, never production or imported real data. Ask first if you are not sure which one is connected.

## Requirements of the end-to-end suites

- Demo data from `tools/dev/seed-demo.php`, which also writes to the database.
- `payment`, `consultations`, `scanner`, `security` and `web-security` start their own server on port 8090. Payment and consultations also use 8765. The ports must be free: `test_server_env()` stops the suite before it writes to the database if one is in use, and passes `DB_*` on so the suite's own server uses the same database. Ask the user to stop a server you did not start.
- The other suites expect Apache to serve `public/` at `http://localhost/`. Check that it answers first; many machines do not have it set up.
- `tests/run-all.ps1` finds PHP through `tools/dev/find-php.ps1` and runs every suite, including those that change the database.
- The `php -S` router ignores `.htaccess`. The `shop-e2e` check that `.php` files in uploads are blocked fails there and needs Apache.
- `lib-http.php` creates `storage/testing.flag`, which forces mail to files. If a run is killed, that file can remain and divert mail to files for up to 30 minutes; report it.
- Antivirus software may quarantine the harmless fake `evil.xlsx`.

## Writing tests

- PHP suites use `Client`, `check()` and `finish()` from `lib-http.php` (except `seo-login-e2e.php` and `csrf.test.php`, which have their own helpers) and clean up the users they create. Node tests use `assert`.
- Put a new suite in the folder for its area (`accounts`, `calculators`, `directory`, `payments`, `shop`, `site`) and add it to `tests/run-all.ps1`. Shared helpers and fake servers go in `tests/support/`. `app-router.php` stays in `tests/` because the development server command uses it.
- Work out expected tax figures by hand and put the figure in the test name, as `tax-engine.test.js` does.
- Report exactly what ran, what failed and what was not run.
