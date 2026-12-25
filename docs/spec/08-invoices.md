# Spec 08 — Invoices

> **Prefix:** `INV` · **Status:** Draft · **Related:** ADR-003 (invoice on `SaleCompleted`, queued email, unique `sale_id`, manual path), specs SAL, PAY, RET, CUS-12; tables `invoices`, `invoice_items`, `number_sequences`, `company_profile`

An invoice is a **legal record** of a sale. It is created automatically when a sale is completed, numbered without gaps, and never edited afterwards. Payments reduce what is owed (PAY), credit notes reduce it after returns (RET), and a mistake is fixed by voiding, never by changing.

**Terms**
- *Balance owed*: `total − amount_paid − amount_credited`.
- *Cash sale invoice*: an invoice for a sale with no customer (CUS-12).

---

## A. Creating invoices

**INV-01 — Completing a sale creates exactly one invoice for it.**
*Why:* ADR-003; `invoices.sale_id` is unique.
- Given a sale is completed, then one invoice is created in the same transaction, with the sale's lines and totals.
- Given completion is retried (SAL-07), then there is still only one invoice.
- Given the invoice can't be created, then the sale is not completed either (SAL-04).

**INV-02 — Invoice numbers are per year, gap-free and never reused.**
*Why:* decided: numbers like `INV-2026-000042`; tax records must account for every number; the `number_sequences` row is locked with `SELECT ... FOR UPDATE`.
- Given the last invoice of 2026 is `INV-2026-000041`, then the next is `INV-2026-000042`, even when two tills complete sales at the same moment.
- Given the first invoice issued on or after 1 January 2027 (business time), then it is `INV-2027-000001`.
- Given a sale completion fails after a number was taken, then the number is not used up (the whole transaction rolls back).
- Given an invoice is voided, then its number stays on it and is never given to another invoice.

**INV-03 — An invoice keeps a snapshot of everything printed on it.**
*Why:* company details, customer details, products and prices all change later.
- Given an issued invoice, when the business changes its address or GST number, the customer changes their phone, or a product is renamed, then the invoice still shows what was true when it was issued.
- Given a cash sale invoice, then it shows "Cash sale" instead of customer details.

**INV-04 — Invoices meet NZ tax invoice rules.**
*Why:* IRD "taxable supply information" rules (from 1 April 2023). Check with IRD or an accountant before going live.
- Given a GST-registered business, then every invoice shows the words "Tax invoice", the business's legal or trading name, GST number, issue date, a description of each item, the total and the GST amount (or that the total includes GST).
- Given a sale over $1,000 including GST, then the invoice also shows the buyer's name and one identifier (address, phone, email or NZBN), so a cash sale over $1,000 needs a customer.
- Given a business that isn't GST-registered, then the invoice says "Invoice" and shows no GST.

**INV-05 — The due date follows the business's terms.**
- Given `company_profile.invoice_due_days = 0` (walk-in), then the due date is the issue date.
- Given 20 days, then the due date is 20 days after the issue date (in business time).

**INV-06 — A manual invoice can be created without a sale.**
*Why:* ADR-003 keeps a manual path (services, account customers).
- Given a user with `invoices.manage`, when they create an invoice with free-text lines for a customer, then it is issued with the next number and no stock changes.
- Given a manual invoice, then it follows every other rule here (snapshot, numbering, never edited).

---

## B. Status and balance

**INV-07 — Status always follows the money.**
- Given balance owed equals the total, then the status is `issued`.
- Given some has been paid or credited, then `partially_paid`. Given the balance is 0, then `paid`.
- Given a request that sets the status directly, then it is refused (status is only ever worked out).

**INV-08 — Unpaid invoices past their due date are overdue.**
- Given an invoice with a balance owed and a due date before today (business time), then it appears on the overdue list and the dashboard.
- Given it is paid, then it no longer appears.

---

## C. Emailing and PDFs

**INV-09 — Invoices are emailed by a queued job, after the sale is committed.**
*Why:* ADR-003; the customer doesn't wait at the till, and failed sends can be retried.
- Given a completed sale with a customer email, then a send job is queued after the transaction commits, and `email_status` becomes `queued`, then `sent` (with `emailed_at`), or `failed` after the retries run out.
- Given a cash sale or a customer without an email, then nothing is queued and the invoice can be printed instead.
- Given a user with `invoices.manage`, when they resend an invoice, then a new send job is queued.

**INV-10 — The PDF always matches the invoice record.**
- Given an invoice, when its PDF is downloaded or attached to an email, then it shows exactly the snapshot data and totals, with the business's logo from its own folder.

---

## D. Corrections

**INV-11 — An issued invoice is never edited or deleted.**
- Given any issued invoice, when anyone tries to change a line, total, customer or date, then it is refused.
- Corrections are made with a credit note (RET) or by voiding (INV-12).

**INV-12 — Voiding needs `invoices.void` and a reason, and only works when nothing has been paid.**
- Given an unpaid invoice, when a user with `invoices.void` voids it with a reason, then its status is `void`, with who, when and why recorded, and its balance no longer counts as owed.
- Given an invoice with payments, then voiding is refused until the payments are refunded (PAY/RET).
- Given a voided invoice, then its PDF is clearly marked "VOID".
- Given a voided invoice, then stock is **not** returned automatically. If the goods physically come back, a user with `stock.manage` records a stock adjustment whose note names the invoice (STK-14).

---

## E. Who can do what

**INV-13 — Viewing needs `invoices.view`; manual invoices and resending need `invoices.manage`; voiding needs `invoices.void`.**
- Given a Salesperson, when they view an invoice, then it works; when they void one, then it is refused (403).
- Given an Accountant, then they can view, create manual invoices and void.

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| INV-01 | One invoice per completed sale | Planned |
| INV-02 | Gap-free numbers, never reused | Planned |
| INV-03 | Snapshot of everything printed | Planned |
| INV-04 | NZ tax invoice content | Planned |
| INV-05 | Due date from business terms | Planned |
| INV-06 | Manual invoices without a sale | Planned |
| INV-07 | Status follows the money | Planned |
| INV-08 | Overdue invoices flagged | Planned |
| INV-09 | Queued email after commit | Planned |
| INV-10 | PDF matches the record | Planned |
| INV-11 | Issued invoices never change | Planned |
| INV-12 | Void with permission and reason, unpaid only | Planned |
| INV-13 | Permissions for view, manage, void | Planned |

## Schema changes this spec implies

- `invoices.customer_id` becomes **nullable** (cash sales, CUS-12).
- Snapshot of the business on each invoice: `business_name`, `business_gst_number`, `business_address`.
- `invoices.voided_at`, `voided_by_user_id`, `void_reason`.
- `number_sequences` gets a `year` column, with primary key `(name, year)`, so each year starts again at 1 (INV-02). Other documents (sales, credit notes, returns, deliveries) keep one continuous sequence unless decided otherwise.

## Decided

- **Voiding and stock:** voiding never changes stock; goods that come back are restocked manually (INV-12, STK-14).
- **Numbering:** per year, `INV-YYYY-000001` (INV-02).
- **Payment reminder emails:** not wanted; the overdue list is enough (INV-08).

## Open questions

- None for now.
