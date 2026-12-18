# Spec 02 — Access: staff, users, roles and permissions

> **Prefix:** `ACC` · **Status:** Draft · **Related:** ADR-002 (one role per user, grants and revokes), ADR-004 (users live in the tenant database), tables `job_titles`, `staff`, `users`, `roles`, `permissions`, `permission_role`, `permission_user`

All rules here apply **inside one business** (the tenancy rules in [01-tenancy.md](01-tenancy.md) already guarantee that).

---

## A. Staff

**ACC-01 — Staff can be recorded without a login.**
*Why:* delivery drivers and other staff need records but may never sign in.
- Given an admin with `staff.manage`, when they add a staff member with name and phone only, then the staff record is created and no user exists for it.

**ACC-02 — Whether staff can be assigned deliveries comes from their job title.**
- Given a job title with `is_driver = true` (e.g. "Delivery driver"), when deliveries are assigned, then active staff with that title appear in the driver list.
- Given staff whose job title has `is_driver = false`, or who have no job title, then they don't.

**ACC-03 — Deactivating or deleting staff keeps history.**
- Given a staff member who made sales, when they are deleted, then they are soft-deleted, past sales still show their name, and their user (if any) can no longer log in.

---

## B. Users and login

**ACC-04 — A user is always linked to exactly one staff member, and a staff member has at most one user.**
- Given a staff member without a user, when a login is created for them, then the user's `staff_id` points to them.
- Given a staff member who already has a user, when a second login is created, then it is refused.
- Given a request to create a user with no staff member, then it is refused.

**ACC-05 — Every user has exactly one role.**
- Given a new user, when created without a role, then it is refused.
- Given a user with role Salesperson, when the admin changes it to Manager, then they have only Manager.

**ACC-06 — New users set their own password through an invitation.**
- Given an admin invites a staff member by email, then an invitation link to this business's domain is sent, and the user can't log in until they set a password with it.
- Given an invitation link older than its expiry (e.g. 72 hours), when used, then it is refused.

**ACC-07 — Login works only for active users with an active staff record.**
- Given a user with `is_active = false`, when they log in with the correct password, then login is refused.
- Given correct credentials for an active user, then login succeeds and `last_login_at` is updated.

**ACC-08 — Login errors don't reveal whether an account exists, and attempts are throttled.**
- Given an unknown email, and given a known email with a wrong password, then both return the same message.
- Given 5 failed attempts for one email from one IP within a minute, when a 6th is made, then it is rejected with "too many attempts".

**ACC-09 — Password reset works only inside the user's own business.**
- Given a user of A requests a reset at A's domain, then the reset link points to A's domain and only changes the password in A's database.

**ACC-10 — Disabling a user ends their access immediately.**
- Given a logged-in user, when an admin disables them, then their existing tokens/sessions are revoked and the next request is rejected (401).

---

## C. Roles and permissions

**ACC-11 — Permissions are a fixed, seeded list; users can't create them.**
- Given any user, when they try to create a permission through the API, then no such endpoint exists (404).
- Given a new business, when provisioned, then all permissions from the seeder exist.

**ACC-12 — Default roles are seeded and the Admin role can't be deleted or emptied.**
- Given a new business, then roles Admin, Manager, Salesperson, Accountant and Driver exist with their default permissions.
- Given the Admin role, when someone tries to delete it or remove its permissions, then it is refused.

**ACC-13 — Admins can create custom roles from the existing permissions.**
- Given an admin with `roles.manage`, when they create role "Senior sales" with `sales.create` and `sales.discount`, then users can be given that role.
- Given a role still assigned to users, when it is deleted, then it is refused.

**ACC-14 — Effective permissions = (role permissions + user grants) − user revokes.**
- Given a Salesperson role without `payments.record`, and a grant of `payments.record` to Sam, then Sam can record payments and other Salespersons can't.
- Given the Salesperson role includes `sales.discount`, and a revoke of `sales.discount` for Ana, then Ana can't give discounts and other Salespersons can.

**ACC-15 — Revoke always wins, and a permission is never both granted and revoked for one user.**
- Given Ana has a revoke for `sales.discount`, when an admin grants it to her, then the revoke is replaced by the grant (one row, not two).
- Given Ana's role later gains `sales.discount`, while she has a revoke, then she still can't give discounts.

**ACC-16 — Code checks permissions, never role names.**
*Why:* role names can change and grants/revokes must always apply (ADR-002).
- Given role "Accountant" is renamed to "Bookkeeper", then every feature still works the same for its users.
- Reviewer rule: any `hasRole(...)` or comparison on a role name/id in application code is a finding.

**ACC-17 — Every grant and revoke records who made it and why.**
- Given an admin grants `payments.record` to Sam with a reason, then `permission_user` stores `granted_by_user_id` and `reason`.

**ACC-18 — Access can be delegated, but nobody can raise their own access or give out more than they have.**
*Why:* the Admin role manages users, roles and permissions by default, and can delegate that by giving `users.manage` / `roles.manage` to others.
- Given a user with `users.manage`, when they give someone a role that includes permissions they don't have themselves, then it is refused.
- Given any user, when they change their own role or disable themselves, then it is refused.
- Given the last active Admin (the protected `is_system` role), when anyone tries to demote, disable or delete them, then it is refused (a business always keeps at least one active Admin).

**ACC-19 — The frontend receives the effective permission list, but the backend decides.**
- Given a logged-in user, when they call `GET /me`, then the response includes their effective permission keys.
- Given a user without `invoices.void`, when they call the void endpoint directly (bypassing the UI), then it is refused (403).

---

## Default roles (seeded)

| Permission group | Admin | Manager | Salesperson | Accountant | Driver |
|---|:-:|:-:|:-:|:-:|:-:|
| `staff.*`, `users.*`, `roles.*` | ✓ | view | | | |
| `products.*`, `prices.manage` | ✓ | ✓ | view | view | |
| `customers.*` | ✓ | ✓ | ✓ | view | view |
| `sales.create`, `sales.complete` | ✓ | ✓ | ✓ | | |
| `sales.discount` | ✓ | ✓ | ✓ | | |
| `invoices.*`, `payments.record` | ✓ | ✓ | view | ✓ | |
| `returns.create` / `returns.approve` | ✓ | ✓ / ✓ | ✓ / | ✓ / | |
| `refunds.issue` | ✓ | ✓ | | ✓ | |
| `deliveries.assign` / `deliveries.update` | ✓ | ✓ / ✓ | | | own only |
| `reports.view` | ✓ | ✓ | | ✓ | |

*Draft for review; the exact permission keys are finalised with each module's spec.*

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| ACC-01 | Staff without login | Done |
| ACC-02 | Driver via job title | Done |
| ACC-03 | Staff deletion keeps history | Done |
| ACC-04 | User ↔ staff one-to-one | Done |
| ACC-05 | Exactly one role | Done |
| ACC-06 | Invitation sets password | Done |
| ACC-07 | Only active users log in | Done |
| ACC-08 | Same error message, throttled | Done |
| ACC-09 | Password reset within own business | Planned |
| ACC-10 | Disabling ends access now | Done |
| ACC-11 | Fixed permission list | Done |
| ACC-12 | Seeded roles, Admin protected | In progress |
| ACC-13 | Custom roles | Planned |
| ACC-14 | Effective permissions formula | Done |
| ACC-15 | Revoke wins, one row per permission | Done |
| ACC-16 | Check permissions, not roles | Done |
| ACC-17 | Grants/revokes audited | Done |
| ACC-18 | Delegable access, no self-escalation, last Admin kept | Done |
| ACC-19 | Backend enforces, frontend displays | Done |

## Open questions
- Can a driver see only their own deliveries, or all deliveries for the day? (affects `deliveries.view` vs `deliveries.view_own`)
- ~~Should Managers be allowed to grant permissions?~~ Decided: Admin by default, delegable via `users.manage`/`roles.manage`; you can only give out permissions you have (ACC-18).
- Invitation expiry: 72 hours?
