# Spec 06 — Sales

> **Prefix:** `SAL` · **Status:** Draft · **Related:** ADR-003 (invoice on `SaleCompleted`), specs PRC (prices), CUS (customers, CUS-12 cash sales), STK (stock), INV (invoices), PAY (payments), DEL (deliveries); tables `sales`, `sale_items`

A sale is built at the till as a **draft**, then **completed** in one step. Completing is the moment that matters: prices are frozen, stock goes down, and the invoice is created. A completed sale is never edited; mistakes are fixed with returns or by voiding the invoice.

**Terms**
- *Draft*: a sale being built; it changes nothing outside itself.
- *Complete*: the single step that makes the sale real.
- *Cash sale*: a collected sale with no customer, paid in full at the till (CUS-12).

---

## A. Building a draft

**SAL-01 — A sale starts as a draft with its own unique number.**
*Why:* `sales.sale_number` is unique (e.g. `S-000123`), from the business's `number_sequences`.
- Given a user starts a sale, then a draft is created with the next sale number and `sold_by_user_id` set to them.
- Given two tills start sales at the same moment, then they get different numbers.

**SAL-02 — Only sellable variants can be added, in whole positive quantities.**
*Why:* CAT-09; `CHECK (quantity > 0)`.
- Given an inactive or deleted variant, when it is added, then it is refused.
- Given a quantity of 0, -1 or 1.5, then it is refused.
- Given a variant already on the sale, when it is added again, then its quantity goes up (one line, not two).

**SAL-03 — A draft always shows the current price; totals are worked out by the server.**
*Why:* PRC-05; the browser's numbers can't be trusted.
- Given a draft line, when a promotion starts while the draft is open, then the draft shows the new price.
- Given a request that sends its own `unit_price` or `total`, then those values are ignored.
- Given lines, then `line_total = quantity × unit_price − manual_discount`, and the sale's subtotal, discount total, GST total and total are the sums (GST per PRC-11).

---

## B. Completing a sale

**SAL-04 — Completing is all or nothing.**
*Why:* ADR-003; a half-completed sale would leave stock and accounts out of step.
- Given a valid draft, when it is completed, then in one database transaction: the status becomes `completed`, `completed_at` is set, prices and names are frozen on each line (SAL-05), stock is reduced for tracked items (STK), and the invoice is created (INV).
- Given any of those steps fails, then nothing changes and the sale is still a draft.
- Given completion succeeds, then `SaleCompleted` is dispatched **after** the transaction commits, so the invoice email (a queued job) never runs for a sale that was rolled back.

**SAL-05 — Completed lines keep a snapshot of what was sold.**
*Why:* `sale_items` snapshot columns; products and prices change later (PRC-08, CAT-08).
- Given a completed sale, when the product is renamed, its price changes or it is deleted, then the sale still shows the original name, SKU, GST rate, original price, price charged, rule used and manual discount.

**SAL-06 — A sale can't be completed if there isn't enough stock.**
*Why:* STK-02 (stock never below 0); two tills can sell the last item at the same moment.
- Given a tracked variant with stock 1, when a sale of 2 is completed, then it is refused with "not enough stock for {product}" and nothing changes.
- Given stock 1 and two tills completing a sale of 1 at the same moment, then exactly one succeeds and the other is refused.
- Given a variant with `track_stock = false`, then no stock check is made.

**SAL-07 — Completing twice has the same effect as completing once.**
*Why:* double clicks and network retries happen; ADR-003 (unique `invoices.sale_id`).
- Given a completed sale, when "complete" is sent again, then the response is the same completed sale, and there is still exactly one invoice and one set of stock movements.

**SAL-08 — An empty draft can't be completed.**
- Given a draft with no lines, when it is completed, then it is refused.

**SAL-09 — Who the customer is depends on how the sale is fulfilled.**
*Why:* CUS-12, DEL spec.
- Given a collected sale with no customer, then it can be completed only if it is paid in full at the till (a cash sale; nobody to chase for the balance).
- Given a delivery sale, then a customer with a phone and a delivery address is required.
- Given a collected sale with a customer, then it can be completed unpaid or part paid; the invoice shows the balance owed (PAY).

---

## C. After completion

**SAL-10 — A completed sale is never edited or deleted.**
*Why:* it is a financial record; corrections go through returns (RET) or voiding the invoice (INV).
- Given a completed sale, when anyone tries to change a line, the customer or the totals, then it is refused.
- Given a completed sale, when anyone tries to delete it, then it is refused.

**SAL-11 — Only drafts can be cancelled, and a cancelled draft never affected anything.**
- Given a draft, when it is cancelled, then its status is `cancelled`, and stock, invoices and payments are untouched (they were never changed).
- Given a completed sale, when it is cancelled, then it is refused ("use a return or void the invoice").

---

## D. Who can do what

**SAL-12 — Building a draft needs `sales.create`; completing needs `sales.complete`; manual discounts need `sales.discount` (PRC-09).**
- Given a user without `sales.complete`, when they complete a sale, then it is refused (403).
- Given a Driver, when they start a sale, then it is refused (403).

**SAL-13 — Every sale records who sold it, and staff only change their own drafts.**
- Given a draft started by Sam, when Ana tries to change it, then it is refused, unless Ana has `sales.manage_all` (a Manager taking over a till).
- Given any completed sale, then `sold_by_user_id` shows who completed it, for reports.

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| SAL-01 | Draft with a unique number | Planned |
| SAL-02 | Sellable variants, whole positive quantities | Planned |
| SAL-03 | Current prices, server-side totals | Planned |
| SAL-04 | Completing is all or nothing | Planned |
| SAL-05 | Snapshots on completed lines | Planned |
| SAL-06 | Not enough stock refuses completion | Planned |
| SAL-07 | Completing twice = once | Planned |
| SAL-08 | Empty drafts can't complete | Planned |
| SAL-09 | Customer rules per fulfilment | Planned |
| SAL-10 | Completed sales never change | Planned |
| SAL-11 | Only drafts can be cancelled | Planned |
| SAL-12 | Permissions for create, complete, discount | Planned |
| SAL-13 | Sold-by recorded, own drafts only | Planned |

## Schema and permission changes this spec implies

- `sales.customer_id` becomes **nullable** (CUS-12 cash sales), with `CHECK (fulfilment <> 'delivery' OR customer_id IS NOT NULL)`.
- New permission `sales.manage_all` (SAL-13) for Admin and Manager.
- `sale_items`: unique `(sale_id, product_variant_id)` for drafts, so a variant appears once per sale (SAL-02).

## Open questions

- Should old drafts be cancelled automatically (e.g. after 24 hours), so abandoned tills don't pile up?
- Should sale numbers carry the business acronym (e.g. `ACME-S-000123`), or is `S-000123` enough since each business has its own database?
- Can a collected sale with a customer be completed **completely unpaid** (an account customer), or must something be paid at the till?
