---
name: review-changes
description: Use when reviewing PHP, SQL, JavaScript or CSS changes in this repository, before a commit, or when the user asks to check code, find mistakes or review a diff.
---

# Review changes

Read-only. Report findings; do not fix them unless the user approves.

## Procedure

1. Get the diff: `git diff -- <paths>`, and read untracked files in full. For a branch use `git diff origin/main...HEAD`.
2. Read the whole function around each change and search for its callers. For a view or CSS class, search for every page that uses it.
3. Read the rule for each area touched: `php-pages`, `database`, `payments`, `frontend` or `testing` in `.claude/rules/`.
4. Try to break the change:
   - **Access:** open it signed out, as another user, and as staff without the permission. Change the id in the URL.
   - **Input:** empty, very long, an array instead of text, Thai text, negative or comma-formatted numbers.
   - **Repeat:** submit twice, or have two requests at the same moment.
   - **Money:** follow the amount from form to database to payment.
   - **Data:** does the migration match `schema.sql`? What happens to existing rows, account deletion and export?
   - **Leaks:** secrets, personal data, debug output, or files that do not belong.
5. Run the checks that match: `php -l` on each PHP file, the Node tests for calculator changes, and end-to-end suites only as the testing rule allows.
6. For each suspected problem, trace the code until you can describe the input that causes it. Label it "unconfirmed" if you cannot.

## Report

```
Reviewed: <files>
Findings:
  1. [high|medium|low] <file>:<line> - what goes wrong, and when
     Suggested fix: <one line>
Checks: <command> - <result>
Not checked: <what and why>
```

Order by severity. **High** means data loss, a money error, or access to something private. Mark problems that existed before the change. If there are none, write "Findings: none".
