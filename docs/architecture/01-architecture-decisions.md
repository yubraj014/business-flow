# Business Flow — Architecture Decisions (Part 1)

> **Status:** Draft · **Stage:** 1 — Architecture design · **Lesson:** 1 (platform type, access model, invoice workflow)
> **Author:** yuri · **Last updated:** 2026-12-17

This document records the first set of architecture decisions for Business Flow. Each decision follows a lightweight ADR (Architecture Decision Record) format: the context, the options I considered, what I chose, why, and what it costs me. The goal is to show the reasoning, not just the result, so that future me (or a reviewer) can see why the system looks the way it does and when a decision should be revisited.

---

## 1. Project overview

Business Flow is a small-business management platform. It helps a business manage its customers, products, sales, invoices and payments, and see how it is performing.

The reference scenario is a small company in New Zealand that sells products to customers. The owner wants to:

- have the business registered on the platform,
- add employees and control what each of them can do,
- add customers and products,
- create sales and invoices,
- record customer payments,
- see business reports.

I'm building this as a learning-by-building project, so the architecture should be realistic enough to reflect a real product, but not more complex than the MVP needs.

### Technology stack (proposed)

| Layer | Choice |
|---|---|
| Frontend | React + TypeScript, Vite, Tailwind CSS, React Router |
| API | REST, JSON over HTTPS |
| Backend | Laravel 13 (controllers, services, policies, form requests) |
| Data | PostgreSQL (relational, foreign keys, transactions, enforced CHECK constraints, transactional DDL) |
| Quality and delivery | Docker, Pest / PHPUnit, Git / GitHub, GitHub Actions |

Architectural style: a **modular monolith**. One deployable Laravel application, organised into business modules (Business, Users, Customers, Products, Sales, Invoices, Payments) with clear boundaries between them. This is easier to build and reason about than microservices, while still keeping business logic organised. Whether to use a custom `app/Modules/` layout or Laravel's conventional structure with clearly separated module boundaries is still open (see section 6).

---

## 2. MVP scope

### In scope

| Module | What it does |
|---|---|
| Authentication | Login, logout, password management |
| Business accounts | Register a business and manage its profile |
| User management | Invite and manage employees |
| Roles and permissions | Control access to features |
| Customer management | Store customer information |
| Product management | Manage products and prices |
| Sales | Create and manage sales |
| Invoices | Generate and manage invoices |
| Payments | Record payments against invoices |
| Dashboard | Display business performance |

### Out of scope for the MVP (later)

- Subscriptions and billing for Business Flow itself
- Rich automated email campaigns and notifications (a basic invoice email is discussed in ADR-003)
- Accounting integrations (e.g. Xero)
- Multi-currency support (MVP assumes NZD)

---

## 3. Actors

| Actor | Description | Typical responsibilities |
|---|---|---|
| **Platform admin (super admin)** | Platform staff who operate Business Flow. Uses a separate admin application with its own login (ADR-004). | Register new businesses, which creates each business's database, company profile and first admin user; manage business status. |
| **Business owner** | The first Admin of a business, created when the platform admin registers the business. Logs in at the business's own URL. | Complete the business profile, invite employees, assign roles and permissions, view the dashboard and reports. |
| **Employee** | A user invited into a business. What they can do depends on their role and any per-user permission changes. | Depending on permissions: manage customers and products, create sales, issue invoices, record payments. |
| **Customer** | A person or company that buys from a business. **Not a user of the system** in the MVP: they are a record owned by a business. | Receives invoices (by email). |
| **System (background jobs)** | Queued jobs and event listeners that run without a user waiting. | Generate invoices when sales complete, send invoice emails, retry on failure. |

Example roles inside a business: **Admin, Manager, Salesperson, Accountant**. These are defaults, not a fixed list (see ADR-002).

One important point: business user accounts live **inside each business's database** (ADR-004). A person who works for two businesses has two separate accounts, and may have a different role in each.

---

## 4. Architecture decision records

### ADR-001 — Multi-business SaaS with a separate database per business

**Status:** Accepted (revised: originally a shared database with `business_id`, changed after comparing both approaches)

#### Context

The first question is who uses the platform. If only one company uses it, the data model is simple. If many companies use the same application, every piece of business data must be kept separate, and a mistake becomes a data leak between companies.

A realistic case: the same real-world person can be a customer of two different businesses on the platform. Those two businesses must never see each other's customer records, sales or invoices.

#### Options considered

**Platform type**

1. **Single business.** One company per deployment. Simplest, but every new company needs its own installation, and it doesn't reflect how SaaS products are built.
2. **Multi-business SaaS.** Many companies use the same application, with their data separated.

I chose multi-business SaaS. The bigger question was **how to separate the data**.

**Shared database, rows tagged with `business_id`**

- One schema, one migration run, one backup. Simple to operate.
- Cheap to add a new business: it's just a new row.
- Easy cross-business reporting for the platform owner.
- Risk: a missed filter can leak data. Global scopes, policies and isolation tests reduce that risk but don't remove it.
- One very large tenant can slow others down (rare at small-business scale).

**Separate database per business**

- Strongest isolation. A query bug in one business's request can't reach another business's data.
- Easy to back up, restore, export or delete one business on its own.
- Suits customers with strict compliance or data residency needs.
- Cost: every migration runs across every tenant database, and a failure halfway leaves them out of sync.
- Needs connection switching per request, tenant provisioning, and queued jobs that know which database to use.
- Much more infrastructure for an MVP.

**Rule of thumb:** many small tenants with similar data usually points to a shared database; fewer, larger tenants with strict isolation or compliance needs points to separate databases.

#### Decision

Build a **multi-business SaaS with one database per business**. The system is split into two kinds of database:

- **Central (landlord) database.** Used by the separate super admin application (ADR-004). Holds platform staff accounts, the list of businesses and their status, and the mapping from each business to its tenant database (name and connection details). It does not hold business users.
- **Tenant database, one per business.** Holds everything the business owns: its company profile, its users, customers, products, sales, invoices, payments, and its roles, permissions and user–role assignments.

The tenant database is **created during company setup**. When a platform admin registers a business, the system provisions its database, company profile and first admin user before the business can be used (ADR-004).

A customer who buys from two businesses exists as **two separate customer records**, in two separate databases.

#### Rationale

- Isolation is enforced by the infrastructure, not by remembering a filter. A bug in one query can't return another business's rows, because they're not in the same database.
- Each business's data can be backed up, restored, exported or deleted on its own, which is useful for support, for privacy requests and for a business that leaves the platform.
- It's a deliberate learning goal: tenant provisioning, connection switching and multi-database migrations are real-world skills that a shared-database design wouldn't teach me.
- I accept the extra operational cost in exchange for stronger isolation and that learning.

#### Consequences and trade-offs

**Tenant identification and connection switching**

- Every request must identify the current business from its URL (ADR-004) **before** touching tenant data, including before login.
- Middleware looks the business up in the central database, refuses inactive or unknown businesses, and switches the `tenant` connection to that business's database for the rest of the request.
- Because users live in the tenant database, a user can only authenticate against the business whose URL they used. A session or token issued for one business must be rejected at another business's URL. This replaces the global-scope protection of the shared design and must be covered by tests.
- Models are split clearly: central models (PlatformAdmin, Business) always use the central connection; tenant models (User, CompanyProfile, Customer, Product, Sale, Invoice, Payment, Role, Permission) always use the tenant connection.

**Provisioning on signup**

- Company setup becomes a multi-step process: create the business row, create the database, run tenant migrations, seed default roles and permissions, create the company profile and first admin user.
- Creating a database is not part of a normal database transaction, so a failure halfway (e.g. migrations fail) must be handled: mark the business as `provisioning` / `failed`, clean up or retry, and never let a half-built tenant be used.
- Provisioning is a good candidate for a queued job, with the business marked ready only when every step succeeds.
- The database user the app runs as needs permission to create databases, which is a security consideration in production.

**Migrations**

- There are two sets of migrations: central and tenant.
- Deploying a schema change means running tenant migrations against **every** tenant database. I need a command that does this, reports which tenants failed, and can be re-run safely.
- Migrations should be backwards-compatible where possible, because for a while some tenants will be on the new schema and some on the old one.

**Queued jobs and background work**

- A job runs outside a request, so it must **carry the business (tenant) id** and switch to the right database before it runs. A job that forgets this would read or write the wrong database, or fail.
- The same applies to scheduled tasks and console commands that touch tenant data.
- **Each business has its own queue**: the `jobs` and `failed_jobs` tables live in the tenant database, so job data never leaves the business. The cost is that a normal queue worker only watches one database, so workers must loop over active businesses (or use a tenant-aware queue package), and failed jobs must be checked per business.

**Users and roles**

- Business users, roles, permissions and user–role assignments all live in each tenant database (ADR-002, ADR-004), so they can use normal foreign keys.
- A person in two businesses has two separate accounts (ADR-004).

**Reporting and operations**

- Platform-wide reporting (e.g. total businesses, total sales across the platform) needs to loop over tenant databases or use a separate reporting store.
- Backups, monitoring and connection limits scale with the number of businesses.
- Tests need to create and tear down tenant databases, which makes the test suite slower and more complex.

**Keeping a way back**

- If this proves too heavy, keeping tenant models clearly separated from central models makes it possible to move to a shared database later, although that would be a significant migration.

---

### ADR-002 — Roles with per-user permission overrides, scoped per business

**Status:** Accepted

#### Context

A business owner needs to control what each employee can do. Fixed roles cover most cases, but real businesses have exceptions. Example: a Salesperson who also needs to record payments, without being given everything an Accountant can do.

Because of ADR-001, a user can belong to more than one business, so their access must be able to differ between businesses.

#### Options considered

| Option | Pros | Cons |
|---|---|---|
| 1. **Roles only** (Admin, Manager, Salesperson, Accountant) | Easy to understand and manage | Exceptions force you to create a new role or over-grant an existing one (e.g. make the Salesperson an Accountant) |
| 2. **Custom permissions only**, picked per user | Fully flexible | Tedious to set up every user; hard to keep consistent; no shared defaults |
| 3. **Both**: roles as default bundles, plus per-user changes | Sensible defaults with room for exceptions | More moving parts; must define clearly how role permissions and user overrides combine |

#### Decision

Use **roles plus per-user permission overrides**, with everything **scoped per business**.

- **Permissions** are small, named actions, e.g. `customers.view`, `sales.create`, `invoices.create`, `payments.record`.
- **Roles** are bundles of permissions. A Salesperson gets sales and customer permissions by default.
- **Each user has exactly one role** (a `role_id` on the user).
- **Per-user changes** on top of that role: an extra permission can be **granted** (the Salesperson in the example gets `payments.record` without becoming an Accountant), or a permission the role gives can be **revoked** (e.g. a new Salesperson who can't give discounts yet).
- **Roles live in each business's own database** (ADR-001). Users, roles, permissions, user–role assignments and overrides are all tables in the tenant database, with normal foreign keys between them. Because each business has its own copy, a person can be an Admin in one business and a Salesperson in another (with a separate account in each, see ADR-004), and no `business_id` is needed on these tables.
- **Code checks permissions, never role names.** The application asks "can this user record payments?", not "is this user an Accountant?". This is what keeps overrides working.

#### Rationale

- Roles give quick, consistent defaults for most employees.
- Overrides handle real-world exceptions without creating a new role for every special case.
- Checking permissions instead of role names means roles can be renamed, added or customised without touching code, and overrides always take effect.
- Per-business scoping is required by ADR-001. Putting roles in the tenant database gives that scoping for free: a role in one business physically can't grant access in another.

#### Consequences and trade-offs

- The effective permission set is: **(role's permissions + user's grants) − user's revokes**. Revoke always wins, and a permission can't be both granted and revoked for the same user.
- One role per user is simpler than many roles, but if someone ever genuinely needs two roles, the `role_id` column becomes a pivot table.
- The permission list becomes part of the API contract: the frontend uses it to show or hide features, but the **backend remains the source of truth** and enforces it through policies.
- Overrides make it harder to answer "why can this person do X?", so the admin UI should show where each permission comes from (role or override).
- More tables and more test cases than a roles-only design.
- Permission lookups happen on most requests, so they may need caching later. Any cache key must include the business, or one business's permissions could be served for another.
- Default roles and permissions must be seeded into every new tenant database during provisioning, and changes to the default permission list need a way to reach existing tenants.

---

### ADR-003 — Invoice generated automatically when a sale completes, emailed by a queued job

**Status:** Accepted

#### Context

Invoices are the link between a sale and a payment. The question is whether invoices are created by hand, generated automatically, or both.

Two cases to design for:

- The normal flow: a sale is completed and the customer should receive an invoice without anyone having to remember to create it.
- The upfront-payment case: a customer pays in advance for a custom order before anything is delivered. In my model a payment is recorded against an invoice, so an invoice must exist **before** the sale is completed.

#### Options considered

| Option | Pros | Cons |
|---|---|---|
| 1. **Manual only** | Full control for the user | Easy to forget; duplicated effort; slower cash flow |
| 2. **Automatic on sale completion** | Consistent; no forgotten invoices; fits an event-driven design | Doesn't cover upfront payment by itself; must guard against duplicates |
| 3. **Both** | Covers every case | Two paths that must behave the same and not produce duplicates |

#### Decision

The primary flow is **automatic invoice generation when a sale is completed**, with the email sent by a **queued job**:

1. The sale's status changes to **completed**.
2. A `SaleCompleted` domain event is dispatched.
3. A listener calls the invoice service, which creates the invoice **inside a database transaction**, in that business's tenant database, with an invoice number that is unique within the business.
4. A queued job (`SendInvoiceEmail`) sends the invoice to the customer, so the user isn't kept waiting and failed sends can be retried.

Two safeguards are part of the decision:

- **Idempotency.** An invoice has a **unique `sale_id`**. If the sale is completed twice, or the listener or job runs again, a second invoice cannot be created; the existing one is returned instead.
- **Manual path kept.** A "create invoice" action also exists for cases like upfront payment. It uses the **same invoice service**, so both paths follow the same rules, and the unique `sale_id` means that if an invoice was already created manually, completing the sale doesn't create another.

#### Rationale

- Automatic generation removes a manual step and keeps sales and invoices consistent.
- Using an event decouples the Sales module from the Invoices module: Sales announces that something happened, and Invoices decides what to do. This fits the modular monolith.
- Queuing the email keeps the API response fast and gives retries for free when the mail provider fails.
- A database constraint (unique `sale_id`) is a stronger guarantee against duplicates than application checks alone, especially with retries and concurrent requests.
- One shared invoice service means one place for numbering, totals and tax (GST) rules.

#### Consequences and trade-offs

- A queue worker must run in every environment (Docker locally, and in production), which adds infrastructure.
- The listener and `SendInvoiceEmail` job run outside the original request, so they must **carry the business id** and switch to that business's database before loading the sale or invoice (ADR-001).
- Invoice numbering must be safe under concurrency (e.g. a counter row in the tenant database, locked inside the transaction).
- Since the invoice is created after the sale's transaction, I need to make sure the event is only handled **after the sale is committed**, so a rolled-back sale never produces an invoice.
- The email job can fail independently of invoice creation. The invoice should record its email status so a user can see it and resend.
- Automated emails were originally listed as "later" in the blueprint. Building the queue and job now, but keeping the email itself simple, is a deliberate trade-off (see open questions).

---

### ADR-004 — Separate super admin application, and per-business login with users inside each tenant database

**Status:** Accepted

#### Context

ADR-001 gives every business its own database, but left open where user accounts live and how people log in. Two groups need to log in:

- **Platform staff** (me, as the operator of Business Flow), who register and manage businesses.
- **Business users** (the owner and employees of a business), who run their own business: dashboard, customers, products, sales, invoices and payments.

#### Options considered

| Option | Pros | Cons |
|---|---|---|
| 1. **Central users table**, with memberships linking users to businesses | One login for a person in several businesses; easy "switch business" | Users and their roles are in different databases, so no foreign keys between them; one login system mixes platform and business concerns; weakens the isolation ADR-001 was chosen for |
| 2. **Users inside each tenant database**, with a separate super admin application for platform staff | Each business is fully self-contained, including its users; roles can use real foreign keys to users; platform admin is completely separate from business access | A person in two businesses has two accounts; the login page must know which business it is for |
| 3. **Self-service signup** (anyone can register a business) | Grows without manual work | Needs signup abuse protection, email verification and billing; more than the MVP needs |

#### Decision

Option 2, with no self-service signup in the MVP.

**Super admin application**

- A separate admin panel with **its own database and its own login**, used only by platform staff.
- It is the **only place a business can be created**. Registering a business here:
  1. creates the business's tenant database,
  2. runs the tenant migrations,
  3. seeds the default roles and permissions,
  4. creates the **company profile** and its **first admin user** inside that tenant database.
- Its database (the central database from ADR-001) holds platform staff accounts, the list of businesses, their status, and the mapping from each business to its tenant database. It does **not** hold business users.

**Business application**

- Each business logs in at **its own domain**, e.g. a subdomain such as `acme.businessflow.app`. The domain identifies the business, and therefore which database to connect to, before login.
- Business users (owner and employees) exist **only in that business's tenant database**. Their login, password and roles all live there.
- After login, the business has its own dashboard, customers, products, sales, invoices and payments.
- The first admin invites further employees from inside the business application.

**Central database: the `businesses` table (draft)**

The super admin application keeps one row per business. This is what lets an incoming request at a business's domain be matched to the right database, and blocked if the business isn't active.

My four core fields:

| Column | Purpose |
|---|---|
| `name` | The business's display name (e.g. "Acme Supplies Ltd"). |
| `domain` | The host the business logs in at (e.g. `acme.businessflow.app`). Maps an incoming request to this business. **Must be unique** (unique index), so two businesses can never share a login URL. |
| `acronym` | A short code for the business (e.g. `acme`), chosen by the super admin when registering it. Lowercase letters and numbers only, and **unique**. Used to build the database name. |
| `database` | The name of this business's tenant database, so the app knows which database to connect to. **Auto-generated by the system** from the acronym during provisioning (e.g. `bf_acme`; if that name is already taken, a numeric suffix is added, e.g. `bf_acme_2`). Never typed in by hand. Also unique. |
| `status` | Whether the business is allowed to use the system (active or not). |

Proposed additions (to review in Stage 2, not decided yet):

| Column / rule | Why |
|---|---|
| `id` (auto-increment) plus a `uuid` | `id` for internal joins; `uuid` for anything exposed outside (URLs, jobs, logs) so ids can't be guessed. |
| `status` as a set of values: `provisioning`, `active`, `suspended`, `failed` | "Active or not" isn't enough once provisioning can fail halfway (ADR-001). Only `active` businesses accept logins. |
| `owner_email` | Contact for the business, and where the first admin's invitation is sent (ADR-004). |
| `created_by` | Which super admin registered the business, for auditing. |
| `created_at`, `updated_at`, `deleted_at` (soft delete) | History, and a business can be removed from the platform without immediately destroying its database. |
| **No database passwords stored here** | Tenant database credentials come from server configuration (or a secrets store), not from this table, so a leak of the central database doesn't expose every tenant. |

**Tenant table names follow Laravel conventions.** Every tenant database has the same tables with the same names (`customers`, `products`, `sales`, `invoices`, `payments`, `users`, `roles`, ...). No business prefix on table names: the separate database already provides the isolation, and identical names mean one set of models and one set of tenant migrations works for every business.

Request flow: request arrives at `acme.businessflow.app` → look up `businesses.domain` → check `status = active` → connect to `businesses.database` → continue with login or the request.

#### Rationale

- It keeps the isolation from ADR-001 complete: everything about a business, including who can log in to it, lives in its own database.
- Platform administration and business use are different jobs with different risks. Separate applications and logins mean a business user can never reach platform admin screens, and a bug in business login can't grant platform access.
- Users, roles and overrides are in the same database, so they can use real foreign keys (this removes a cross-database problem from ADR-002).
- Creating businesses only from the admin panel gives me control over provisioning while I'm learning, and avoids building public signup, verification and abuse protection in the MVP.

#### Consequences and trade-offs

- **A person in two businesses has two separate accounts**, with separate passwords, and logs in at two different URLs. There is no "switch business" menu.
- **No self-service signup** in the MVP. Every new business needs a platform admin to register it. Self-service can be added later on top of the same provisioning service.
- **Authentication is per tenant.** The tenant must be identified from the URL before login, so the login, password reset, email verification and invitation flows all run against the tenant's database. Reset links and invitation emails must point to the business's own URL.
- **Two login systems** to build, test and secure: one for the admin panel and one for businesses. Sessions or tokens from one must never be accepted by the other, and a token from one business must never work at another business's URL.
- **A domain per business** (subdomains to start with) needs wildcard DNS and a wildcard TLS certificate in production, plus local setup in Docker (e.g. `*.localhost`). Custom domains a business owns (e.g. `app.acme.co.nz`) would need per-domain certificates and are out of scope for the MVP.
- Provisioning (ADR-001) now also creates the first admin user, so a failure must not leave a business with a database but no way to log in.
- The first admin's credentials need a safe handover, e.g. an invitation email with a set-password link rather than the platform admin choosing a password.
- Platform staff can't see inside a business's data from the admin panel unless I deliberately build support tools for it, which is a privacy benefit and an operational limit.

---

## 5. Summary of decisions

| ID | Decision | Key safeguard |
|---|---|---|
| ADR-001 | Multi-business SaaS, one database per business, created at company setup; central database for businesses and the tenant mapping | Tenant identified from the URL before any tenant query; safe provisioning; tenant-aware jobs and migrations |
| ADR-002 | One role per user plus per-user grants and revokes, stored in each tenant database | Code checks permissions, never role names |
| ADR-003 | Invoice auto-generated on `SaleCompleted`, emailed by a queued job; manual path kept | Unique `sale_id` for idempotency; one shared invoice service |
| ADR-004 | Separate super admin app (own database and login) registers businesses; central `businesses` table maps each domain to its database and status; business users live in their tenant database and log in at the business's own domain | Sessions and tokens only valid for the business that issued them; no self-service signup in MVP |

---

## 6. Open questions

These were open when the ADRs were written. Decisions made since are marked **Decided** with what was built.

1. **Tenancy package or custom build?** `stancl/tenancy` handles tenant identification, database creation, connection switching, tenant migrations and tenant-aware queues. Building it myself teaches more but is a lot of infrastructure to get right. **Decided: custom build** (`app/Tenancy`: domain middleware, `tenant` connection switched at runtime, provisioning service, `tenants:migrate`, per-business queue workers).
2. **Permissions library or custom build?** **Decided: custom build** (roles, permissions, per-user grant/revoke, Laravel Gate). `spatie/laravel-permission` supports roles and direct permissions; with a database per business its tables would live in each tenant database, so its "teams" feature may not be needed. Users and roles now share the tenant database (ADR-004), which fits how the package normally works. *Decide in Stage 2 (database design).*
3. **Provisioning failures.** What happens if creating a business's database or running its migrations fails: retry automatically, roll back the business, or leave it for manual repair? **Decided:** the business is marked `failed` with the error kept, and provisioning can be retried safely (every step is idempotent).
4. **Rolling out migrations.** How tenant migrations run on deploy (all at once, in batches, or lazily per tenant), and how failed tenants are reported and retried. *Decide before Stage 5 deployment.*
5. **Database credentials.** Database names are generated from the acronym (decided). Still open: whether all tenants share one database user or each gets its own. *Decide in Stage 2.*
6. **Invoice email in the MVP or later?** Option: build the event, queue and job now, but send a plain email (or just log it) until the email design is ready. *Decide before Stage 3 invoices work.*
7. **Custom domains.** Subdomains are decided for the MVP. Should a business later be able to use its own domain, and who manages its certificate? *Decide after the MVP.*
8. **Folder structure.** Custom `app/Modules/{Module}` layout versus Laravel's conventional structure with clear module boundaries. *Decide before Stage 3 setup.*
9. **Authentication method.** E.g. Laravel Sanctum with cookie-based SPA auth versus API tokens, for both the business app and the admin panel, keeping the two fully separate. **Decided for business users: Sanctum bearer tokens stored in each business's own database** (no shared sessions across tenant databases; a token from one business can't exist in another). Admin panel still open.
10. **Admin panel technology.** Build the super admin panel as a separate Laravel app, a separate area of the same Laravel codebase with its own guard, or with a tool like Filament. *Decide before Stage 3 setup.*
11. **First admin handover.** How the first business admin gets their password: invitation email with a set-password link (preferred) or a temporary password. **Decided: invitation email** with a single-use link (only its hash is stored), valid 72 hours.
12. **Invoice editing and cancellation.** Can an invoice be changed after it's issued, or only cancelled and replaced (e.g. by a credit note)? *Decide in Stage 1 workflow design.*
13. **Partial payments and overpayments.** How invoice status (unpaid, partially paid, paid) is derived from recorded payments. *Decide in Stage 1 workflow design.*

---

## 7. Next steps

- Lesson 2: define modules and their boundaries, and the main use cases and workflows (sale → invoice → payment).
- Design the API communication style, including how the React frontend finds its API on each business's domain.
- Review the draft `businesses` table and its proposed additions in Stage 2.
- Move into Stage 2: entities, relationships and the ER diagram, split into a central schema (platform admins, businesses, tenant mapping) and a tenant schema (company profile, users, customers, products, sales, invoices, payments, roles and permissions), using the constraints identified here (unique invoice numbers, unique `sale_id` on invoices).
