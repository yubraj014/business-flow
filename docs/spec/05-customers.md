# Spec 05 — Customers

> **Prefix:** `CUS` · **Status:** Draft · **Related:** ADR-001 (customers live in the business's own database), tables `customers`, `sales`, `invoices`

Customers are mostly **walk-ins**. At the till, staff ask for a phone number or email, look the customer up, and only create a new customer if nobody matches. Phone and email are how a customer is found again, so they must be clean and unique.

**Terms**
- *Lookup*: the till's search by phone or email before a sale.
- *Normalised phone*: stored in E.164 format, e.g. `+64211234567`.

---

## A. Identifying a customer

**CUS-01 — A customer has a name and at least a phone number or an email.**
*Why:* `CHECK (email IS NOT NULL OR phone IS NOT NULL)`; without either, they can't be found again.
- Given a name only, when a customer is saved, then it is refused.
- Given a name and a phone, or a name and an email, then it is allowed.

**CUS-02 — Phone numbers are stored in one standard format, with New Zealand as the default country.**
*Why:* `021 123 4567`, `0211234567` and `+64 21 123 4567` are the same person.
- Given `021 123 4567`, when saved, then it is stored as `+64211234567`.
- Given `+61 412 345 678` (Australia), then it is stored as `+61412345678`.
- Given `12345` or letters, then it is refused as not a valid phone number.

**CUS-03 — Phone numbers and emails are unique among current customers; emails ignore case.**
*Why:* partial unique indexes where `deleted_at IS NULL`; `email` is `citext`.
- Given a customer with `+64211234567`, when another customer is saved with `021 123 4567`, then it is refused ("a customer with this phone already exists"), and the response points to the existing customer.
- Given `Sam@Mail.com` exists, when `sam@mail.com` is saved for another customer, then it is refused.
- Given the first customer was deleted, then the phone or email can be used again.

---

## B. Finding customers at the till

**CUS-04 — Lookup finds a customer by phone in any format, or by email in any case.**
- Given a customer with `+64211234567`, when the till looks up `0211234567`, then that customer is returned.
- Given `sam@mail.com`, when the till looks up ` SAM@mail.com `, then that customer is returned.
- Given no match, then the lookup returns "not found" (no partial matches here, to avoid picking the wrong person).

**CUS-05 — Find or create: an existing customer is reused, never duplicated or silently changed.**
- Given lookup finds Sam, when the sale continues, then Sam's existing record is used, even if the staff member typed a different name.
- Given a staff member wants to update Sam's address at the till, then it is an explicit edit (needs `customers.manage`), not a side effect of the sale.
- Given lookup finds nobody, when the staff member enters name and phone, then a new customer is created and used for the sale.

**CUS-06 — The customer list can be searched by part of a name, phone or email.**
- Given "Aroha Smith", when the list is searched for "aroha", then she is found.
- Given a search shorter than 2 characters, then no search is run; results are paginated.

---

## C. Changes and history

**CUS-07 — Editing a phone or email re-checks uniqueness.**
- Given Sam and Ana, when Ana's phone is changed to Sam's phone, then it is refused.

**CUS-08 — Deleting a customer is a soft delete; sales and invoices keep their details.**
*Why:* invoices are legal records; they store the customer's name and contact details as they were at the time (INV spec).
- Given a customer with past sales, when they are deleted, then they disappear from lookup and lists, and past invoices still show their details.

**CUS-09 — A customer can ask to be forgotten without losing financial records.**
*Why:* NZ Privacy Act 2020; invoices must still be kept for tax.
- Given a customer asks for their details to be removed, when a user with `customers.manage` anonymises them, then name becomes "Former customer", phone, email, address and notes are cleared, `anonymised_at` is set, and their sales and invoices still exist.
- Given an anonymised customer, then they can't be found by their old phone or email.

**CUS-10 — Notes are internal.**
- Given a customer with notes, when an invoice or receipt is produced, then the notes are never on it.

---

## D. Who can do what

**CUS-11 — Viewing needs `customers.view`; creating, editing, deleting and anonymising need `customers.manage`.**
*Why:* ADR-002; matches the default role matrix (Salesperson can create at the till, Accountant and Driver can only view).
- Given an Accountant, when they edit a customer, then it is refused (403).
- Given a Salesperson, when they create a customer at the till, then it is allowed.

---

## E. Decisions

**CUS-12 — A quick cash sale can have no customer, and is still recorded in full.**
*Why:* decided: walk-ins paying cash shouldn't have to give details.
- Given a cash sale with no customer, when it is completed, then the sale, the stock reduction, the payment and the invoice are recorded exactly as for any other sale, and appear in reports and accounts.
- Given that invoice, then it shows "Cash sale" instead of customer details, and it can't be emailed (it can be printed).
- Given a sale that needs delivery, then a customer is required (a delivery needs a name, phone and address).

**CUS-13 — Drivers only see the customer details needed for their deliveries.**
*Why:* decided: least access; a driver doesn't need the customer list.
- Given a Driver, when they open the customer list or look a customer up, then it is refused (403).
- Given a Driver with a delivery assigned, when they view that delivery, then they see the customer's name, phone and delivery address only, never email, notes or purchase history.

## Test checklist

| ID | Rule | Status |
|---|---|---|
| CUS-01 | Name plus phone or email | Planned |
| CUS-02 | Normalised phone numbers (E.164, NZ default) | Planned |
| CUS-03 | Unique phone and email (email case-insensitive) | Planned |
| CUS-04 | Lookup by phone or email in any format | Planned |
| CUS-05 | Find or create, never duplicate or overwrite | Planned |
| CUS-06 | List search by name, phone or email | Planned |
| CUS-07 | Edits re-check uniqueness | Planned |
| CUS-08 | Soft delete keeps invoice details | Planned |
| CUS-09 | Anonymise on request, keep financial records | Planned |
| CUS-10 | Notes never on invoices | Planned |
| CUS-11 | Permissions for view and manage | Planned |
| CUS-12 | Cash sale without a customer, fully recorded | Planned |
| CUS-13 | Drivers see delivery details only | Planned |
## Schema changes this spec implies

- `customers.anonymised_at timestamptz null` (CUS-09).
- The `CHECK (email IS NOT NULL OR phone IS NOT NULL)` becomes `CHECK (anonymised_at IS NOT NULL OR email IS NOT NULL OR phone IS NOT NULL)`, so an anonymised customer is allowed to have neither.
- A trigram index on `customers.name` for list search (CUS-06).
- Phone parsing with a library such as `propaganistas/laravel-phone` (wraps Google's libphonenumber).

## Decided

- **Sales without a customer:** allowed for quick cash sales, still recorded in stock and accounts (CUS-12).
- **Merging duplicate customers:** not in the MVP; revisit later.
- **Drivers:** see only delivery details for their own deliveries (CUS-13).

## Open questions

- None for now.
