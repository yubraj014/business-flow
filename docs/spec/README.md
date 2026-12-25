# Business Flow — Module Specifications

These files describe **what each module must do**, as numbered business rules with test cases. They sit between the design documents and the code:

```
docs/architecture  →  why the system is shaped this way (decisions)
docs/database      →  how data is stored (tables, constraints)
docs/spec          →  what each module must do (rules + test cases)   ← you are here
tests/             →  Pest tests that prove each rule
```

They are written to be used three ways:

1. **By me while building**: the checklist for a module is done when every rule has a passing test.
2. **By the test suite**: every rule ID appears in at least one test name, so a missing test is easy to find.
3. **By Laravel AI Reviewer**: the spec for the module a PR touches is added to the review prompt, so the reviewer can say "this change breaks `STK-02`".

---

## Rule format

Each rule has:

| Part | Example |
|---|---|
| **ID** | `STK-02`. Module prefix + number. IDs are never reused or renumbered; a removed rule is marked *Retired*. |
| **Rule** | One sentence, in plain words, that can be true or false. "Stock for a variant never goes below 0." |
| **Why** | One line linking to the decision or table behind it (e.g. ADR-001, `product_variants`). |
| **Test cases** | Given / When / Then, one line each. At least one "happy path" and one "it refuses" case. |
| **Status** | `Planned` → `Tested` (a passing test exists) → `Retired`. |

Example:

> **STK-02 — Stock never goes below 0.**
> *Why:* `product_variants.stock_quantity` has `CHECK (stock_quantity >= 0)`; selling stock that isn't there is a real loss.
> - Given a variant with stock 1, when a sale of 1 is completed, then stock is 0.
> - Given a variant with stock 1, when a sale of 2 is completed, then the sale is refused with "not enough stock" and stock is still 1.
> *Status:* Planned

Test naming in Pest:

```php
it('STK-02 refuses a sale that would make stock negative', function () { ... });
```

Keep rules **short and checkable**. A rule the reviewer can't check from a single file (e.g. "the dashboard loads fast") belongs in a test or a non-functional note, not here.

---

## Modules and prefixes

| Prefix | Module | Spec file | Code path (used by `--spec` to pick the spec) |
|---|---|---|---|
| `TEN` | Tenancy (domains, connections, provisioning, jobs) | [01-tenancy.md](01-tenancy.md) | `app/Tenancy/`, `app/Modules/Platform/` |
| `ACC` | Access: staff, users, roles, permissions, login | [02-access.md](02-access.md) | `app/Modules/Users/`, `app/Modules/Auth/` |
| `CAT` | Catalogue: categories, products, variants, images, tags | 03-catalogue.md | `app/Modules/Products/` |
| `PRC` | Pricing: regular, promotional, discount, scheduled | 04-pricing.md | `app/Modules/Pricing/` |
| `CUS` | Customers | 05-customers.md | `app/Modules/Customers/` |
| `SAL` | Sales | 06-sales.md | `app/Modules/Sales/` |
| `STK` | Stock | 07-stock.md | `app/Modules/Stock/` |
| `INV` | Invoices | 08-invoices.md | `app/Modules/Invoices/` |
| `PAY` | Payments | 09-payments.md | `app/Modules/Payments/` |
| `RET` | Returns, credit notes, refunds | 10-returns.md | `app/Modules/Returns/` |
| `DEL` | Deliveries | 11-deliveries.md | `app/Modules/Deliveries/` |
| `CAT` | Catalogue: categories, products, variants, images, tags | [03-catalogue.md](03-catalogue.md) | `app/Modules/Products/` |
| `PRC` | Pricing: regular, promotional, discount, scheduled | [04-pricing.md](04-pricing.md) | `app/Modules/Pricing/` |
| `CUS` | Customers | [05-customers.md](05-customers.md) | `app/Modules/Customers/` |
| `SAL` | Sales | [06-sales.md](06-sales.md) | `app/Modules/Sales/` |
| `STK` | Stock | [07-stock.md](07-stock.md) | `app/Modules/Stock/` |
| `INV` | Invoices | [08-invoices.md](08-invoices.md) | `app/Modules/Invoices/` |
| `PAY` | Payments | [09-payments.md](09-payments.md) | `app/Modules/Payments/` |
| `RET` | Returns, credit notes, refunds | [10-returns.md](10-returns.md) | 
| `DEL` | Deliveries | [11-deliveries.md](11-deliveries.md) | `app/Modules/Deliveries/` |
Code paths are provisional until the folder structure is decided (open question in the architecture doc).
