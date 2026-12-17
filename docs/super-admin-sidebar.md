# OneChurch Super Admin navigation

## Branch access and granular permissions

The `reports.dashboard` grant on an active system role gives Super Admin system-wide access. Other users start in their active home branch. A role's additional branches extend only that role's grants. The API resolves current assignments and permissions on each request, so removing a branch assignment or grant takes effect for existing access tokens. Refresh returns users to their home branch if their selected branch was revoked.

For upgrades, back up the database including routines, triggers and views. Apply the earlier migrations for the installed version, then run `C:/xampp/php/php.exe migrations/branch_access.php` before serving the new PHP and frontend. For a clean demo, import `alive_chms.sql` and run the demo seeder with `--commit`. The seeder runs the branch migration. The migration also runs against an empty schema import when provisioning without demo data.

The migration adds a companion `<database>_branch` schema with views and an `active_branch()` function. The migration account needs privileges to create this schema, its views and function, and to change the base schema. The application connection needs its usual base-schema data privileges, data privileges on the companion views, and `EXECUTE` on the companion function. Include the companion schema in database provisioning and restores, or rebuild it by rerunning the migration. Legacy grants map to their replacement actions and no additional branches are assigned during migration. Existing messages, templates and sermons without a branch owner remain available in system scope.

On the seeded local demo, run `C:/xampp/php/php.exe scripts/check-branch-access.php`. The check rolls back fixture writes. `DB_PORT` can point these commands at a separate MariaDB instance. After the migration, rebuild the frontend and refresh existing sessions so the interface loads the active branch and its current permissions.

Verified on MariaDB 10.4.32 against an empty schema, a fresh seeded demo, and a demo seeded with the pre-branch-access code. The migration ran twice on each path. All 30 scoped database checks passed on the seeded databases. The upgrade preserved the checked member, giving, spending, attendance and operations totals and mapped the legacy test role's grants. The 35 authenticated HTTP checks used a separate database account with data privileges and function execution only. They covered home and assigned branch reads, cross-branch read and write denials, per-report grants, and revocation with an existing token.

## Phase 6 delivery and verification · 17 December 2026

- People adds Visitors & Follow-up and Milestones. Record visits, schedule follow-up and link or convert a visitor to a member.
- Groups & Volunteers adds Volunteers for qualifications. Event assignments stay with the event. Events & Attendance adds a dated attendance register.
- Communications adds Messages, Templates and Delivery History. Simulation is the default. Live queuing requires OPERATIONS_LIVE_DELIVERY=true, communications.send and the existing delivery worker for dispatch. Keep live delivery disabled on demo installations.
- Resources adds Documents, Assets, Maintenance and Sermons. Documents support private, branch and church visibility within permission checks. Uploads accept PDF, PNG, JPEG and TXT up to 5 MB. Sermons use media links.

Run `C:/xampp/php/php.exe migrations/operations_permissions.php` to synchronize storage and grants. The demo Administrator has 86 permissions, up from 65. The other three roles retained three grants each.

Run `C:/xampp/php/php.exe scripts/check-operations.php` for transactional workflow checks. The seeded run passed 59 operations checks and the full authenticated regression script passed 90 checks using the current expense baseline described below. No delivery rows remained.

## Phase 5 delivery and verification · 17 December 2026

Reports now includes Membership Report (/reports/membership), Attendance Report (/reports/attendance) and Financial Reports. The dashboard links to each authorized summary. The two new summaries cover all branches and the current calendar month to date plus the previous eleven months. They can differ from the branch-specific dashboard cards.

- Both reports support inclusive date ranges, branch, current membership status, gender and age at the end date. Print and Excel use the applied selection. Exports contain aggregates and counting rules.
- Membership counts non-deleted members registered by the end date. The start date splits new registrations from the earlier cohort. Growth divides new registrations by earlier registrations. The earlier cohort percentage uses current active status. Historical retention cannot be reconstructed from the existing status field. Earlier branch assignments are also unavailable.
- Attendance counts the latest mark per event and member. Present and Late contribute one visit. Repeat attendees visited at least two events. Explicit Absent marks count separately. Branch is the event branch. Unmarked events, future events, deleted events and deleted members are excluded. Overall unique counts deduplicate across branches.

### Permissions and checks

After earlier migrations run `C:/xampp/php/php.exe migrations/analytics_permissions.php` and refresh sign-ins. Dashboard & Reports contains reports.membership and reports.attendance alongside the two existing permissions. Each new grant permits cross-branch aggregate viewing, printing and Excel export for one report. The migration grants these to active system roles with reports.super_admin on initial creation. The demo catalog now contains 65 permissions.

Run the existing PHP checks plus `C:/xampp/php/php.exe scripts/check-analytics.php`, `./scripts/check-phase1-api.ps1`, frontend type checking and Vitest. On the working demo, two December 16 approvals changed spending from GHS 3,210 to GHS 3,844. Set `$env:CHECK_CURRENT_EXPENSES='1'` for that PowerShell session to reconcile expense checks against independent SQL. Leave it unset for the original fresh seed expectations. The analytics suite rolls back temporary status and deletion changes.

The December 17 verification found 48 members, 45 active, four events with attendance, 40 visits and 20 repeat attendees. Selecting a range beginning in 2024 shows the original registration months. Browser verification covered the dashboard, both reports and a combined branch and gender filter. Automated tests generated and reopened both workbook types.

## Phase 4 delivery and verification · 16 December 2026

Finance now contains Contributions, Expenses, Expense Approvals (/finance/approvals), Budgets (/finance/budgets) and Pledges & Payments (/finance/pledges). Financial Reports (/reports/finance) is the first Reports destination. A section with one visible child appears as a single link.

- Expenses use top-level paginated rows, an explicit branch fiscal year, server filters and separate yearly statistics. The pending queue requires both expenses.view and expenses.approve. Only pending requests can be edited, removed or reviewed. A review stores the member, decision, timestamp and comments.
- Budgets start with at least one line. Draft changes recalculate totals. Submission freezes lines. Approval and rejection both produce history. Budget comparisons use only approved expense lines.
- Pledges use the selected branch’s members. Payments reduce outstanding amounts, with automatic fulfillment and an optional one-to-one link to a matching contribution. A standalone payment does not post contribution income. Each workflow uses an active fiscal year, row locks and transactional audit entries.
- Reports cover income, expense budgets versus actuals, expenses, contributions and pledge commitments, and an operating summary. The legacy balance-sheet endpoint maps income and spending to accounting labels. The UI explicitly identifies these as activity figures. A complete balance sheet still requires ledger balances for assets, liabilities and equity.

### Deployment and verification

After earlier migrations run `C:/xampp/php/php.exe migrations/finance_permissions.php`, rebuild the frontend and refresh sign-ins. The demo seed and migration share the catalog. Finance now has 19 permissions out of 63. Existing finances.view roles receive budgets.view and finances.reports on first creation. Only active system roles with reports.super_admin receive all new actions automatically. Grant budgets.create, budgets.edit, budgets.submit and budgets.approve individually. Pending expense editing uses expenses.edit. Assign the corresponding view grants to use each screen.

Run the Phase 3 PHP suites below plus `C:/xampp/php/php.exe scripts/check-finance.php`, `./scripts/check-phase1-api.ps1` and frontend type checking, tests and build. The finance suite requires the local demo marker and rolls back all workflow changes. The API suite checks live reads and rejected invalid writes. The seeded Adenta fiscal year has 16 requests, three pending, GHS 8,295 contributed, GHS 3,210 approved spending, GHS 5,085 net income, GHS 20,790 remaining expense budget and GHS 1,545 outstanding pledges.

## Phase 3 delivery and verification · 16 December 2026

Settings contains General Settings, Branches (/settings/branches), Fiscal Years (/settings/fiscal-years) and Reference Data (/settings/lookups). Contributions and Expenses link to the single Fiscal Years screen.

- Branches support contact information, branch codes, time zones, member counts, archiving and restoration. A branch with members, an active fiscal year or a draft cannot be archived. At least one active branch must remain.
- A fiscal year starts as a draft. Draft dates cannot overlap another period for the same branch. Only one year can be active per branch. Close is final. Only unused drafts can be deleted.
- Reference Data covers 19 lists under People, Ministry, Finance, Resources and Communications. Lists expose their applicable status, order, description and option fields. System values are protected. Linked records cannot be deleted through the management screen.
- Management changes and their audit entries share a database transaction. The management screens are system-wide and gated by separate action permissions. Branch-specific financial reporting remains Phase 4 work.

### Permission rollout

For existing installations run the CLI migration after the Phase 1 and 2 grants, using the intended database configuration. Deploy the current PHP classes before running the command. Rebuild and deploy the frontend and refresh existing sessions. Fresh demo seeds use the same permission catalog.

~~~powershell
C:/xampp/php/php.exe migrations/settings_permissions.php
~~~

The migration adds 14 actions and groups all 57 demo permissions. The role editor, matrix and permission list use the same database categories. Settings contains general settings (2), branches (4), fiscal years (6) and reference data (4). The remaining categories are Administration (4), Dashboard & Reports (2), Events & Attendance (4), Finance (13), Groups & Volunteers (4), People (9) and Resources (5).

Active system roles with reports.super_admin receive the new actions. On first creation, finances.view carries forward fiscal-year viewing and settings.edit carries forward legacy fiscal and reference operations. Existing role assignments are retained. Grant the relevant view permission alongside write access to expose a management screen.

### Seeded checks

~~~powershell
C:/xampp/php/php.exe scripts/check-settings.php
C:/xampp/php/php.exe scripts/check-phase1.php
C:/xampp/php/php.exe scripts/check-administration.php
./scripts/check-phase1-api.ps1 -TestTemporarySettings
Set-Location frontend
npm.cmd run type-check
./node_modules/.bin/vitest.cmd run
~~~

The settings checks (41), earlier database checks (18), administration checks (18), authenticated HTTP checks (43) and frontend tests (18) passed. Test writes inside the database checks rolled back. The HTTP option created, edited and removed a unique draft year and document category. Audit events remain and automatic ID counters may advance. The final demo had two branches, four fiscal years, no drafts and three document categories. The fresh seed permission set matched the live catalog.

Browser verification covered desktop and 390-pixel mobile navigation, branch filters, duplicate and overlapping input rejection, payment method options, grouped permissions, both Finance shortcuts and logout. The existing Expenses list discrepancy is still scheduled for Phase 4.

## Phase 2 delivery and verification · 16 December 2026

Administration now contains System Users (/users), Roles & Permissions (/users/roles) and Audit Logs (/admin/audit). The implementation supersedes the original integration gaps below.

| Capability | Scope |
| --- | --- |
| users.manage | System-wide login directory, account activity, grant, reset, activate, deactivate and revoke. Assignments also require roles.manage. Revocation removes credentials and sessions while preserving the member and church roles. |
| roles.manage | Role catalog, editor and permission matrix. System roles and the operator's own assigned roles are protected. Only held permissions can be delegated. |
| audit.view | System-wide audit history filtered by account, action, record and inclusive dates. The view omits raw changes and metadata. |

Apply migrations/admin_access.sql after migrations/super_admin_dashboard.sql before deploying PHP and rebuilding the frontend. The migration grants the two new permissions to active system roles holding both roles.manage and reports.super_admin. Check any custom role mappings separately. Fresh demo seeding includes both permissions. Refresh sessions after migration.

The audit log records successful sign-ins and administrative changes going forward. Existing activity is not backfilled. An account history shows actions by that account. Select a record in Audit Logs to see actions concerning that record.

### Local checks

Run only against the development demo with the original seeded records.

~~~powershell
C:/xampp/php/php.exe scripts/check-phase1.php
C:/xampp/php/php.exe scripts/check-administration.php
./scripts/check-phase1-api.ps1 -TestTemporaryRole
Set-Location frontend
npm.cmd run type-check
./node_modules/.bin/vitest.cmd run
~~~

- 18 read-only regression checks, 18 administration transaction checks, 36 authenticated API checks and 15 frontend tests passed. The TypeScript check and production build passed.
- Account writes and password changes were exercised inside a rolled-back transaction. Automatic ID counters can advance. The optional HTTP test creates and removes its own unique unassigned role. The sign-in and role audit records remain. Final demo counts were one account, four roles and 43 grants, matching the seed catalog.
- Browser checks covered user activity, eligible member search, the protected Administrator matrix, role creation dialog, audit filters, record drill-down, mobile layout, refresh and logout. No other dashboard layouts were implemented.

## Phase 1 delivery and verification · 16 December 2026

The inventory below records the original plan. Phase 1 now exposes 11 canonical destinations. The seeded Administrator received reports.super_admin for the existing branch-scoped overview. This capability controls both Vue and PHP access. Administration navigation uses roles.manage. Existing roles retain their names. No other role received the overview grant.

Apply migrations/super_admin_dashboard.sql before deploying the new PHP and frontend together. On a non-demo installation explicitly select the intended full-access role using @overview_role_id in the same database session. Verify the grant before rollout. Fresh demo seeding collects the new capability automatically. Existing sessions need refreshed permissions.

- Applied the migration twice to the local demo. Administrator increased from 40 to 41 permissions with one overview grant. The other three roles remained unchanged.
- Ran scripts/check-phase1-api.ps1 against the seeded site, including session refresh and logout. Ran the frontend type checker, production build and 12 tests in frontend/src/test/sidebar.spec.ts. Restricted permissions were simulated in router tests.
- Opened all 11 destinations. Verified both dashboard shortcuts, three directory aliases, member create/detail/edit navigation, edit-page reload, keyboard activation while collapsed and drawer navigation at 390px. No record edits were submitted.
- A rapid page sequence initially caused HTTP 429 on session refresh. AuthRoutes now counts authentication separately from ordinary page requests with the same authentication limit. The seeded refresh and browser reload passed after the change.
- Phase 2 still needs the user and permissions APIs. The two Administration pages open but fail to populate users, permissions and the permission matrix.
- Finance follow-up: the Expenses page showed zero records. The fiscal-year API returned 16. ExpenseListView expects nested data.data, whereas ExpenseRoutes uses top-level data and pagination. Reconcile the service, fields and display totals during finance work.

## Scope and evidence

This is the proposed full-access workspace. Finish and verify it before designing dashboards for other roles. This inventory compares the 34 Vue view files, router and aliases, layout, sidebar component, services, PHP dispatcher and 25 route files with the root alive_chms.sql and scripts/seed-demo.php. It describes code coverage. A registered handler or mounted page still needs a seeded workflow test.

## First release

Keep Dashboard first, church operations next, administrative functions last and Sign out fixed in the footer. Use one expandable level. Show a single link when there is only one destination. Keep create, edit, delete, export and record-specific actions on their pages. Keep account preferences in the top bar.

| Order | Section | Existing links to retain | Release condition |
| --- | --- | --- | --- |
| 1 | Dashboard | /dashboard | Treat as the Super Admin overview. Resolve the full-access mapping below. |
| 2 | People | Membership overview /members, Member directory /members/directory, Families /families | Keep both member pages. The overview includes birthdays and anniversaries. |
| 3 | Groups | Group directory /groups | Retain /groups/directory as a bookmark alias. |
| 4 | Events | Event directory /events | Retain /events/directory as a bookmark alias. Keep individual check-in and volunteer assignment on the event. |
| 5 | Finance | Contributions /finance/contributions, Expenses /finance/expenses | Align expense listing with expenses.view and check each action independently. |
| 6 | Administration | System users /users, Roles & permissions /users/roles | Repair API contracts before marking either complete. |
| 7 | Settings | General settings /settings | Withhold Branches and Lookups until routed. Preserve the existing preferences page. |

Of 15 current sidebar destinations excluding logout, 13 have a matching path or alias. Two pairs lead to the same directories. That leaves 11 distinct mounted destinations, including the two administration screens with integration gaps. Do not wire spare ListView files simply to fill the menu.

## Expansion in implementation order

Paths below are proposals. Add a link only with a working screen, matching API, permission checks and test data. Keep the section order above and insert Reports after Finance and the later Communications and Resources sections before Administration.

| Wave | Section and proposed destination | Work required |
| --- | --- | --- |
| 1 | Administration → Audit log /admin/audit | Use audit/search and entity/user histories. Verify pagination, filters and scope. Current handlers use settings.view. |
| 1 | Settings → Branches /settings/branches | Start with branch/all and branch/view. Add separate write handlers and checks before presenting edit controls. |
| 1 | Settings → Reference data /settings/lookups | Organize membership types, milestone types, group types, volunteer roles, contribution types, expense categories and payment methods by module. Keep read-only lists read-only where writes are absent. |
| 1 | Settings → Fiscal years /settings/fiscal-years | Connect FiscalYearRoutes and fiscal-year.service. Verify active period changes and fiscal boundaries. Link from Finance without duplicating the sidebar entry. |
| 2 | Finance → Expense approvals /finance/approvals | Start with a filtered expense queue and drill into the existing detail view. Test pending, approve and reject outcomes. |
| 2 | Finance → Budgets /finance/budgets | Connect budget items, totals and approval history. Review write permissions currently using finances.view. |
| 2 | Finance → Pledges /finance/pledges | Cover pledge records, payments and balances. Add campaigns as a tab once management endpoints exist. |
| 2 | Reports → Financial reports /reports/finance | One report selector for income statement, budget vs actual, expense summary, contribution summary and balance sheet. Verify each against seeded totals by fiscal year and branch. |
| 3 | People → Visitors & follow-up /people/visitors | VisitorRoutes and visitor.service exist. Register and verify dispatch, visits, follow-up and conversion to member. |
| 3 | People → Milestones /people/milestones | Use MilestoneRoutes for member history. Keep membership type assignment on the member record. |
| 3 | Groups → Volunteers /groups/volunteers | Rename section to Groups & volunteers when adding the roster. Separate member qualifications from individual event assignments. |
| 3 | Events → Attendance /events/attendance | Rename section to Events & attendance. Provide an event picker and reuse check-in. Verify single and bulk attendance before offering aggregate history. |
| 3 | Reports → Membership /reports/membership and Attendance /reports/attendance | Define date, status, repeat attendance and branch rules. Reconcile totals with the directories and event records. Delivered in Phase 5. |
| 4 | Communications → Messages, Templates, Delivery history | Communication classes, service and tables exist. Add dispatcher, endpoints and screens. Use simulated delivery for tests. |
| 4 | Resources → Documents | DocumentRoutes and document.service exist. Register dispatch and verify category, upload, download and visibility workflows. |
| 4 | Resources → Assets, Maintenance, Sermons | Schema supports these concepts. Build full workflows before adding links. |

Keep health diagnostics outside the routine sidebar. A HealthRoutes file alone does not establish an admin-facing monitoring module.

## Blockers and navigation rules

1. **Identity.** The seeder grants every collected permission to Administrator. It does not create a separate Super Admin role. Treat Administrator as the full-access test persona for this plan. Establish an explicit Super Admin capability, its branch scope and a migration for existing assignments before restricting the overview. Do not depend on a username, numeric ID or translated role label.
2. **Landing page.** DashboardView and DashboardRoutes use reports.view. That permission alone does not distinguish Super Admin. The guard sends denied routes to /dashboard even when that route is denied. Use an allowed landing route or a clear access-denied page. Keep authorization tests separate from future role-specific layout design.
3. **Administration.** user.service.ts calls user/* without a matching index.php section. role.service.ts requests permission/all and permission/matrix. The permission dispatcher points at RoleRoutes, which lacks those handlers. Align the API and response shapes with both user views. Replace reports.view as the gate for administration with explicit capabilities. Reconcile roles.view, view_roles and roles.manage.
4. **Consistency.** Generate visible links from named route metadata and filter children before rendering parents. AppLayout can currently create empty Finance or User Management sections. Match frontend and backend checks for expenses, group changes and family creation. Preserve server enforcement.
5. **Orientation.** ChSidebarItem compares exact paths. Use a parent navigation key on create, edit, detail and alias routes so the correct section remains highlighted. Point Recent Members → View all to /members/directory. Replace Finance Overview → View all with View contributions until the summary report exists.
6. **Dashboard scope.** Show the active branch and reporting period next to the totals. Offer an all-branches option only after aggregate queries and permissions are verified. Add linked pending approvals, overdue follow-ups and upcoming events once their queues work. Show unavailable data separately from zero.

## Completion gate before other dashboard layouts

- Walk every visible link with the seeded full-access account. Assert the expected page and actual data, including refresh, deep links, historical aliases and browser Back. Catch silent redirects, missing requests and empty parent menus.
- Test expanded, collapsed, keyboard and mobile navigation in light and dark themes. Verify active state on detail screens, long labels, scrolling and logout.
- Exercise create, edit, validation, cancellation and approval flows on disposable fixtures. Compare list, detail and dashboard totals for each branch and fiscal period. Restore fixture state after writes.
- Check loading, empty, error and denied states. Use permission fixtures to verify excluded actions, direct navigation and API decisions without beginning other dashboard designs.
- Record results per destination and resolve failures before marking a wave complete. Keep unfinished modules out of the live sidebar. Start other user dashboard layouts only after the agreed Super Admin scope passes.
