---
paths:
  - "src/*Payments.php"
  - "src/Payouts.php"
  - "src/OmiseClient.php"
  - "src/Shop.php"
  - "src/Consultations.php"
  - "public/pay*.php"
  - "public/checkout.php"
  - "public/consultation-pay*.php"
  - "public/webhooks/**"
  - "public/admin/payouts.php"
---

# Money and payments

- Amounts are integer satang end to end. Convert only for display: `Shop::baht()` for prices (0 shows as "ฟรี"), `number_format($satang / 100, 2)` for accounting figures.
- Never trust the browser or the webhook body. The webhook takes only the charge id; the state comes from `OmiseClient::retrieveCharge()`.
- Before marking anything paid, check currency, amount, the id in `metadata`, and `paid`. A mismatch is recorded as failed and logged.
- The webhook, the return page and status polling can all report the same charge. Every path must be safe to repeat: lock the row, check its state, then write.
- Webhooks can be lost, and a charge can succeed after our request timed out. `Payments::reconcile()` (`tools/cron/sync-payments.php`, every 5 minutes) settles pending attempts and records successful charges we never saved.
- Money that arrives for something already paid or cancelled becomes a `duplicate` attempt for an admin to refund. Never drop it. Consultation duplicates appear only in the database and the error log, because no admin page lists them.
- The same file can also be paid for twice through two orders. `checkout.php` sends the buyer back to the unpaid order and `pay.php` refuses files they own; what still gets through is listed by `Shop::repeatPurchases()` for an admin to refund, and `Payouts` holds it.
- Order payments and consultation payments use separate tables. `Payments::syncCharge()` falls through to `ConsultationPayments` when it does not know the charge.
- `Payouts` covers shop sales only. `payout_items.order_item_id` is unique so that a sale is paid out once; keep it.
- Hold days and withholding tax are business and legal settings in `config/config.php`. Do not change them without the owner's decision.
- Card data never reaches this server: pages receive an Opn token (`tokn_…`).

Flows:

- Order: `checkout.php` → `Shop::createOrder` → `pay.php` → `Payments` → `Shop::markPaid` → entitlement → `download.php`.
- Consultation: `requested` → the accountant accepts → `payment_pending` → the customer pays → `confirmed` → `completed`. The accountant's allowed changes are in `Consultations::updateBooking`; only `ConsultationPayments` sets `confirmed` from a payment.

After a change run `tests/payments/payment-e2e.php`, and also `consultations-e2e.php` or `payout-e2e.php` when that area is touched. See the testing rule first.
