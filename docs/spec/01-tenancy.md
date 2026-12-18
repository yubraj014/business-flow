# Spec 01 — Tenancy

> **Prefix:** `TEN` · **Status:** Draft · **Related:** ADR-001 (database per business), ADR-004 (super admin, per-business login), central `businesses` table

Tenancy is the foundation: every other module assumes that, by the time its code runs, the request (or job) is connected to **exactly one business's database** and nothing else. If these rules fail, data leaks between businesses, so this module is built and tested first.

**Terms**
- *Central database*: platform admins, `businesses` (name, acronym, domain, database, status).
- *Tenant database*: one per business, e.g. `bf_acme`.
- *Business A / Business B*: two active test businesses used in isolation tests.

---

## A. Identifying the business

**TEN-01 — A request to an unknown domain is refused before any tenant database is touched.**
*Why:* the domain is the only way a request picks a database (ADR-004).
- Given no business with domain `nope.businessflow.app`, when any API request is sent there, then the response is 404 and no tenant connection is opened.

**TEN-02 — Only `active` businesses accept requests.**
*Why:* `businesses.status` can be `provisioning`, `active`, `suspended` or `failed`.
- Given business A is `suspended`, when a user of A logs in or calls any API, then the request is refused (403) with a "business unavailable" message.
- Given business A is `provisioning` or `failed`, when any request arrives, then it is refused the same way.
- Given business A is `active`, when a request arrives, then it continues.

**TEN-03 — An active business's request uses that business's database for the whole request.**
- Given business A (`bf_acme`) is active, when a request to `acme.businessflow.app` reads customers, then only rows from `bf_acme` are returned.

**TEN-04 — The business can never be chosen from request input.**
*Why:* a header, query string or body field is controlled by the caller.
- Given a request to A's domain with a header, query parameter or body field naming business B, when it is processed, then it still uses A's database (or is refused), never B's.

---

## B. Isolation between businesses

**TEN-05 — Data created in one business is never visible in another, even with the same ids.**
- Given customer id 1 exists in A and customer id 1 exists in B with different names, when a user of A requests customer 1, then A's customer is returned.
- Given a product exists only in B, when a user of A searches for it, then nothing is found.

**TEN-06 — A user can only log in at their own business's domain.**
*Why:* business users live only in their tenant database (ADR-004).
- Given `sam@mail.com` is a user of A only, when they log in at B's domain, then login fails with the same message as a wrong password (no hint that the account exists elsewhere).

**TEN-07 — A session or token issued by one business is rejected by every other business.**
- Given a valid token issued at A's domain, when it is used at B's domain, then the response is 401.

**TEN-08 — Super admin and business logins are separate.**
- Given a super admin session, when it calls a business API, then it is rejected (401).
- Given a business admin session, when it calls a super admin route, then it is rejected (401/404).

---

## C. Registering and provisioning a business

**TEN-09 — Only a super admin can register a business.**
- Given a super admin, when they register "Acme Ltd" with acronym `acme` and domain `acme.businessflow.app`, then a `businesses` row is created with status `provisioning`.
- Given anyone else, when they call the register endpoint, then it is refused.

**TEN-10 — Domain and acronym are unique and valid.**
- Given a business already uses domain `acme.businessflow.app`, when another is registered with the same domain, then it is refused with a validation error.
- Given acronym `Acme Ltd!`, when registering, then it is refused (lowercase letters and numbers only).
- Given acronym `acme` is taken, when registering another `acme`, then it is refused.

**TEN-11 — The database name is generated from the acronym, never typed in.**
- Given acronym `acme` and no database `bf_acme`, when provisioning runs, then the database is `bf_acme`.
- Given `bf_acme` already exists, when provisioning runs, then the database is `bf_acme_2`.
- Given a register request that includes a `database` field, when processed, then that field is ignored.

**TEN-12 — Provisioning completes every step before the business becomes active.**
Steps: create database → run tenant migrations → seed default roles and permissions → create `company_profile` → create first admin (staff + user) → send invitation → status `active`.
- Given provisioning succeeds, when it finishes, then all steps are done and status is `active`.

**TEN-13 — A failed provisioning never leaves a usable half-built business.**
- Given tenant migrations fail, when provisioning stops, then status is `failed`, the error is recorded, and no one can log in (TEN-02).
- Given a `failed` business, when provisioning is retried, then it completes without creating a second database or a duplicate admin.

**TEN-14 — The first admin sets their own password.**
*Why:* the super admin must never know a business user's password.
- Given provisioning completes, then the owner's email receives an invitation link to A's own domain, and no password is set until they use it.

---

## D. Background work

**TEN-15 — Every queued job carries its business and runs against that business's database.**
- Given an invoice email job dispatched in A, when a worker runs it, then it loads the invoice from `bf_acme`.
- Given jobs for A and B are queued, when a worker processes both, then each uses its own database (no leftover connection from the previous job).

**TEN-16 — Jobs for a business that is not active don't run.**
- Given A is suspended after a job was queued, when the worker picks it up, then it is not run and is released or failed with a clear reason.

**TEN-17 — Each business's queue lives in its own database.**
*Why:* decided in the schema doc (queue per business).
- Given a job is dispatched in A, then it is stored in `bf_acme.jobs`, not in the central database or another tenant.

**TEN-18 — Scheduled tasks and console commands that touch tenant data run once per active business, each in its own database.**
- Given A and B are active and C is suspended, when a daily task runs, then it runs for A and B and skips C.

---

## E. Files and migrations

**TEN-19 — Files are stored under the business's own folder.**
- Given a product image is uploaded in A (acronym `acme`), then it is saved under `acme/products/{product_id}/...`.
- Given a path from B is requested at A's domain, then it is refused.

**TEN-20 — Tenant migrations can be run across all businesses and re-run safely.**
- Given a new tenant migration, when the "migrate all tenants" command runs, then it applies to every active business and reports success or failure per business.
- Given it failed for one business, when it is run again, then that business is migrated and already-migrated ones are unchanged.

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| TEN-01 | Unknown domain refused | Done |
| TEN-02 | Only active businesses accepted | Done |
| TEN-03 | Request uses its business's database | Done |
| TEN-04 | Business never chosen from input | Done |
| TEN-05 | No data visible across businesses | Planned |
| TEN-06 | Login only at own domain | Done |
| TEN-07 | Tokens don't work across businesses | Done |
| TEN-08 | Super admin and business logins separate | Planned |
| TEN-09 | Only super admin registers | Planned |
| TEN-10 | Unique, valid domain and acronym | Done |
| TEN-11 | Generated database name | Done |
| TEN-12 | Provisioning completes all steps | Done |
| TEN-13 | Failed provisioning is safe and retryable | Done |
| TEN-14 | First admin sets own password | Done |
| TEN-15 | Jobs carry and use their business | Done |
| TEN-16 | Jobs for inactive businesses don't run | Done |
| TEN-17 | Queue per business | Done |
| TEN-18 | Scheduled tasks per active business | Planned |
| TEN-19 | Files in business folder | Planned |
| TEN-20 | Migrate all tenants safely | Done |

## Open questions
- Exact HTTP status for an inactive business (403 vs 503).
- How the isolation tests create two tenant databases quickly (shared test databases reused between runs, or created per test suite).
