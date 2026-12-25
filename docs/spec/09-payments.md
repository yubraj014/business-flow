# Spec 09 — Payments

> **Prefix:** `PAY` · **Status:** Draft · **Related:** specs INV (balance, status, void), SAL-09 (cash sales paid in full), RET (refunds); tables `payments`, `invoices`

A payment is money received against **one invoice**. An invoice can be paid in several parts and by several methods (some cash, the rest EFTPOS). Payments are never edited or deleted; a mistake is reversed with a recorded reason. Money going back to a customer is a refund (RET), not a payment.

**Terms**
- *Balance owed*: `total − amount_paid − amount_credited` (INV).
- *Tendered*: the cash the customer hands over; *change*: tendered minus amount due.

---

## A. Recording payments

**PAY-01 — A payment is a positive amount, never more than the balance owed.**
*Why:* `CHECK (amount > 0)`; overpayments would need customer credit, which isn't in the MVP.
- Given a balance of $50.00, when $20.00 is recorded, then the balance is $30.00 and the invoice is `partially_paid`.
- Given a balance of $30.00, when $40.00 is recorded, then it is refused (for cash, use tendered and change, PAY-03).
- Given $0 or a negative amount, then it is refused.

**PAY-02 — Each payment has a method, and bank transfers have a reference.**
*Why:* `method IN ('cash','eftpos','card','bank_transfer','other')`.
- Given a bank transfer without a reference, then it is refused.
- Given "other", then a note is required.

**PAY-03 — Cash payments record what was tendered and the change given.**
- Given $16.90 due and $20.00 tendered in cash, then a payment of $16.90 is recorded with tendered $20.00 and change $3.10.
- Given tendered less than the amount, then the payment is the tendered amount (a part payment).

**PAY-04 — Cash is rounded to 10 cents, card and EFTPOS are not.**
*Why:* NZ has no 1c, 2c or 5c coins (Swedish rounding).
- Given $16.94 due paid in cash, then $16.90 settles it, and a rounding of -$0.04 is recorded on the payment.
- Given $16.96 due paid in cash, then $17.00 settles it (rounding +$0.04).
- Given $16.94 paid by EFTPOS, then exactly $16.94 is charged.
- Given cash rounding, then the invoice total never changes; the rounding is stored on the payment and counted in reports.

**PAY-05 — Recording a payment updates the invoice in the same transaction, safely under load.**
- Given a payment, then `invoices.amount_paid` and the status (INV-07) change in the same transaction.
- Given two payments for the last $10.00 recorded at the same moment, then the invoice row is locked, one succeeds and the other is refused (no overpayment).
- Given a voided invoice, then no payment can be recorded.

**PAY-06 — A cash sale is paid at completion, in the same step.**
*Why:* SAL-09; a sale with no customer must be paid in full.
- Given a cash sale with payments covering the total, when it is completed, then the sale, invoice and payments are saved together and the invoice is `paid`.
- Given the payments don't cover the total, then completion is refused and nothing is saved.

**PAY-07 — A payment can't be dated in the future.**
- Given a bank transfer that arrived yesterday, when it is recorded today with yesterday's date, then it is allowed.
- Given a date in the future (business time), then it is refused.

---

## B. Mistakes

**PAY-08 — Payments are never edited or deleted; a wrong payment is reversed with a reason.**
*Why:* the money trail must be complete.
- Given a payment recorded against the wrong invoice, when a user with `payments.reverse` reverses it with a reason, then it is marked reversed (who, when, why), no longer counts towards `amount_paid`, and the invoice status is worked out again.
- Given a reversed payment, then it can't be reversed again.
- Given money that actually went back to the customer, then that is a refund (RET), not a reversal.

---

## C. End of day

**PAY-09 — Daily takings show the totals per method, per staff member.**
- Given a day's payments, when the takings report is opened for that day (business time), then it shows totals for cash, EFTPOS, card, bank transfer and other, the cash rounding total, and the same broken down by the staff member who received them.
- Given reversed payments, then they are excluded and listed separately.

---

## D. Who can do what

**PAY-10 — Recording needs `payments.record`; reversing needs `payments.reverse`; every payment records who received it.**
- Given a Salesperson completing a cash sale, then the payment is recorded with them as `received_by_user_id` (completing a cash sale implies recording its payment).
- Given a Salesperson recording a payment on an older invoice, then it is refused unless they have `payments.record`.
- Given an Accountant, then they can record and reverse payments.

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| PAY-01 | Positive, never above the balance | Planned |
| PAY-02 | Method, with reference for bank transfers | Planned |
| PAY-03 | Cash tendered and change | Planned |
| PAY-04 | Cash rounded to 10 cents only | Planned |
| PAY-05 | Invoice updated together, safely under load | Planned |
| PAY-06 | Cash sale paid at completion | Planned |
| PAY-07 | No future-dated payments | Planned |
| PAY-08 | Reverse with a reason, never edit | Planned |
| PAY-09 | Daily takings per method and staff | Planned |
| PAY-10 | Permissions for record and reverse | Planned |

## Schema and permission changes this spec implies

- `payments`: add `tendered` and `change_given` (cash), `rounding` (numeric, can be negative), `reversed_at`, `reversed_by_user_id`, `reversal_reason`.
- New permission `payments.reverse` (Admin and Accountant by default).

## Open questions

- Cash rounding of exactly 5 cents: round **down** (common in NZ shops) or **up**?
- Should overpayments ever be kept as **customer credit** for a later purchase?
- Do you want a **cash-up** at the end of the day (count the drawer, compare with expected cash, record the difference)?
- Card **surcharges** (e.g. +1.5% for credit cards): needed, or never?
