---
name: investigate-bug
description: Use when a page in this project shows an error, a blank page, 404 or 500, a wrong tax figure, a broken layout, a stuck payment or missing mail, or when something works on one machine and not another.
---

# Investigate a bug

Find the cause before proposing a change. Investigation is read-only: do not edit code or data until the user approves the fix.

## 1. Reproduce

Get the URL, the account type, the steps, and what was expected. Check that the server responds:

```powershell
curl.exe -s -o NUL -w "%{http_code}" http://127.0.0.1:8090/
```

## 2. Check common causes here

| Symptom | Look at |
|---|---|
| 404 on every page | An old `/acct_market/` URL (the site is at `/`), or a `base_url` in `config/local.php` that does not match |
| "Unknown database" | `db.name` in `config/local.php`; ask the user to check it, since the file holds secrets |
| Missing table or column | A migration that has not been run |
| "Illegal mix of collations" | Tables with different collations |
| Works on Apache but not on 8090, or the reverse | `.htaccess` is ignored on 8090 |
| Button or script does nothing | Browser console for a CSP error; `storage/logs/csp-*.log` |
| "แบบฟอร์มหมดอายุ" (403) | Missing `csrf_field()`, or an expired session |
| Form replies without changing the page | The `data-ajax` flow in `site.js` |
| No mail | Driver `log` writes to `storage/mail/`; then the `email_outbox` table and a `storage/testing.flag` less than 30 minutes old |
| Order or booking stays pending | `payment_attempts` or `consultation_payment_attempts`, then `payment_events` |
| Consultation time "taken" after a cancellation | `Consultations::availableAt()` and `uq_consult_booking_slot` both count cancelled bookings |
| Product has no image or download | The file is missing from `storage/products/` or `public/uploads/products/` |
| Wrong tax | The active year's rules in the DB, then `tax-engine.js` |
| Old CSS or JS | Hard refresh, and check that the page uses `asset()` |

With `debug` on (the default) errors appear on the page. Otherwise see the PHP error log and `storage/logs/`.

## 3. Trace

Follow the request: form or script → page → service → SQL → response. Find the first point where the value is wrong. Use `SELECT` only, and do not copy personal data into the reply.

Test one explanation at a time, and look for evidence that would disprove it. `git log -p -- <file>` shows whether a recent change caused it.

## 4. Report, then wait

```
Problem:   <what the user sees>
Cause:     <file>:<line> - <why>
Evidence:  <what proves it>
Affects:   <other pages or data using the same code>
Fix:       <smallest change to the shared cause>
Not sure:  <anything unconfirmed>
```

After approval, fix the cause once in the shared code, add a test when logic changed, and repeat the original steps to show the result.
