# Personal Money Management (PMM)

Private, multi-account personal finance web application (Laravel 13, PHP 8.5, MariaDB 10.11, Bootstrap 5.3, Vanilla JS).

## Branches

- `main` — approved releases only; merged manually by the Project Owner.
- `development` — integration branch for approved phase work.
- `phase-N` — work for each authorised phase, merged into `development` after approval.

## Phase 4 status — awaiting local runtime verification

Phase 4 adds the application foundation. The Laravel framework skeleton, `vendor/` and `composer.lock` are **not** in this branch. They could not be downloaded in the build environment, and nothing here was fabricated. You add them on your own machine with the official Laravel 13 skeleton (step 3 below), which also produces the genuine `composer.lock`.

| Area | What is in the branch | Verified in the build environment |
|---|---|---|
| Migrations | 67 files: 64 approved tables, 21 triggers, 4 procedures, 2 views, 3 sequences | Equivalent SQL of the same definitions compared with the approved Phase 3 schema: **identical** (1,590 objects). The Laravel run itself is **not yet verified**. |
| Reference seeders | Roles, the 184-key catalogue, role permissions, payment methods, 7 settings | Data generated from the same source as the Phase 3 seed. **Not run in Laravel.** |
| Models | 51 Eloquent models with ownership, append-only history, casts and relations | `php -l` only |
| Authorization | `PermissionService`, `permission:` and `workspace.admin` middleware, `OwnedRecordPolicy` | `php -l` only |
| Blade | 57 Blade components (3 of them layouts), start page, 6 error pages, local component gallery | **Not rendered** (requires Laravel) |
| Front end | Vite 8, Bootstrap 5.3.9, Bootstrap Icons, Chart.js 4, self-hosted Inter, design tokens | `npm install`, `npm run build` and `npm run lint` pass |
| Phase 3 SQL regression | `database/sql/tests/run.sh` | 189 / 189 pass on MariaDB 10.11.14 |
| PHPUnit | 5 unit + 8 feature test classes | Unit expectations sanity-checked without PHPUnit. **The PHPUnit suite has not been run.** |

## Local setup on Windows 11 + XAMPP

Run the commands in **PowerShell**, unless the step says **Git Bash**. Replace anything in `<angle brackets>` with your own values. Stop and report the output if any check fails. Do not work around a failed check.

### 1. Check the tools

```powershell
php -v                                   # must be PHP 8.5.x
php -m                                   # must list: pdo_mysql, mbstring, openssl, fileinfo, intl, bcmath, ctype, tokenizer, xml, curl, zip
composer -V                              # Composer 2.8 or later
node -v                                  # Node 22.12 or later (Vite 8)
npm -v
C:\xampp\mysql\bin\mysql.exe --version   # the server must be MariaDB 10.11 or later
```

You also need **GitHub Desktop**, signed in to the account that owns the repository. Step 10 also needs **Git Bash**. GitHub Desktop does not include Git Bash, so install [Git for Windows](https://git-scm.com/download/win) if Git Bash is not already on your PC.

Make sure that `php -v` reports the PHP you expect. XAMPP's own PHP may be a different version from the one on your PATH. Check the database server version after connecting: `SELECT VERSION();`.

### 2. Get the branch (GitHub Desktop)

1. **File → Clone repository → URL**.
2. URL: `https://github.com/pavanvasoya08/Personal-Money-Management-Tool.git`
3. Local path: `C:\xampp\htdocs\pmm`. The rest of this guide assumes this path. If you choose another one, use it in place of `C:\xampp\htdocs\pmm`.
4. Click **Clone**.
5. Click **Current branch** at the top, then select **phase-4**. If it is not listed, click **Fetch origin** first.
6. The **Changes** tab must say *No local changes*.

If you already have a clone:

1. Open it in GitHub Desktop.
2. Click **Fetch origin**.
3. Switch **Current branch** to **phase-4**.
4. Click **Pull origin**.

Check that **Current branch** says **phase-4**, never **main**, before every later step.

### 3. Add the official Laravel 13 skeleton (keeps every repository file and the Git history)

The skeleton is created in a separate folder. Only the files this repository does not already have are copied in. `/XC /XN /XO` means an existing file is never overwritten, and `.git` is never touched.

```powershell
cd C:\xampp\htdocs
composer create-project laravel/laravel:^13.0 pmm-skeleton --prefer-dist --no-install --no-scripts

# Remove the skeleton files this project replaces or must not have
Remove-Item -Recurse -Force pmm-skeleton\database\migrations     # its users/cache/jobs migrations conflict with ours
Remove-Item -Force pmm-skeleton\database\database.sqlite -ErrorAction SilentlyContinue
Remove-Item -Force pmm-skeleton\resources\views\welcome.blade.php
Remove-Item -Force pmm-skeleton\resources\js\bootstrap.js
Remove-Item -Force pmm-skeleton\tests\Feature\ExampleTest.php, pmm-skeleton\tests\Unit\ExampleTest.php

robocopy pmm-skeleton pmm /E /XC /XN /XO /XD .git node_modules vendor
# robocopy exit codes 0-7 mean success; 8 or higher is a failure.

cd pmm
```

Check the result in GitHub Desktop's **Changes** tab:

- It should list only **new** files, marked with a green **+**, such as `artisan`, `bootstrap\…`, `config\app.php`, `public\index.php`, `composer.json` and `storage\…`.
- **No file may be marked as modified** (yellow dot) or deleted (red −). If one is, stop and tell me which file.
- Do not commit anything yet.

Adjust `composer.json`. Laravel Sail and Pail are not used, and Pail needs `ext-pcntl`, which Windows does not have. The approved stack pins PHP 8.5.

```powershell
composer remove --dev laravel/sail laravel/pail --no-update
composer require "php:^8.5" --no-update
composer update                          # resolves the real dependencies and writes the genuine composer.lock
composer validate --strict
composer audit
php artisan --version                    # Laravel Framework 13.x
```

Do not use `--ignore-platform-reqs`. If Composer reports a version conflict, stop and send the output.

### 4. Front-end dependencies and assets

```powershell
npm ci                                   # installs exactly what package-lock.json lists
npm run lint
npm run build                            # writes public\build (ignored by Git)
```

### 5. Environment file

```powershell
Copy-Item .env.example .env
php artisan key:generate                 # the key stays in .env only; never commit .env
notepad .env                             # set DB_USERNAME and DB_PASSWORD to YOUR MariaDB account
```

### 6. Create the database

Owner decision: all local work **and all automated tests** use the single database `pmm_development`. There is no separate test database.

Connect with your own MariaDB account. Do not assume `root` with an empty password.

```powershell
C:\xampp\mysql\bin\mysql.exe -u <your_db_user> -p
```

```sql
SELECT VERSION();
CREATE DATABASE pmm_development CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'pmm:disposable-test-database';
-- if it already exists:
ALTER DATABASE pmm_development COMMENT 'pmm:disposable-test-database';
SHOW CREATE DATABASE pmm_development;   -- must show the COMMENT
EXIT;
```

The comment `pmm:disposable-test-database` marks a database as disposable.

- With it, `php artisan test`, `migrate:fresh`, `db:wipe` and `run.sh --target` are allowed on that database.
- Without it, they are all refused.
- **Every `php artisan test` run wipes `pmm_development` and rebuilds it** with the reference data only. Anything you typed into the app by hand is deleted.
- So keep only fictional data in `pmm_development`. Never put this comment on a database that holds real financial data, such as the production database.

The account also needs the `CREATE ROUTINE`, `ALTER ROUTINE`, `TRIGGER` and `CREATE VIEW` privileges. If binary logging is on, creating triggers needs `SUPER` or `log_bin_trust_function_creators = 1`.

### 7. Migrate and seed the development database

```powershell
php artisan config:clear
php artisan migrate                      # non-destructive; builds pmm_development
php artisan db:seed                      # reference data only — no users, no financial data
php artisan migrate:status               # 67 migrations, all "Ran"
php artisan db:seed                      # second run must change nothing
```

### 8. Start the application

```powershell
php artisan serve                        # http://127.0.0.1:8000
```

- `/` shows the start page.
- An unknown URL shows the branded 404 page.
- Sign-in is not part of Phase 4.
- To view every component with fictional data, set `PMM_COMPONENT_GALLERY=true` in `.env` (`APP_ENV=local` only), run `php artisan config:clear`, then open `/_dev/components`.
- Set `PMM_COMPONENT_GALLERY` back to `false` afterwards.

### 9. Automated tests (on `pmm_development`; wipes it)

```powershell
php artisan config:clear                 # cached config must never redirect tests
php artisan test                         # phpunit.xml forces DB_DATABASE=pmm_development and APP_ENV=testing
```

`tests/DatabaseTestCase.php` stops before migrating unless all three of these hold:

- the environment is `testing`
- the database is the one `phpunit.xml` names (`pmm_development`)
- the database carries the disposable marker

After the tests, `pmm_development` holds only the reference data again. The app works as before.

### 10. Schema parity and Phase 3 regression against the Laravel-built schema (Git Bash)

Put your credentials in a client option file **outside the repository**, in a path without spaces, for example `C:\pmm-local\pmm-client.cnf`:

```ini
[client]
user=<your_db_user>
password=<your_db_password>
```

Then, in **Git Bash** from the repository folder:

```bash
export MARIADB="/c/xampp/mysql/bin/mysql.exe --defaults-extra-file=/c/pmm-local/pmm-client.cnf"

# a) Run the 189 Phase 3 assertions on the Laravel-built pmm_development
bash database/sql/tests/run.sh --target pmm_development
#    expected: SQL assertions: 189 / 189 passed;  runner checks failed: 0
```

`run.sh --target` leaves fictional test rows in `pmm_development`. Reset the database afterwards in PowerShell:

```powershell
php artisan migrate:fresh --seed --drop-views
```

**Optional: object-by-object parity check.** This step creates one extra, temporary database (`pmm_schema_test`) from the approved SQL, compares it with `pmm_development`, then deletes it. Skip it if you do not want any other database.

```bash
bash database/sql/tests/run.sh --keep
PMM_DB_USER=<your_db_user> PMM_DB_PASSWORD=<your_db_password> \
  /c/xampp/php/php.exe database/sql/tests/parity.php pmm_schema_test pmm_development
#    expected last line: PARITY: identical
/c/xampp/mysql/bin/mysql.exe --defaults-extra-file=/c/pmm-local/pmm-client.cnf -e "DROP DATABASE pmm_schema_test"
```

Use the PHP 8.5 executable in step b) if XAMPP's `php.exe` is a different version. The parity script needs only `pdo_mysql`.

### 11. Report back

Please send:

- the output of the step 1 version checks
- `composer update` (the last 20 lines)
- `php artisan migrate:status`
- `php artisan test`
- the parity result and the `run.sh --target` summary
- screenshots of `/`, a 404 page and the component gallery at a desktop width and a phone width

If everything passes, commit the skeleton files and `composer.lock` to `phase-4` in GitHub Desktop:

1. Check that **Current branch** is **phase-4**.
2. Open the **Changes** tab.
3. Make sure none of these are listed: `.env`, `vendor\`, `node_modules\`, `public\build\`. The `.gitignore` hides them. If any of them appears, stop and tell me.
4. Make sure `composer.json` and `composer.lock` **are** listed.
5. Summary: `Add official Laravel 13 skeleton files and composer.lock from local install`
6. Click **Commit to phase-4**.
7. Click **Push origin**.

Do not use **Branch → Merge into current branch**, and do not open or merge any pull request into `main`. Merge `phase-4` into `development` only through a pull request.

## Phase 4 local verification checklist

- [ ] PHP 8.5, Composer 2, Node 22.12+ and MariaDB 10.11+ are confirmed
- [ ] `composer update` resolves without `--ignore-platform-reqs`; `composer audit` finds no advisories
- [ ] `npm ci`, `npm run lint` and `npm run build` succeed
- [ ] `php artisan migrate` runs all 67 migrations on `pmm_development`
- [ ] `php artisan db:seed` twice leaves 3 roles, 184 permissions, 478 role permissions, 9 payment methods and 7 settings
- [ ] `SHOW CREATE DATABASE pmm_development` shows the disposable comment
- [ ] `php artisan test` passes (on `pmm_development`)
- [ ] `run.sh --target pmm_development` passes 189 / 189, then `migrate:fresh --seed --drop-views` resets the data
- [ ] Optional: `parity.php pmm_schema_test pmm_development` prints `PARITY: identical`
- [ ] `/` and the error pages render with Inter, design tokens and icons; the browser console has no errors
- [ ] The component gallery looks right at 360 px, 768 px, 1280 px and 1920 px; the sidebar becomes an off-canvas menu on phones
- [ ] Keyboard focus is visible and the skip link works
- [ ] There is no `/register` route (`php artisan route:list`)
- [ ] GitHub Desktop's **Changes** tab never shows `.env`, `vendor`, `node_modules` or `public/build`
