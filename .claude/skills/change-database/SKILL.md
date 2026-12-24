---
name: change-database
description: Use when adding or changing a table, column, index, status value or reference data in this project, writing a migration, or when a query fails because a table or column is missing.
---

# Change the database

## Before you start

- Confirm that the user asked for a schema change. A code-only solution is better when it is enough.
- Running a migration changes real data. Writing the files and running them are two separate approvals.

## Procedure

1. Read the table in `database/schema.sql` and search `src/`, `public/`, `tools/` and `tests/` for its uses. `schema.sql` also has `ALTER` statements further down, so search the whole file.
2. Find the next number with `ls database/migrations`. Name the file `NNN_short_name.sql` and start it with a short comment.
3. Write a migration that is safe for existing rows and, where possible, safe to run twice (`IF NOT EXISTS`). For an `ENUM`, list every existing value plus the new one. Never edit a migration that has been released.
4. Make the same structure change in `database/schema.sql`, so that a new install matches an upgraded one. Reference data goes in `database/seed.sql` instead, or in a migration listed in `DEPLOY.md` section 3.
5. Update what depends on it: services, `AccountData::delete()` and `export()` for user data, `database/seed.sql`, `tools/dev/seed-demo.php`, tests, and the table count and migration range in `DEPLOY.md` section 3.
6. Show the SQL, its effect on existing rows and how to undo it. Ask before running it.
7. After approval, back up first. Find PHP as `CLAUDE.md` describes, then run:

   ```powershell
   & $php tools/cron/backup.php
   ```

   It uses the `mysqldump` that comes with XAMPP, or the one on PATH. Continue only if it reports a database file. MariaDB commits `ALTER` and `CREATE` immediately, so a transaction cannot undo them.
8. Run the migration on the development database with `mysql.exe --default-character-set=utf8mb4`, which keeps Thai text intact. Ask the user for the connection details or to run it themselves; do not read them from `config/local.php`. Then compare the result with `SHOW CREATE TABLE`.

To prove that both routes agree, ask to create two temporary databases: one from the new `schema.sql`, one from the old `schema.sql` plus the migration. Compare their `SHOW CREATE TABLE` output, then drop only those two.

## Stop and ask

- The change drops or narrows a column, deletes rows, or adds a unique key to a table that may hold duplicates.
- You cannot tell whether the connected database is disposable.

## Result

Report the files changed, whether the migration ran and where, the backup location, the checks and their output, and what production still needs.
