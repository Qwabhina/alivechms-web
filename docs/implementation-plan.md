# OneChurch implementation plan

Start with the MariaDB schema in alive_chms.sql, the local seeded database and the currently deployed frontend. Record the baseline before each phase. Keep schema changes additive until both old and new deployments have passed the same tests. Work on one phase per reviewable change set.

## 1. Database compatibility and query correctness

* Snapshot the seeded database outside the document root. Compare event, attendance, fiscal year, group, budget, role and delivery queries with actual columns and foreign keys. Preserve soft deletion and historical attendance.
* Add a repeatable migration and update the clean-install dump. Make list counts use exactly the same predicates as their data. Resolve communications via normalized channels and phones. Reuse the existing permission routine.
* Gate on event list/detail/date boundaries, reversible attendance and deletion, filtered groups, expense lists and stats, both budget reports, permission parity and recipient selection with no dispatch. Recheck working member, dashboard and contribution paths. Keep the backup until the next successful restore exercise.

## 2. API responses, validation and session lifecycle

* Centralize JSON exception handling before dispatch. Log details locally, remove output-producing warnings, and return correct 4xx and 5xx status codes. Align the two PHP validators on missing, nullable, zero, false and required values. Give one layer ownership of each transaction.
* Separate sign-in limits from normal authenticated traffic. Verify refresh, logout and expiry without changing unrelated sessions. Define one pagination contract and migrate clients with compatibility tests.
* Gate on family creation with and without head_id, invalid IDs, duplicate records, failed writes with no partial rows, valid JSON on errors, and logout after ordinary navigation.

## 3. Finance and reconciliation

* Establish explicit branch, fiscal year and date filters shared by lists, totals, reports and exports. Clarify all-branch versus active-branch access. Retain historical reporting. Use decimal or minor-unit arithmetic. Implement search and sorting, return member and reference fields, and correct the expense client response mapping.
* Make restoration and approval transitions conditional and auditable. Reconcile pledges and avoid counting linked contributions twice.
* Gate on unequal branch fixtures plus the demo baseline per branch of 60 contributions worth 8,295 GHS, 12 approved expenses worth 3,210 and net 5,085. Test pending and rejected records, deleted rows, empty searches, pagination and repeated restores.

## 4. Navigation and Vue integration

* Use named routes for families, groups, events and branches. Align detail parameters, date fields, group counts, list rows and member dashboard cards. Show request failures separately from empty states. Correct nullable sort handlers and finish selected-record export.
* Gate on Vue type-check and production build to a temporary directory. Test desktop and mobile navigation, reload, back, stale requests, blank forms, filters and downloaded file contents. Preserve the prior public build until smoke tests pass.

## 5. Users, roles and module access

* Reconcile user, permission, document and visitor routes with actual handlers. Review authorization and branch policies before enabling each route. Add limited test roles to an isolated database. Invalidate permission caches on assignments and revocations.
* Gate on administrator and scoped accounts, denied operations with no side effects, active/inactive roles, session revocation, branch isolation and a usable permissions matrix.

## 6. End-to-end workflows

* Test member and household registration, transfers, groups, visitors, volunteers, events and check-in, budget approvals, pledges, receipts, reporting and settings. Use marked fixtures, fake delivery adapters and temporary upload storage.
* For every workflow verify creation, readback, edit, rejected inputs, deletion or reversal, history and cleanup. Reconcile row counts after each suite. Keep external delivery and real payment gateways disabled.

## 7. Automated regression coverage

* Carry focused tests forward from every phase. Repair legacy PHPUnit imports and bootstrap isolation. Import the schema and routines into an ephemeral MariaDB instance in CI, seed twice, run repository and HTTP tests, then Vue component and browser smoke tests.
* Require green lint, type checks, builds and tests on a clean checkout. Publish redacted failure artifacts. Record pre-existing failures separately and prevent new ones.

## 8. Recovery and release

* Start with a manual pre-change backup in phase 1. Agree recovery time and acceptable data loss with the operator. Schedule encrypted off-host database and upload backups with retention, failure alerts and restricted access. Include routines, triggers and views. Protect configuration separately.
* Restore into a fresh instance and verify logins, permissions, file links, counts and financial totals. Record the actual restore time. Release only after a successful drill and staging smoke tests.

## Change control

Use the seeded development instance only for known fixtures. Run write assertions inside rollback-only transactions or on a disposable copy. Never run an outbound worker during regression tests. Capture exact failing routes and expected results. Roll back application changes first, retain additive columns for compatibility, and restore a verified snapshot into a separate database if recovery is needed. Never overwrite newer data during rollback.
