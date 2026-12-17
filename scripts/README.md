# Local demo data

Import the root alive_chms.sql into an empty development database with the two stored routines and the member trigger. Set APP_ENV=development and the local DB_* values in the project .env. Install the Composer dependencies. Run from the project root in PowerShell 7.

```powershell
Read-Host "Demo admin password" -MaskInput | C:/xampp/php/php.exe scripts/seed-demo.php
Read-Host "Demo admin password" -MaskInput | C:/xampp/php/php.exe scripts/seed-demo.php --commit
```

Use a local-only password of at least 10 characters. The first command rolls back all rows. MariaDB may still advance automatic ID counters during a rehearsal. The second command commits. Sign in as **admin**. The seed derives permissions from literal route and router declarations, assigns them to Administrator, and creates no other login. Other role names are examples without grants.

The CLI script checks for a local development database named alivechms, alive_chms or alivechms_test. It requires empty InnoDB tables on first use and records demo.seed.v1 in migration. A second run skips the seed and does not change the password. There is no reset operation. Use a separate fresh database for repeatable testing.

The two branches each have 60 current-year contributions worth GHS 8,295 and 16 expenses worth GHS 3,800. Of these, 12 approved expenses total GHS 3,210. Expected branch net income is GHS 5,085. Seed dates are relative to the run date in Africa/Accra. Addresses ending in example.invalid and dummy numbers are intentional. Keep delivery services off for demos.

The seed creates fictional data only. Preserve real data separately with verified backups. Never run this script as a recovery tool against a populated database.
