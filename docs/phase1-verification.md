# Phase 1 verification · 14 December 2026

## Deployment order

1. Save a private, restorable dump of the target database including routines, triggers and views. Never store a populated dump in the web root. The committed alive_chms.sql is the schema for new installations.
2. Restore to an isolated MariaDB instance. Apply migrations/phase1_event_compatibility.sql on existing installations. MariaDB DDL implicitly commits. Running the migration twice was verified on the restored copy and the development database. Existing event rows remain visible. Existing attendance rows default to Present.
3. Deploy the PHP changes after the migration. Build the frontend from frontend/ with npm run type-check and npm run build-only -- --outDir <staging-directory>. Copy the generated assets before replacing public/index.html. Keep the old assets until rollback is no longer needed. Most public assets are ignored by Git, so each deployment requires the build.
4. On rollback, restore the previous entry page and PHP files together. Retain the additional columns. Never overwrite newer business data with the pre-change backup.

## Repeating the checks

Use the dataset described in scripts/README.md and run from the repository root with PowerShell 7. The tests assert the original demo values and are not suitable for a real congregation or a manually edited demo.

```powershell
C:/xampp/php/php.exe scripts/check-phase1.php
./scripts/check-phase1-api.ps1
```

The PHP command uses a read-only transaction by default. The API command checks loopback resolution, prompts for the demo password and signs out in a finally block. It updates ordinary login and session metadata. Run one batch at a time because the existing rate limiter shares a request counter.

For write tests restore a separate demo copy named alivechms_phase1_ followed by digits, apply the migration, and supply the copy name. The example assumes a copy ending in 1234 already exists.

```powershell
Read-Host 'Demo admin password' -MaskInput | C:/xampp/php/php.exe scripts/check-phase1.php alivechms_phase1_1234 --login
```

The copy suite rolls back its inserts and edits. Automatic ID sequences may advance. The permission test invalidates and repopulates the local admin permission cache. No SMS or email worker runs.

## Results

| Check | Result |
|---|---|
| Restored database with optional sign-in | 25 passed, including attendance correction, event and membership type lifecycles, permission parity, phone/channel resolution and inactive recipient exclusion |
| Working development database | 17 read-only checks passed |
| Local HTTP | 17 authenticated GET assertions and logout passed |
| Frontend | Vue type check and production build passed. Vite warned about large chunks. |
| Deployed browser | Login, dashboard, reload, directories and logout worked. Eight events appeared, Workshop matched two, 24 families appeared and six groups each showed eight members. |
| Data preservation | After applying the same migration, all 64 non-authentication base tables had matching checksums on the working database and restored copy. Eight events, 40 attendance records, GHS 16,590 in contributions, GHS 6,420 in approved expenses and zero active sessions remained. |
| Clean install | Updated root dump imported into a newly created database. The demo seeder committed and produced eight events and 40 attendance rows. |
| Cleanup | The two disposable databases were removed after validation. The pre-change backup remains outside the document root. |

## Remaining work

Backend tests exercise attendance directly. The Vue attendance submission URL and payload still differ from the PHP route. Membership-type assignment and history routes reference unimplemented methods. These need contract work before release. The expense view, cross-branch finance filters, system user and permission screens, branch settings navigation, visitor and document routing and legacy test suite remain open. No live dispatch, production traffic, mobile layouts, concurrency or exhaustive authorization testing was performed. See implementation-plan.md for phase gates.
