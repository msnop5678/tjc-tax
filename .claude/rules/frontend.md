---
paths:
  - "public/assets/**"
  - "src/views/**"
  - "public/tax-calculator.php"
---

# Frontend

- Files are served as written, so there is no transpiling. Match the file's style: mostly an IIFE with `'use strict'`, `var` and `function`.
- `site.js` loads with the shared layout (so not on the printable receipt and withholding certificate) and already handles confirmation (`data-confirm`), auto-submit (`data-autosubmit`), tabs and GET filters without a page load (`data-swap`, inside `.acc-main` or `[data-swap-root]`), printing, toggles, galleries, password reveal and `data-ajax` forms. Use those attributes before writing new JavaScript.
- Link assets with `asset('…')`, which adds the cache-busting version.
- Site styles are in `public/assets/css/`, one file per area: `base` (shared), `home`, `calculator`, `directory`, `shop`, `consultations`, `dashboard` (shared by account and admin), `account`, `admin`. Every page loads all of them through `stylesheets()` in `src/helpers.php`, in that order, so a later file overrides an earlier one: do not reorder. Put a style used by several areas in `base.css`.
- Printable documents use `src/views/print_doc_style.php`, and emails use inline styles. Use the variables in `:root` and existing classes (`.card`, `.field`, `.btn`, `.grid-2`). Shared classes affect many pages, so search for their uses before changing one.
- Many elements are hidden with the `hidden` attribute; a CSS `display` value can override it.
- Check layout changes at about 1280, 1030, 900, 600 and 390 px. Look for overflow and misaligned fields.

## Tax calculators

- `tax-engine.js` calculates and also runs in Node; `tax-ui.js` handles the page. Keep the DOM out of the engine.
- Personal brackets, expenses and deductions come from the database through `TaxRules`. Do not hard-code more of them. Two exceptions exist: the 0.5% method in `tax-engine.js`, and a copy of the personal bands (`taxPersonal`) in `sme-calculators.js` that must be updated when the brackets change.
- SME rates are in `sme-calculators.js`; the withholding options are in `src/views/sme_calculators.php`. A change to any rate or limit needs a source from the owner.
- Fields with `data-money` accept commas. The compare, withholding and break-even tools still use `type="number"`, which does not.
