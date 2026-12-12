# Personal Money Management (PMM)

Private, multi-account personal finance web application (Laravel 13, PHP 8.5, MariaDB 10.11, Bootstrap 5.3, Vanilla JS).

## Branches

- `main` — approved releases only; merged manually by the Project Owner.
- `development` — integration branch for approved phase work.
- `phase-N` — work for each authorised phase, merged into `development` after approval.

## Phase 5 status — awaiting local runtime verification

Phase 5 adds authentication, user management, roles and permissions, and workspace security. It was written in a build environment that cannot install Composer packages or run Laravel.

**Verified in the build environment:**

- `php -l` passes on every PHP file.
- `npm run lint` and `npm run build` succeed.
- Phase 3 SQL regression: 189 / 189 pass on MariaDB 10.11.
- The temporary test database bootstrap was checked against MariaDB: it creates, uses and drops `pmm_autotest_*` databases, and it never drops a database without the marker.

**Pending your local run:**

- `composer require laravel/fortify`
- `php artisan test`, including every Phase 5 test
- the screens in a browser
- real email delivery

## Update an existing Phase 4 install to Phase 5 (Windows 11 + XAMPP)

Run these in **PowerShell** from `C:\xampp\htdocs\Personal-Money-Management-Tool`, unless a step says **Git Bash** or **MariaDB**. Do not overwrite `.env` and do not regenerate `APP_KEY`.

### 1. Get the code (GitHub Desktop)

1. Click **Fetch origin**.
2. Set **Current branch** to **phase-5**.
3. Click **Pull origin**.

The **Changes** tab must be empty.

### 2. Install Laravel Fortify

Fortify is the approved package (D-18, U-6): version 1.44.0 or later within 1.x.

```powershell
composer require "laravel/fortify:^1.44"
composer validate --strict
composer audit
composer show laravel/fortify             # must be 1.44.0 or later, 1.x
```

- Do not run `php artisan fortify:install`: PMM ships its own Fortify configuration and actions.
- Do not use `--ignore-platform-reqs`. If Composer reports a conflict, stop and send the output.
- The command changes `composer.json` and `composer.lock`. Commit both on `phase-5` in GitHub Desktop (see step 9).

### 3. Two additions to your `.env` (edit by hand; do not copy over it)

```dotenv
MAIL_MAILER=log
MAIL_LOG_CHANNEL=mail-preview
```

Every email then goes to `storage/logs/mail-preview.log`, your local inbox. It contains sign-in codes and password links meant for the recipient. That file is never committed, and the log mailer must never be used outside local development.

### 4. Take the disposable marker off `pmm_development` (MariaDB)

From Phase 5, tests never use or wipe `pmm_development`. Remove the comment that allowed it:

```powershell
C:\xampp\mysql\bin\mysql.exe -u <your_db_user> -p
```

```sql
ALTER DATABASE pmm_development COMMENT '';
SHOW CREATE DATABASE pmm_development;   -- must show no 'pmm:disposable-test-database' comment
EXIT;
```

`migrate:fresh` and `db:wipe` are then refused on `pmm_development` again.

### 5. Database, assets and caches

```powershell
php artisan config:clear
php artisan migrate                      # Phase 5 adds no migrations: expect "Nothing to migrate"
php artisan db:seed                      # adds the password, lockout, session-timeout and keep-me-signed-in settings; never overwrites existing values
npm ci
npm run build
php artisan route:list --except-vendor   # no /register route
```

### 6. Create the single Super Admin (once)

```powershell
php artisan pmm:install-super-admin
```

1. Enter your full name and email.
2. Open `storage/logs/mail-preview.log`. Find the newest **Welcome** email and open its **Set my password** link in the browser.
3. Set your password.
4. Sign in at `http://127.0.0.1:8000/login`.

Running the command again is refused, because exactly one Super Admin is allowed.

### 7. Run the application

```powershell
php artisan serve                        # terminal 1: http://127.0.0.1:8000
php artisan queue:work                   # terminal 2: informational emails (password changed, new device, notices)
php artisan schedule:work                # terminal 3 (optional): nightly retention job
```

Emails with codes or single-use links are sent immediately, without the queue, so the secret never sits in the jobs table.

### 8. Automated tests

```powershell
php artisan config:clear
php artisan test
```

- Every run creates its own temporary database, `pmm_autotest_<random>`, and drops it when the run ends (`tests/bootstrap.php`).
- You do not create or maintain any test database, and `pmm_development` is never touched.
- The MariaDB account in `.env` needs CREATE and DROP privileges. XAMPP's `root` account has them.

Phase 3 regression, in **Git Bash** from the repository folder:

```bash
export MARIADB="/c/xampp/mysql/bin/mysql.exe --defaults-extra-file=/c/pmm-local/pmm-client.cnf"
bash database/sql/tests/run.sh
#    expected: SQL assertions: 189 / 189 passed;  runner checks failed: 0
```

The script builds its own temporary `pmm_schema_test`, tests it and drops it. Do **not** use `--target pmm_development`: that mode writes fixture rows.

Code style, after Fortify is installed:

```powershell
vendor\bin\pint --test
```

If it reports files, run `vendor\bin\pint` and commit the formatting.

### 9. Commit Fortify and report back

In GitHub Desktop, on **phase-5**:

1. The **Changes** tab must list only `composer.json` and `composer.lock`. It must never show `.env`, `vendor`, `node_modules`, `public/build` or `storage/logs`.
2. Commit them with the summary `Install laravel/fortify`, then click **Push origin**.

Then send:

- the output of `composer require`
- `php artisan test`
- `run.sh`
- `pint --test`
- screenshots of the screens in the checklist below

## Phase 5 manual testing checklist

- [ ] `/login` is the only sign-in page for every account type. There is no sign-up link and no `/register` route.
- [ ] The Super Admin lands on Administration, a Regular User on the personal dashboard, and an Admin with grants on Administration.
- [ ] A wrong password shows a generic message. 5 wrong passwords lock the account for 15 minutes, and the correct password is refused while it is locked.
- [ ] Forgot password shows the same message for known and unknown emails. The link resets the password and signs out every device.
- [ ] Password and security:
  - [ ] change the password
  - [ ] turn on two-step verification (a code arrives in `mail-preview.log`)
  - [ ] sign out and back in, and the code step appears
  - [ ] the code works once
  - [ ] 5 wrong codes stop the code without locking the account
  - [ ] after 1 + 3 codes, "Resend limit reached" appears
- [ ] The Super Admin creates a Regular User and an Admin. The welcome links work, and a new Admin shows exactly 5 default permissions.
- [ ] Admin permissions:
  - [ ] grant a key such as "Unlock user accounts" and the Admin can use it
  - [ ] revoke it and the Admin gets 403
  - [ ] Reserved keys are locked
- [ ] Regular User actions:
  - [ ] deactivate (they are signed out and cannot sign in)
  - [ ] reactivate
  - [ ] unlock
  - [ ] send a reset link
  - [ ] sign out all devices
  - [ ] reset two-step verification (needs your password)
  - [ ] change role
- [ ] The Super Admin edits a Regular User's email or mobile. It is saved directly, and the notices appear in `mail-preview.log`.
- [ ] My profile:
  - [ ] edit details
  - [ ] upload a photo (another user gets 404 on it)
  - [ ] a self-service email change waits for the link sent to the new address
  - [ ] a mobile change waits for the link sent to the registered email
- [ ] Administration log screens never show an IP address, device, attempted email, description or any amount.
- [ ] A Regular User gets 403 on every `/admin` page. The workspace switcher only changes the menu.
- [ ] The layout matches the Phase 2 design at 360, 768, 1280 and 1920 px, with the off-canvas menu on phones and visible keyboard focus.

## First-time setup on a new machine

1. Clone the repository with GitHub Desktop into `C:\xampp\htdocs\Personal-Money-Management-Tool` and switch to `development`, or to the phase branch under review.
2. Install the dependencies and configure the environment:

   ```powershell
   composer install
   npm ci
   npm run build
   Copy-Item .env.example .env
   php artisan key:generate
   ```

3. Set `DB_USERNAME` and `DB_PASSWORD` in `.env`.
4. In MariaDB, create the database **without** a comment:

   ```sql
   CREATE DATABASE pmm_development CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

5. Migrate, seed and create the Super Admin:

   ```powershell
   php artisan migrate
   php artisan db:seed
   php artisan pmm:install-super-admin
   ```

6. Continue from step 7 above.

The account needs the `CREATE ROUTINE`, `ALTER ROUTINE`, `TRIGGER` and `CREATE VIEW` privileges. If binary logging is on, creating triggers needs `SUPER` or `log_bin_trust_function_creators = 1`.
