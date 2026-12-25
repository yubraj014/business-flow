# Spec 10 — Returns, credit notes and refunds

> **Prefix:** `RET` · **Status:** Draft · **Related:** specs SAL, STK-09, INV, PAY, CUS-12; tables `returns`, `return_items`, `credit_notes`, `refunds`, `sale_items` (`quantity_returned`), `company_profile` (`return_window_days`)

Three separate things happen when a customer brings something back:
1. A **return**: goods coming back (and maybe back into stock).
2. A **credit note**: the tax document that reduces what the invoice is worth (needed for GST in NZ).
3. A **refund**: money going back to the customer.

They are kept separate because each can happen without the others (e.g. a credit note on an unpaid invoice needs no refund).

---

## A. Starting a return

**RET-01 — A return is for lines of one completed sale, within the return window.**
*Why:* `company_profile.return_window_days` (default 30).
- Given a sale completed 10 days ago, when a return is requested, then it is created as `requested` with the next return number.
- Given a sale completed 40 days ago, then the return can only be requested with a reason, and must be approved (RET-03) even if the business normally approves automatically.
- Given a draft or cancelled sale, then it is refused.

**RET-02 — You can't return more than was sold, even with two returns at once.**
*Why:* `CHECK (quantity_returned <= quantity)`; the sale line is locked while it is checked.
- Given a line of 3 with 1 already returned, when 2 are returned, then it is allowed; when 3 are returned, then it is refused.
- Given two returns for the last unit of a line saved at the same moment, then exactly one succeeds.

**RET-03 — A return is approved or rejected by someone with `returns.approve`.**
- Given a `requested` return, when a user with `returns.approve` approves it, then it is `approved` with who approved it.
- Given it is rejected, then it is `rejected` with a reason, and nothing else changes.
- Given a user without `returns.approve`, when they approve, then it is refused (403).

---

## B. Completing a return

**RET-04 — Completing a return is all or nothing.**
- Given an approved return, when it is completed, then in one transaction: `sale_items.quantity_returned` goes up, resellable items go back into stock (STK-09), a credit note is issued, and `invoices.amount_credited` goes up.
- Given any step fails, then nothing changes and the return stays `approved`.

**RET-05 — Only resellable items go back into stock.**
- Given an item marked `resellable`, then it is restocked by default.
- Given an item marked `damaged`, then it is never restocked, and appears on the return as a write-off.

**RET-06 — The amount credited is what the customer actually paid for those items.**
*Why:* promotions, manual discounts and whole-sale discounts all changed the price charged (PRC-05, PRC-09).
- Given a line sold at $29.00 each with a manual 10% discount, when 1 is returned, then $26.10 is credited, with its GST worked out the same way as on the invoice (PRC-11).
- Given a whole-sale discount shared across lines, then each returned item's share of that discount is taken off too.

---

## C. Credit notes

**RET-07 — Every completed return gets exactly one credit note, linked to the original invoice.**
*Why:* `credit_notes.return_id` is unique.
- Given a completed return, then one credit note is issued with a gap-free number, the original invoice number, the reason, the items, and the GST amount.
- Given completion is retried, then there is still one credit note.

**RET-08 — A credit note without a return is allowed for price corrections, by `invoices.manage`.**
- Given an overcharge of $5.00, when a user with `invoices.manage` issues a credit note with a reason, then the invoice's balance goes down by $5.00, and no stock changes.

**RET-09 — Credits can never add up to more than the invoice total.**
- Given an invoice of $50.00 with $40.00 already credited, when a credit note for $20.00 is issued, then it is refused.

**RET-10 — Credit notes meet NZ requirements and are never edited.**
- Given a credit note, then it shows the words "Credit note", the business name and GST number, the date, the original invoice number, the reason, and the GST amount.
- Given an issued credit note, when anyone tries to change or delete it, then it is refused.

---

## D. Refunds

**RET-11 — A refund needs `refunds.issue`, always has a credit note behind it, and never goes above what was paid.**
- Given a $26.10 credit note on a paid invoice, when $26.10 is refunded in cash, then the refund is recorded with method, user and time.
- Given refunds on a credit note already add up to its total, then another refund is refused.
- Given an invoice that was never paid, then the credit note just lowers the balance owed, and a refund is refused (there's no money to give back).

**RET-12 — A refund to a card or EFTPOS records the reference, and links to the original payment when known.**
- Given a refund to the card the customer paid with, then the refund stores the terminal reference and the original `payment_id`.

---

## E. Cash sales and history

**RET-13 — Returns from cash sales need the invoice number as proof.**
*Why:* CUS-12; there's no customer record to look up.
- Given a cash sale, when its invoice number is entered, then a return can be started without a customer.
- Given no invoice number, then the return can't be started (there's nothing to check the price or the window against).

**RET-14 — Returns, credit notes and refunds are never deleted, and keep who did what.**
- Given any return, credit note or refund, then who requested, approved, completed, issued and refunded is recorded, and none of them can be deleted.

---

## F. Who can do what

**RET-15 — Starting a return needs `returns.create`; approving needs `returns.approve`; refunds need `refunds.issue`.**
*Why:* default role matrix: Salesperson can start returns, Manager approves, Accountant issues refunds.
- Given a Salesperson, when they start a return, then it works; when they approve it or issue a refund, then it is refused (403).

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| RET-01 | Lines of one completed sale, within the window | Planned |
| RET-02 | Never more than sold, safe under load | Planned |
| RET-03 | Approve or reject with returns.approve | Planned |
| RET-04 | Completing is all or nothing | Planned |
| RET-05 | Only resellable items restocked | Planned |
| RET-06 | Credit what was actually paid | Planned |
| RET-07 | One credit note per return | Planned |
| RET-08 | Credit notes for price corrections | Planned |
| RET-09 | Credits never above the invoice total | Planned |
| RET-10 | NZ credit note content, never edited | Planned |
| RET-11 | Refunds need permission, never above paid | Planned |
| RET-12 | Card refunds keep the reference | Planned |
| RET-13 | Cash sale returns need the invoice number | Planned |
| RET-14 | Never deleted, who did what kept | Planned |
| RET-15 | Permissions for create, approve, refund | Planned |

## Schema changes this spec implies

- `returns.customer_id` becomes **nullable** (cash sales, RET-13); `returns.rejection_reason`, `returns.outside_window_reason`.
- `refunds.method`: remove `store_credit` until customer credit is decided (payments open question).

## Open questions

