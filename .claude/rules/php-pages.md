---
paths:
  - "public/**/*.php"
  - "src/**/*.php"
  - "tools/**/*.php"
---

# PHP code and pages

## Conventions

- `declare(strict_types=1);`, 4 spaces, typed parameters and return values.
- Services are `final class` with static methods, one class per file. Add a new class to `src/bootstrap.php`.
- Classes `PascalCase`, methods and variables `camelCase`, helper functions `snake_case`, page files `kebab-case.php`.
- Comments are mostly Thai and explain why.
- Config is `$GLOBALS['config']`. Add defaults to `config/config.php`, and secrets only to `config/local.php` or env vars.

Error results vary by class. Follow the class you are in:

- `Accountants`, `Shop`, `Providers`: `validate…()` returns `[$data, …, $errors]`.
- `Team` actions, `Providers::savePosition` and `deletePosition`, `Shop::refundOrder` and `adminModerate`: `?string`, where `null` means success and text is the Thai message. Exceptions: `Team::createUser` returns `[$error, $id]`, and `Team::viewAdminPassword` returns the password or `null`.
- `Consultations`: throws `InvalidArgumentException` with a Thai message that the page shows.

## Page order

1. `require` bootstrap.
2. Guard: `Auth::requireLogin()`, or `Auth::requireAdmin('perm', …)`. Permission names are in `Team::GROUPS`.
3. `if (is_post())`: call `verify_csrf()` first, then validate, call the service, `flash()`, `redirect()`.
4. Set `$pageTitle` and `$activeNav`, require `layout_top.php`, print HTML, require `layout_bottom.php`.

## Security

- Check ownership in the query (`WHERE id = ? AND user_id = ?`). A login check alone is not enough.
- `requireAdmin('a', 'b')` accepts any one of them. When actions on a page need different permissions, also call `Auth::requirePerm()` for each action.
- Escape every value with `e()`; put data into scripts with `json_for_script()`.
- Read input with `input()`. Pass user-supplied return paths through `safe_next()`; never give `redirect()` an external URL from user input.
- The CSP blocks inline handlers. An inline `<script>` needs `<?= nonce_attr() ?>`; prefer a file in `public/assets/js/`.
- Uploads go through `Uploads`. Sold files live in `storage/` and are served only by `download.php`, which checks entitlement.
- Never log passwords, codes, tokens, national IDs or bank accounts, and do not add new places that show them. A few permission-guarded admin pages, the owner's own documents and dev-mode codes already do.

## Responses

- `redirect()` already answers a `data-ajax` form with JSON (`ok`, `type`, `message`, `redirect`), so those pages need no separate endpoint. Admin POST forms submit this way by default.
- Other JSON uses `json_reply()`. There is no single API envelope: match the endpoint's existing keys and its caller.
- `Auth::requireAdmin()` also verifies CSRF and writes the audit log on POST. `admin/team.php`, `users.php` and `user.php` are excluded from automatic logging, so call `AdminLog::record()` there. A new action needs a Thai label in `AdminLog::LABELS`.
- Mail goes through `Notify` and `Mail::queue()` with a template in `src/emails/`.
