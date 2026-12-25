# Spec 11 — Deliveries

> **Prefix:** `DEL` · **Status:** Draft · **Related:** specs SAL-04/SAL-09 (delivery sales), ACC-02 (drivers by job title), CUS-13 (what drivers see), RET (damaged in delivery); tables `deliveries`, `delivery_items`, `delivery_events`

A sale marked for delivery creates a **delivery**: a trip of goods to a customer. It is assigned to a driver, moves through clear statuses, and every change is kept as history. Drivers only ever see their own deliveries.

**Terms**
- *Driver*: an active staff member whose job title has `is_driver = true` (ACC-02). A driver may have no login; then staff update the delivery for them.
- *Run*: a driver's deliveries for one day.

---

## A. Creating deliveries

**DEL-01 — Completing a delivery sale creates a pending delivery for all its lines.**
*Why:* SAL-04; it happens in the same transaction.
- Given a delivery sale, when it is completed, then one `pending` delivery is created with the next delivery number and every sale line in full.
- Given the sale fails to complete, then no delivery exists.

**DEL-02 — A delivery keeps its own copy of the address and contact.**
*Why:* snapshot columns; the customer may move later.
- Given a delivery, when the customer's address changes, then the delivery still goes to the address it was created with.
- Given a delivery not yet out for delivery, when a user with `deliveries.assign` corrects its address or instructions, then it is allowed and recorded as an event.

**DEL-03 — Items can be split over several deliveries, but never more than was sold.**
*Why:* partial deliveries; checked under a lock on the sale line.
- Given a line of 5, when 3 go on delivery A and 2 on delivery B, then it is allowed.
- Given 5 already on deliveries, when 1 more is added, then it is refused.
- Given 1 of the 5 was returned before delivery, then only 4 can be delivered.

---

## B. Assigning and scheduling

**DEL-04 — Deliveries are assigned only to drivers, by `deliveries.assign`.**
- Given an active staff member whose job title is a driver title, when a delivery is assigned to them, then it is allowed.
- Given a staff member who isn't a driver, is inactive or is deleted, then it is refused.
- Given a user without `deliveries.assign`, then assigning is refused (403).

**DEL-05 — A scheduled delivery has a date that isn't in the past.**
- Given today or a later date (business time) and an optional time window like "9am–12pm", then it becomes `scheduled`.
- Given yesterday's date, then it is refused.

**DEL-06 — A driver's run lists their deliveries for the day in order.**
- Given a driver and a date, then the run lists that driver's scheduled and out-for-delivery deliveries for that date, ordered by time window, with the address, contact, instructions and items.

---

## C. Status

**DEL-07 — Status only moves along allowed steps.**
*Why:* a clear life cycle stops impossible states (e.g. delivered, then cancelled).

| From | Allowed next |
|---|---|
| pending | scheduled, cancelled |
| scheduled | out_for_delivery, scheduled (new date), cancelled |
| out_for_delivery | delivered, failed |
| failed | scheduled (try again), cancelled |
| delivered | none (final) |
| cancelled | none (final) |

- Given a `delivered` delivery, when anyone changes its status, then it is refused.
- Given a `pending` delivery, when it is marked delivered, then it is refused (it must be scheduled and sent out first).

**DEL-08 — Every status change is recorded and never edited.**
- Given any status change, then a `delivery_events` row stores the new status, who changed it, when, and an optional note.
- Given any request to edit or delete an event, then no such endpoint exists.

**DEL-09 — Delivered needs proof; failed needs a reason.**
- Given a delivery is marked delivered, then `delivered_at` is set, and a recipient name or a proof photo is required.
- Given a delivery is marked failed, then a note is required (e.g. "nobody home").

**DEL-10 — Cancelling a delivery needs a reason, and never changes stock or money by itself.**
*Why:* the sale is already completed; stock and invoices change only through returns (RET) or voids (INV, STK-14).
- Given a cancelled delivery, then stock, the invoice and payments are unchanged.
- Given the customer wants their money back, then a return is started for the undelivered items.

**DEL-11 — Goods damaged on the way are handled as a return.**
- Given items arrive damaged, then a return with reason `damaged_in_delivery` is started for them (RET), and they are not restocked unless resellable.

---

## D. Proof photos

**DEL-12 — Proof photos are stored in the business's own folder.**
*Why:* TEN-19, same rules as product images (CAT-12, CAT-13).
- Given business acme, when a proof photo is uploaded for delivery 210, then it is stored under `acme/deliveries/210/` with a random file name.
- Given a file that isn't a JPEG, PNG or WebP, or is over 5 MB, then it is refused.

---

## E. Who can do what

**DEL-13 — Drivers only see and update their own deliveries, with only the details needed to deliver.**
*Why:* CUS-13.
- Given a Driver, when they list deliveries, then only deliveries assigned to them are returned.
- Given a Driver, when they open someone else's delivery or try to change it, then it is refused (403 or 404).
- Given their own delivery, then they see the contact name, phone, address, instructions and items, and never the customer's email, notes, prices or purchase history.

**DEL-14 — Viewing all deliveries needs `deliveries.view`; assigning and scheduling need `deliveries.assign`; changing status needs `deliveries.update`.**
- Given a Manager, then they can view all, assign, schedule and update.
- Given a Salesperson, when they assign a delivery, then it is refused (403).

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| DEL-01 | Delivery sale creates a pending delivery | Planned |
| DEL-02 | Address and contact snapshot | Planned |
| DEL-03 | Split deliveries, never more than sold | Planned |
| DEL-04 | Assign only to drivers, with permission | Planned |
| DEL-05 | Scheduled date not in the past | Planned |
| DEL-06 | Driver's run for the day | Planned |
| DEL-07 | Allowed status steps only | Planned |
| DEL-08 | Every status change recorded | Planned |
| DEL-09 | Proof for delivered, reason for failed | Planned |
| DEL-10 | Cancelling needs a reason, changes no money or stock | Planned |
| DEL-11 | Damaged in delivery becomes a return | Planned |
| DEL-12 | Proof photos in the business's folder | Planned |
| DEL-13 | Drivers see only their own deliveries | Planned |
| DEL-14 | Permissions for view, assign, update | Planned |

## Schema and permission changes this spec implies

- `deliveries.cancellation_reason`.
- "Own deliveries only" (DEL-13) is a policy check on `driver_staff_id = the user's staff_id`, not a separate permission. The Driver role keeps `deliveries.view` and `deliveries.update`, limited to its own deliveries by the policy.

## Open questions
