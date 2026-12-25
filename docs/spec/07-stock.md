# Spec 07 — Stock

> **Prefix:** `STK` · **Status:** Draft · **Related:** specs CAT (variants, `track_stock`), SAL (SAL-04, SAL-06), RET (restocking returns); tables `product_variants` (`stock_quantity`, `low_stock_threshold`), `stock_movements`

Stock is counted **per variant** and stored twice: `product_variants.stock_quantity` is the fast current number, and `stock_movements` is the ledger that explains every change. Both are always updated together, in the same transaction. Nothing else ever changes stock.

**Terms**
- *Tracked*: a variant whose product has `track_stock = true`.
- *Movement*: one row in `stock_movements`, with a signed `quantity_change` and the `quantity_after`.

---

## A. The ledger

**STK-01 — Every change to stock is a movement, and the current stock always equals the sum of its movements.**
*Why:* the number answers "how many?", the ledger answers "why?".
- Given any action that changes stock (sale, return, receiving, adjustment), then exactly one movement per variant is written in the same transaction as the new `stock_quantity`.
- Given any variant, then `stock_quantity` equals the sum of its movements' `quantity_change`, and the latest movement's `quantity_after` equals `stock_quantity`.

**STK-02 — Stock never goes below 0.**
*Why:* `CHECK (stock_quantity >= 0)` and `CHECK (quantity_after >= 0)`; selling stock that isn't there is a real loss.
- Given a variant with stock 1, when a sale of 1 is completed, then stock is 0.
- Given a variant with stock 1, when a sale of 2 is completed, then the sale is refused with "not enough stock" and stock is still 1.
- Given an adjustment that would take stock below 0, then it is refused.

**STK-03 — Movements are never edited or deleted.**
*Why:* it is an audit trail; `stock_movements` has no `updated_at`.
- Given a wrong adjustment, when it is corrected, then a new opposite movement is added with a note; the original stays.
- Given any request to edit or delete a movement, then no such endpoint exists.

---

## B. What changes stock

**STK-04 — Completing a sale reduces stock for tracked items, safely under load.**
*Why:* SAL-04 and SAL-06; two tills can sell the last item at the same time.
- Given a sale of 2 of a tracked variant with stock 5, when it is completed, then stock is 3 and a `sale` movement of -2 links to the sale line.
- Given two tills completing sales for the last unit at the same moment, then the variant row is locked (`SELECT ... FOR UPDATE`), exactly one sale succeeds, and stock is 0, never -1.
- Given an untracked variant (a service), then no movement is written.

**STK-05 — Receiving stock adds to it and records where it came from.**
- Given 20 units received with reference "PO-881 from Supplier Ltd", then stock goes up by 20 and a `purchase` movement stores the reference in its note.
- Given a received quantity of 0 or less, then it is refused.

**STK-06 — Manual adjustments need a reason.**
*Why:* adjustments (damaged, lost, stolen, count correction) are where stock goes missing, so they must be explained.
- Given an adjustment of -2 with reason "damaged in storage", then it is saved with the user and the reason.
- Given an adjustment without a reason, then it is refused.

**STK-07 — A stocktake sets the counted quantity, and records only the difference.**
- Given stock 12 and a counted quantity of 10, when the count is saved, then an `adjustment` movement of -2 with note "Stocktake" is written and stock is 10.
- Given the counted quantity equals the current stock, then no movement is written.

**STK-08 — Opening stock for a new variant is a movement too.**
*Why:* CAT-11; a new variant starts at 0.
- Given a new variant, when opening stock of 15 is entered, then a `purchase` movement of +15 with note "Opening stock" is written.

**STK-09 — Returns put stock back only for items that can be sold again.**
*Why:* RET spec; `return_items.restock`.
- Given a returned item marked resellable, when the return is completed, then a `return` movement adds it back.
- Given a returned item that is damaged, then no movement is written (it is written off on the return).

**STK-14 — Goods that come back after an invoice is voided are restocked by hand.**
*Why:* decided: voiding never changes stock (INV-12), because the goods may never have left or may not be resellable.
- Given a voided invoice whose goods come back, when a user with `stock.manage` restocks them, then an `adjustment` movement is written with a note naming the invoice, e.g. "Returned after void INV-2026-000042".
- Given no adjustment is made, then stock stays as it was after the sale.

---

## C. Seeing stock

**STK-10 — Low stock is flagged using each variant's own threshold.**
- Given a variant with threshold 5 and stock 5, then it appears on the low-stock list.
- Given stock 6, then it doesn't. Given no threshold, then it never appears.
- Given an inactive or deleted variant, then it never appears.

**STK-11 — Each variant's stock history shows who changed it, when, why and what it became.**
- Given a variant, when its history is opened, then movements are listed newest first with type, change, quantity after, user, note and a link to the sale or return if there is one.

**STK-12 — A check command finds any variant whose stock doesn't match its ledger.**
*Why:* a safety net for bugs and manual database edits.
- Given every variant matches, then `stock:verify` reports "0 mismatches" for each active business.
- Given a variant's `stock_quantity` was changed directly in the database, then `stock:verify` reports that variant with both numbers, and changes nothing.

---

## D. Who can do what

**STK-13 — Seeing stock needs `products.view`; receiving, adjusting and stocktakes need `stock.manage`.**
- Given a Salesperson, when they view a product, then they see its stock; when they adjust it, then it is refused (403).
- Given a Manager with `stock.manage`, then they can receive, adjust and count.

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| STK-01 | Every change is a movement; stock = sum of ledger | Planned |
| STK-02 | Stock never below 0 | Planned |
| STK-03 | Movements never edited or deleted | Planned |
| STK-04 | Sales reduce stock safely under load | Planned |
| STK-05 | Receiving stock with a reference | Planned |
| STK-06 | Adjustments need a reason | Planned |
| STK-07 | Stocktake records only the difference | Planned |
| STK-08 | Opening stock is a movement | Planned |
| STK-09 | Returns restock only resellable items | Planned |
| STK-10 | Low stock per variant threshold | Planned |
| STK-11 | Stock history per variant | Planned |
| STK-12 | `stock:verify` finds mismatches | Planned |
| STK-13 | Permissions for view and manage | Planned |
| STK-14 | Manual restock after a void | Planned |

## Schema and permission changes this spec implies

- New permission `stock.manage` (Admin and Manager by default).
- `stock_movements.type`: `sale_cancelled` isn't needed (only drafts are cancelled, and drafts never touch stock, SAL-11). Keep it only if voiding an invoice should return stock (open question).
- `stock_movements.type`: remove `sale_cancelled`. Only drafts are cancelled (SAL-11), and voids are restocked by hand as `adjustment` (STK-14).

## Open questions

- Should **backorders** be allowed (selling more than is in stock, delivered later)? Today STK-02 says no.
- When an invoice is **voided**, does the stock come back automatically, or only through a return?
- Do you need **stock per location** (e.g. shop and warehouse) later? That would add a `location_id` to stock and movements.
