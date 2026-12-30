---
name: ui-style
description: Use when adding, restyling or fixing any page, table, form, button, link, tab, filter or phone layout in this project, or when the user says the UI looks odd, old, ugly, unstyled, flickers, reloads or jumps ("UI แปลก", "ไม่สวย", "กระพริบ", "ไม่มี style", "a href เปล่า").
---

# UI style

The look and behaviour the project owner has approved. `public/admin/users.php` and `public/admin/products.php` are the reference pages: open one before designing a new page. `.claude/rules/frontend.md` still applies.

**Fix the kind, not the spot.** When the user points at one bad element, search every page for the same pattern, fix them all (in shared CSS or JS when possible), and report what was left and why. Fixing only the example is the complaint heard most often. Search the area the user named (back office, account or public pages); list matches outside it and offer to do them.

**Two page families.** Back office pages use the `adm-*` classes below. Account pages (`public/account/`) have their own equivalents: keep them, do not convert one to the other. `$admTitleIcon()` exists only where `admin_nav.php` is loaded, so calling it on a seller or customer page is a fatal error.

| | Back office | Account |
|---|---|---|
| Title | `.adm-head.is-title` | `.page-hero` |
| Tabs | `nav.adm-subtabs` | `nav.tabs` |
| Table box | `adm-table adm-cards table-wrap` | `card table-wrap adm-cards` |
| Empty | `.adm-empty` | `.card.empty` |

## Which element

| Content | Use |
|---|---|
| Name of a person, office or seller; email, phone, file or document; standalone "see more" | `<a class="pill-link">`; back = `is-back`, new tab = `is-out` |
| Main title of a table row | `<a class="title-link">` |
| Small action in a row (link or button) | `btn btn-sm btn-ghost`, or `btn-outline` for the main one, `btn-danger` to delete |
| Main action of a page or form | `btn btn-primary` |
| Status / role | `badge status-…` / `role-chip role-…` |
| Current tab | `class="active" aria-current="page"` |
| Form | `class="form-stack"` with `.field`; `site.js` turns file inputs into the Thai picker |
| Nothing to show | The empty box with one Thai sentence |
| Image | Whole image visible and filling its box; file type (e.g. CSV) when it is missing (`existing_images()`) |

Every link and button must look clickable. A bare `<a href>` is only for a link inside a sentence. Do not add `linklike` (some public pages still have it): use `btn btn-sm btn-ghost`. Icons are SVG, not the characters ← → ↗.

Colours come from `:root` in `base.css` (blue theme). Cream, gold and brown are the old theme; yellow stays only for stars and warnings.

**Colour follows meaning; do not make everything blue.** Red (`alert-error`, `status-rejected`, `btn-danger`, `set-danger-link`) = cannot be done, a problem, or delete/cancel. Yellow (`alert-warn`, `status-pending`) = waiting or the user must act. Green (`alert-success`, `status-approved`) = done or working. Blue (`alert-info`, `badge live`) = neutral information. Grey = ended or unused. `flash()` takes the same types.

## No flicker

Tabs, filters, search and paging change the content without a page load, and still work as plain links without JavaScript. `site.js` already does this:

- **Tabs or GET filter that reopen the same page:** put `data-swap` on the link, its container or the form. Back office and account pages work as they are (`.acc-main`); a public page needs `data-swap-root` around everything that changes. A public list (`accountants.php`, `shop.php`) uses the `.dir-search` / `.work-tabs` / `.result-bar` / `.dir-results` markup instead. In all, the target must be the same page, or Back breaks.
- **List with search:** form `#live-search`, tabs `.live-tabs`, count `.live-found`, results and `.pager` inside `#live-results`.
- **Links to another page** (left menu, names, titles) load normally; that is expected.
- **POST forms:** sent in the background automatically in `/admin/`; elsewhere add `data-ajax` when the page answers it (see `php-pages.md`). Add `data-confirm` for risky actions; on a select, `data-autosubmit` with `data-confirm-change`.
- **Show or hide a box:** toggle `hidden`; do not open it through a new URL.

Nothing may shift when a value changes, so no button that appears inside a row.

## Tables

- Every row keeps its bottom line, the last one too.
- Few columns: put secondary data (date, email) under the main value as `muted small`. Dates, prices and statuses stay on one line.
- In the back office on wide screens a table or empty box that ends the page reaches the bottom of the left menu (rule in `admin.css`); a new kind of table or empty box must be added there. Cards that each show one item (`.adm-review`, `.msg-card`) keep the height of their content: never stretch them.

## Phone (760px and below)

Shared card rules are in `base.css` (`.adm-cards`); the back office layout is the mobile block at the end of `admin.css`. The first column becomes the card title, so put the name there, not a date. Rows become cards: title on top, then label left and value right. Small buttons go right, the card's main button is full width, a destructive button stays apart on the left. Tabs scroll on one line. No row hover colour.

## Before saying it is done

1. Look at the page in a browser at 1280, 1030 and 390 px, with long names, many rows, one row and none. No sideways page scroll.
2. Click every changed control. Tabs, filters, search and paging must not reload the page, and Back must work.
3. Search the changed pages for bare links, `linklike` and hard-coded old colours.
4. If shared CSS or JS changed, check the other pages that use it.
5. Use a disposable database with fake data. Do not quote real people's details.

Reply in short Thai: cause, what changed, what was checked, what was not.
