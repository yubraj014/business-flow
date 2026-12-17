# Business Flow

**A multi-business management platform for small businesses: customers, products, sales, invoices, payments, returns and deliveries.**

Business Flow is a learning-by-building project. I'm designing and building a realistic SaaS application end to end, starting with architecture and database design before writing code, and documenting each decision and its trade-offs as I go.

> **Status:** 🏗️ Stage 2 — Database design. No application code yet. See the [roadmap](#roadmap).

---

## What it does

Each business gets its own isolated workspace, with its own login URL, users, dashboard and data.

- **Business accounts.** A platform admin registers a business; the system provisions its own database, company profile and first admin.
- **Staff, users, roles and permissions.** Staff records (including non-login staff like delivery drivers), one role per user, plus per-user permission grants and revokes.
- **Products.** Categories, tags, images and variants (size, colour, ...), each with its own SKU, price and stock.
- **Pricing.** Regular, promotional, discount and scheduled prices.
- **Customers.** Walk-in customers, found again by phone or email.
- **Sales.** Point-of-sale style sales that reduce stock safely.
- **Invoices.** Generated automatically when a sale completes and emailed by a background job.
- **Payments.** Recorded against invoices, including partial payments.
- **Returns and refunds.** Returns with restocking, GST credit notes and refunds.
- **Deliveries.** Assigned to drivers, with partial deliveries and status history.
- **Dashboard.** Business performance at a glance.

Example business: a small retailer in New Zealand (NZD, 15% GST).

---

## Architecture at a glance

```mermaid
flowchart LR
    SA[Super admin app] -->|registers businesses| CDB[(Central DB<br/>businesses, domains,<br/>tenant mapping)]
    SA -->|provisions| TDB1[(bf_acme)]
    SA -->|provisions| TDB2[(bf_kiwi)]

    U1[Acme staff<br/>acme.businessflow.app] --> FE[React + TypeScript SPA]
    U2[Kiwi staff<br/>kiwi.businessflow.app] --> FE
    FE -->|REST / JSON| API[Laravel API]
    API -->|look up domain| CDB
    API -->|switch connection| TDB1
    API -->|switch connection| TDB2
```

- **Modular monolith.** One Laravel application organised into business modules (Products, Sales, Invoices, Payments, ...).
- **Database per business.** Every business has its own PostgreSQL database (e.g. `bf_acme`). The business's domain picks the database before anything else happens.
- **Separate super admin application.** Only platform staff can register businesses. Business users live inside their own business's database.
- **Event-driven invoicing.** `SaleCompleted` → invoice created in a transaction (idempotent on `sale_id`) → `SendInvoiceEmail` queued job.
- **Permissions, not role names.** Code checks `can('payments.record')`, never "is Accountant".

The full reasoning, options considered and trade-offs are in the docs below.

---

## Tech stack

| Layer | Technology |
|---|---|
| Frontend | React, TypeScript, Vite, Tailwind CSS, React Router |
| Backend | Laravel 13 (REST API, policies, form requests, events, queues) |
| Database | PostgreSQL (one database per business) |
| Testing | Pest / PHPUnit (backend), frontend and end-to-end tests (planned) |
| DevOps | Docker, GitHub Actions |

---

## Development workflow and AI code review

Every change goes in through a pull request. Each PR is reviewed automatically by **[Laravel AI Reviewer](https://github.com/yubraj014/laravel-ai-reviewer)**, a GitHub Action I built separately. It reads the PR's diff, combines an LLM review with PHPStan (Larastan) results, validates the model's output, and posts findings as inline comments on the changed lines.

For Business Flow it runs with a **project-specific rules file** that checks the architecture decisions in this repo, for example:

- tenant models use the tenant connection, and nothing queries another business's database;
- queued jobs carry the business id and switch database before running;
- access checks use permissions (`can('payments.record')`), never role names;
- stock, invoice numbering and payments change inside a transaction with row locks;
- money is never stored or calculated as a float.

The AI review is advisory. Tests, PHPStan and the CI build are the checks that block a merge.
