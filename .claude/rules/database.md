---
paths:
  - "database/**"
  - "src/**/*.php"
---

# Database

- Use `Database::pdo()` with prepared statements and `?` placeholders. Emulated prepares are off, rows are associative arrays, and errors throw.
- Cast an integer with `(int)` if it has to go into the SQL text. Table or column names may only come from fixed lists in the code.
- Naming: plural `snake_case` tables, `<thing>_id` keys, `_at` for times, `is_` for flags, `_satang` for money, and constraint prefixes `fk_`, `uq_`, `idx_`.
- Tables are InnoDB. Ids are mostly `BIGINT UNSIGNED`; small lookup tables use `INT UNSIGNED`, so match the referenced column. Most statuses are `ENUM`, where a new value needs a migration; `payments.status` and `payment_attempts.status` are `VARCHAR`.
- Work that reads and then writes shared state (orders, payouts, bookings) uses a transaction and `SELECT … FOR UPDATE`, and rolls back in `catch (Throwable)` if `inTransaction()`.
- The app never physically deletes users (only the dev cleanup script does): `AccountData::delete()` anonymises the row. It does delete the accountant profile, and foreign keys cascade from there. A new table with user data must be considered in both `AccountData::delete()` and `AccountData::export()`.

## Schema changes

A structure change goes in two places: a new `database/migrations/NNN_name.sql` and `database/schema.sql`. Reference data such as tax rules goes in a migration and `database/seed.sql`, or in a migration that `DEPLOY.md` section 3 runs on a new install (as 010 and 011 are). Use the `change-database` skill.

Set `COLLATE=utf8mb4_unicode_ci` on new tables. Existing databases may mix it with `utf8mb4_general_ci`, and joining text columns across the two fails with "Illegal mix of collations".
