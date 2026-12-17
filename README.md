# Personal Money Management (PMM)

Private, multi-account personal finance web application (Laravel 13, PHP 8.5, MariaDB 10.11, Bootstrap 5.3, Vanilla JS).

## Branches

- `main` — approved releases only; merged manually by the Project Owner.
- `development` — integration branch for approved phase work.
- `phase-N` — work for each authorised phase, merged into `development` after approval.


## Admin role view permissions (17 Dec 2026)

Every Admin now has these five administrative view permissions through the **Admin role** instead of a per-Admin copy: View Regular Users list, View Regular User profile, View Regular User account status, View permitted activity logs, View permitted login history. They show as on and locked ("Every Admin has this through the Admin role") on an Admin's Manage permissions page. Everything else in Administration is still granted per Admin by the Super Admin; Reserved permissions stay with the Super Admin only.

After pulling, run `php artisan migrate`: it adds the five keys to the Admin role and removes each Admin's per-Admin copies (one audit entry per Admin, event `admin.permissions_moved_to_role`). An Admin from whom the Super Admin had removed one of these five gets it back through the role.

**Roles for Admins (17 Dec 2026).** Some Admins can do administration work only, while others also manage their own finances:

1. As Super Admin, open **Administration → Roles → Role for Admins**.
2. Name it (for example "Administration only") and leave every workspace module unticked. Or tick the modules those Admins should have.
3. Choose that role when you create an Admin, or on an existing Admin under **Edit profile** or **Change role**.

An Admin on such a role sees no "My finances" switcher, can't open the personal pages and lands on Administration. The system Admin role keeps every module, so Admins on it still manage their finances. Every role for Admins carries the five view permissions; everything else in Administration is still granted per Admin. Only the Super Admin can create, change, delete or assign roles for Admins. An Admin with role permissions can still manage User roles.

## Design canvas applied — awaiting local runtime verification

On 17 Dec 2026 the owner approved the design canvas ("Money Manager UI directions": desktop look A, phone look C, every page) and asked for it on the whole app, with what the canvas does not show removed. Owner's choices: the whole app; remove the old style and the extra parts (old CSS, the dashboard's lifetime sections, extra cards); keep every page and feature, including Note categories and Help categories. This is on branch `product-review`.

**Changed to match the canvas:**

- **Shell:** the sidebar has text links only (no icons) and a "₹" brand mark. It no longer collapses to icons on desktop; below 992px it is still a drawer. The top bar has search, Add, notifications and the account menu. The header Help icon and the page footer are gone. On phones the tab bar has text labels, and "Bills" is active on every Bills-and-repayments page.
- **Look:** `theme.css` is rewritten as one layer of canvas sizes (240px sidebar, 26px titles, 20px-radius cards, 42px buttons, 44px fields, 12px table headings, pill tabs and badges, 18px checkboxes, 40 × 22px switches). The earlier reference look and the Calm overrides on top of it are removed. Unused rules are removed from `components.css` (collapsed sidebar, footer, the prototype calendar, settings shell, matrix, help hero and other classes no page uses).
- **Stat cards:** no icons. The figure is green for income, red for expense and amber for warnings.
- **Page header:** the contextual "Help" button is removed (Help & Guides stays in the sidebar). `config/pmm-help.php` and `HelpLibrary::forRoute()` are removed with it.
- **Dashboard:** the lifetime cards, the lifetime chart, expenses by payment method, current financial position, lifetime totals, recent notifications, recent activity and the privacy line under them are removed. The controller no longer loads them. `LifetimeFigures` stays, because the Annual review uses it.
- **Admin dashboard:** four cards (Users with this month's joiners, Signed in today, Failed sign-ins today, Locked accounts), then "Latest activity" and "Needs attention" (locked accounts and accounts waiting for password setup). The 7-day event counts and "Your administrative permissions" are removed, and so is `LogQueries::summary()`.
- **Extra cards removed:** Accounts "Active accounts", Calendar and Reports "Pending entries", Budget "Used", Goal "Still to save".
- **Sign-in pages:** the blue panel is on the left with the brand and "All your money, in one calm place."; the form is on the right.

**Kept on purpose** (these are features or records, not layout): every page, form and action (Pay an installment, Prepay, Write off, Record repayment…), schedules, histories, report breakdowns, table columns, empty states and the financial-privacy notice in Administration.

**Tests changed:** `DashboardReportingTest` (the dashboard no longer shows the lifetime sections; the service figures are still checked), `ActivityLogsTest` (the admin dashboard shows "Latest activity" and "Needs attention"), `ProductReviewTest` (no page-header Help link).

**Your local check:** pull `product-review`, run `npm run build`, `php artisan view:clear`, `php artisan config:clear`, then `php artisan test`. Open the Dashboard, Transactions, Admin dashboard and Sign in on a computer and on a phone and compare them with the canvas.

## Product review improvements — awaiting local runtime verification

The owner approved every recommendation of the product review (16 Dec 2026). This work is on branch `product-review`, which was created from `phase-15` because it builds on Global Search, the Transactions export and the PWA. Its PR goes to `development` after PR #17.

**Fixes and accessibility**

- **UX-001:** the Type filter now shows "Loan / EMI out" and "Loan / EMI in" instead of the raw values.
- **PEN-002:** removed the old "Attachments arrive in a later phase" and "Bill reminders come in a later phase" texts.
- **ACC-001:** focus is now a 2px outline, clearly visible for keyboard users.
- **ACC-002:** the primary colour is darker (`#1a66d1`, 5.4:1 with white text; the old colour was 3.6:1).
- **ACC-004:** text sizes went up by one step: body 15px, tables 14px, captions 13px.
- **UX-010:** the search box and the search icon no longer both appear on tablets.
- **ACC-003:** needed no change; the sidebar already set `aria-current`.

**Daily use**

- **UX-002:** "Pay bill" and "Load card" open the transfer with the card already chosen.
- **UX-003:** a **+ Add** menu (Expense, Income, Transfer) in the header of every page.
- **UX-004:** the transaction form's account, category, payee and method lists get a search box from 5 options. Lists of 9 or more already had one.
- **UX-007:** the dashboard's "to confirm", "to pay", "due" and "overdue" badges open their lists.
- **UX-008:** active filters show as removable chips on Transactions (reusable `<x-table.active-filters>`).
- **UX-012:** a warning before leaving the account, card, transaction, budget, goal, loan, EMI, subscription, recurring and note forms with unsaved changes.
- **UX-014:** a completed transaction's page says what it did, for example "Took ₹500.00 out of HDFC. It counts as an expense for May 2026."
- **MOB-001:** needed no change; the Save bar was already sticky.

**Dashboard, navigation and Help**

- **UX-005:** a **Start here** card until an account and a first transaction exist. Nothing is stored; it is worked out from your records.
- **UX-006:** this month's income, expenses and savings at the top, then "Waiting and coming up", then the lifetime figures (MRD Part 13 kept).
- **SIM-002:** the detailed position and the lifetime totals are moved lower.
- **UX-009:** new sidebar: Overview · Money · Bills and repayments · Planning · Reports · Records · Setup · Support.
- **SIM-001:** one **Reports** entry; its five pages (Smart reports, Expense analytics, Month-to-month, Annual review, Snapshots) share a tab strip.
- **HELP-001:** 8 new guides (21 in all): First steps; Credit cards; Reconciliation; Net worth; Financial calendar; Search and installing the app; Password, sign-in codes and security; Glossary.
- **HELP-002:** contextual Help links on about 45 more pages (removed again on 17 Dec 2026 with the design canvas).
- **UX-013:** a (?) with the plain meaning next to the main money terms (`<x-term>`, `App\View\Terms`).

**Features**

- **MIS-001, tags on transactions:**
  - A Tags field on the transaction form; tags show on the detail page.
  - A Tag filter (the export follows it) and a Tags column in the Transactions export.
  - A **Tags** page under Setup: rename, Recycle Bin, restore and permanent delete.
  - Uses the `categories.*` keys ("Categories and tags"). Tags never change balances or totals.
  - Permanently deleting a transaction removes its tag links.
- **UX-011:** a credit card shows its next payment due date and the days left. The optional "spent since the last statement" figure was not built: its calculation rule is not approved.
- **NEW-001:** a "Balance after" column on Transactions. It shows only when the list is filtered to one account and sorted by date, newest first, with no other filter. It uses the same rule as the balance.
- **NEW-002, CSV import (Transactions → Import CSV):**
  - Steps: upload, choose columns, review, save.
  - Every row starts unticked. A possible duplicate needs a second "Save it anyway" tick.
  - Each row is saved through the normal transaction rules.
  - Money into a card is not imported. The file is never stored.

**Technical**

- **TECH-001:** `laravel/fortify` `^1.44` and `barryvdh/laravel-dompdf` `^3.1.2`, so patch releases can install. Run `composer update --lock` once.
- **TECH-002:** the user's timezone is read only through `Clock::timezone`.
- **TECH-003:** measured with 20,000 transactions: about 190 ms with 5,000 matches, 3 ms for an exact reference, 20 ms with no match. No FULLTEXT change.
- **TECH-004:** `.github/workflows/tests.yml` runs Pint, lint, build, the tests and both audits on every PR. It uses a throwaway MariaDB container and no secrets.

**Not changed:** no migrations, no new permission keys, no new dependencies.

**Verified in the build environment:**

- `php -l` passes; 194 Blade templates compile; Pint, lint and build pass.
- MariaDB harness 19 of 19:
  - tags on create and update, the filter, rename, the bin, restore and permanent delete
  - search and export with tags
  - running balance equal to BalanceService on 30 rows
  - the import save path, duplicates, category kind and another user's account
- The Phase 13–15 harnesses still pass.
- PHP checks of the CSV parser and the due-date maths.

**Pending your local run:**

- `php artisan test` (new: `tests/Feature/Review/ProductReviewTest.php`; `HelpCenterTest` now expects 21 guides)
- `php artisan pmm:help-guides` (adds the 8 new guides)
- `composer update --lock`

**Checklist:**

1. On any page, **+ Add** → Expense opens the form.
2. On a card, **Pay bill**: the card is already chosen.
3. Add tags "trip, office" to a transaction, then:
   - open it and click a tag: the list is filtered
   - **Setup → Tags**: rename, delete and restore
4. Filter Transactions by one bank account: the **Balance after** column ends at the account's balance.
5. **Import CSV** with a small bank CSV:
   - choose the columns, tick a few rows, then save
   - only the ticked rows are saved
6. New user: the dashboard shows **Start here**. After an account and one transaction, it is gone.
7. Tab through a form: the focus outline is clearly visible.
8. **Reports** in the sidebar opens with tabs.

## Phase 15 status — awaiting local runtime verification

Phase 15 is **Final Application Testing, Financial Accuracy Audit, Security Audit, Bug Fixing, Code Quality & Performance**. It also builds the three approved missing items: **PWA** (MRD Part 31), **Global Search** (MRD Part 26) and **direct export from the Transactions page**. Production deployment is not part of this phase. D-03, D-19 and OM-02 stay deferred.

**Added:**

- **Security headers** (`App\Http\Middleware\PrivateResponses`, on every web response):
  - Pages of a signed-in user are sent with `Cache-Control: no-store`. After you sign out, the Back button cannot show a financial page again. File downloads keep their own headers.
  - Signing out sends `Clear-Site-Data: "cache", "storage"`, which empties the browser's copy of this site, including the PWA cache and browser storage (for example the remembered sidebar state).
  - `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff` and `Referrer-Policy: same-origin`.
- **Global Search** (`/my/search`, `search.view`; the header search box):
  - Searches your own records that are not deleted: transactions, accounts, cards, payees, categories, lending and borrowing, EMI plans, subscriptions, recurring rules, budgets, goals, notes, documents and reminders.
  - It also searches the Help guides you may read.
  - Each module is searched only if you hold its view key. Matches are counted per module, with the first five shown and a "See all" link.
  - A full reference (for example `TXN-000012`) finds exactly that record.
  - Records in the Recycle Bin and other users' records are never searched, Super Admin included.
  - Limited to 60 searches a minute.
- **Transactions export:** the Transactions list has an **Export** control (CSV, Excel or PDF, `transactions.export`).
  - The file holds exactly the rows the list shows with its current filters (search, type, status, account or card, category, payee, method, dates, amounts), newest first.
  - It also has totals of completed transactions by type.
  - The list and the export share one filter service (`App\Services\Finance\TransactionFilters`). Only checked filter values are stored with the export, never ids from the browser beyond your own records.
- **PWA** (MRD Part 31):
  - `public/sw.js` caches only static files: build assets, icons, the manifest and `offline.html`.
  - Pages, forms, exports, downloads and previews always go to the network and are never stored on the device.
  - Without a connection, a static "You are offline" page is shown. Nothing is queued or synced offline. There are no push notifications.
  - When a new version is installed, a small notice offers **Reload** or **Later**. Nothing reloads by itself.
  - The manifest gains an `id` and a 180×180 Apple touch icon.
  - The browser registers the service worker only over HTTPS or on `localhost`/`127.0.0.1`.
- **Regression tests:** `tests/Feature/Regression/FinancialScenariosTest.php`, scenarios A–T. They cover:
  - balances, pending, failed and cancelled entries, and edits
  - Recycle Bin delete and restore
  - credit card spend and payment, card refunds, splits, refunds by month and the refund limit
  - transfers, the timezone month boundary and net worth
  - the export matching the list and the totals, export parameter filtering and ownership
  - Global Search scope, exact decimals, other users' transactions (404), and the security headers
- `npm run lint` now also checks `public/sw.js`.

**No migrations, no permission-key changes and no new dependencies.**

**Audit findings:**

- Raw HTML output is only the purified note and Help bodies.
- Raw SQL uses internal constants only, sort keys are whitelisted, and no mass assignment from request data was found.
- `npm audit` reports 1 low advisory: Quill 2.0.3, XSS through its HTML export. The app does not use that export, and saved HTML is cleaned by HTMLPurifier on the server.

**Verified in the build environment:**

- `php -l` passes; all 186 Blade templates compile; `pint --test`, `npm run lint` and `npm run build` pass.
- MariaDB harness, 14 of 14: search scope (own rows only; deleted and other users' rows hidden, including by exact reference), the permission gate, LIKE wildcards escaped, filter normalisation and the date range, export parameter whitelisting, and export rows and totals.
- Headless Chrome against a mock server: the service worker caches only static files; a no-store private page is never cached; the offline page appears without a connection; the update notice appears and **Reload** switches to the new cache and removes the old one.

**Pending your local run:** `php artisan test` (new: `FinancialScenariosTest`), then the checklist below. Not measured here: real page timings, and real browsers on phones.

## Update a Phase 14 install to Phase 15 (Windows 11 + XAMPP)

```powershell
# GitHub Desktop: fetch, switch to phase-15, pull. Then in the repository folder:
npm run build
php artisan optimize:clear
php artisan test
vendor\bin\pint --test
composer audit
npm audit
```

## Phase 15 manual testing checklist

1. **Back after sign-out.** Open a few pages, sign out, then press Back. You get the sign-in page, not your data.
2. **Headers.** In DevTools → Network, any `/my/...` page shows `Cache-Control: no-store, private, max-age=0`. The logout request shows `Clear-Site-Data`.
3. **Global Search.** Type a payee, an account name or a description in the header box:
   - Results are grouped by module, and each item opens the record.
   - A full reference such as `TXN-000005` finds exactly that record.
   - A deleted record does not appear.
   - Signed in as another user, none of the first user's results appear.
4. **Transactions export.** On Transactions, filter by type Expense and a month, then **Export → CSV**:
   - Under Exports, download the file. It has the same rows as the list, plus totals by type.
   - Try Excel and PDF.
5. **PWA install.** Open `http://localhost:8000` in Chrome or Edge, then use **Install app** in the address bar. The app opens in its own window with the PMM icon.
6. **Offline.** DevTools → Application → Service Workers shows `sw.js` running. Tick **Offline** and open any page: "You are offline". Untick it and **Try again**.
7. **Cache contents.** DevTools → Application → Cache Storage → `pmm-static-v2` lists build files, icons, the manifest and `offline.html` only, with no `/my/` pages.
8. **Update notice.** Change `VERSION` in `public/sw.js` to `pmm-static-v3` (locally only, then undo it), and reload. The notice shows; **Later** hides it, and **Reload** loads the new version.

## Phase 14 status — merged into development (PR #16)

Phase 14 follows the approved roadmap (MRD Part 34): **Activity Logs, Recycle Bin & Data Integrity**. The Phase 14 prompt itself says to follow the roadmap where they differ. Its Help Center part was built in Phase 13. PWA is Phase 15 in the roadmap. Settings and preferences already exist and were not rebuilt.

**Added:**

- **Central Recycle Bin** (`/my/recycle-bin`, `recycle_bin.*`; MRD Part 25):
  - One list of your own deleted records from 18 kinds of record: transactions, accounts, cards, banks, payees, categories, budgets, goals, loans, EMI plans, subscriptions, recurring rules, reconciliations, What If scenarios, notes, note categories, documents and custom reminders.
  - Each row shows its type, reference, deleted date, and the date it is deleted permanently, with the days left.
  - Search, module filter, deleted-date range, sorting and pagination.
  - Restore or delete permanently, one by one, selected, or "Select all N records". Empty Recycle Bin. Bulk permanent deletion and Empty both need the typed word DELETE.
  - Every action calls the module's own restore or permanent deletion, with its dependency rules, balance recalculation, correction-history redaction, D-20 snapshot line removal, export discarding and file and link removal.
  - Restoring restores the records a record depends on first. A record that cannot come back is listed with the module's reason, and the others still go ahead.
  - The entries of a loan, EMI plan, subscription or goal are not listed separately; they come back and go with their parent.
  - Nobody sees or acts on another user's bin, Super Admin included. The bin needs `recycle_bin.*` and the module's own key.
- **60-day purge:** `pmm:purge-recycle-bin` runs daily at 01:45 (`--dry-run` only counts).
  - It deletes records that went to the bin more than 60 days ago, through the same permanent deletion.
  - A record still used by a deleted record that has not expired is retried at the next run.
  - Each run that deleted or skipped anything writes `recycle_bin.purged` to the audit log, with counts.
- **My Activity Log** (`/account/activity`):
  - Filters for area, result, date range and search.
  - Each row shows the fields that changed (values are never stored, as approved), and the IP address and device you acted from (owner only).
  - Export as CSV, Excel or PDF with `my_activity.export`.
- **Administrators' logs:**
  - Activity, login history and audit screens gain event and date-range filters.
  - The activity and audit logs can be exported (`admin.activity.export`, `admin.audit.export`). Exports keep the approved fields only, and are audited.
  - The admin dashboard gains a "User activity and security, last 7 days" panel: event counts with links to the filtered list.
  - Document downloads now reach the activity view as event "Documents downloaded" with safe reference "document.pdf" (never the title or filename).
- **Data integrity:** `pmm:check-integrity` is a read-only report, with exit code 1 when something is found. It checks:
  - live records that use a deleted account, card, category or bank
  - note links, attachments and tags whose target no longer exists
  - reference counters behind the references in use
  - goals whose saved amount differs from their entries
  - attachments whose file is missing

  Balances keep their own check (`pmm:verify-balances --dry-run`).
- **Account deletion:** it no longer stops when the user has snapshots, What If scenarios or exports. These are now deleted with the account, including snapshot revision history, through the user-deletion purge flag.
- **Help:** two more starter guides, "Recycle Bin" and "Activity log and sign-in history", added by `php artisan pmm:help-guides`. The Help button now also appears on those pages.

**No migrations and no new dependencies.**

**Verified in the build environment:**

- `php -l` passes; Blade templates compile; `pint --test`, `npm run lint` and `npm run build` pass.
- MariaDB harness: the Recycle Bin list, filters and search; restore with a partial failure; the 60-day boundary (59 days kept, 60 days and 1 minute purged, history redacted); dry run; other users' keys refused.
- MariaDB harness: log filters and scoping (an Admin sees Regular Users only); the three new export types build, and audit exports are logged.

**Pending your local run:** `php artisan test` (new: `RecycleBinTest`, `ActivityLogsTest`; `AccountActionsTest` updated), then the checklist below.

## Update a Phase 13 install to Phase 14 (Windows 11 + XAMPP)

```powershell
# GitHub Desktop: fetch, switch to phase-14, pull. Then in the repository folder:
npm run build
php artisan optimize:clear
php artisan pmm:help-guides
php artisan schedule:list
php artisan pmm:purge-recycle-bin --dry-run
php artisan pmm:check-integrity
php artisan test
vendor\bin\pint --test
```

`schedule:list` should show `pmm:purge-recycle-bin` daily at 01:45. The dry run only counts. `check-integrity` only reports.

## Phase 14 manual testing checklist

1. **Recycle Bin list.** Delete a transaction, a note and a payee, then open **Recycle Bin**. All three are listed with "Deleted permanently on" about 60 days ahead. Try the module filter, search and the date filter.
2. **Restore.** Delete an account (after deleting its transactions), then try:
   - Restore only one transaction: you get the message that its account is still deleted.
   - Select the account and the transaction, then **Restore**: both come back and the balance is right.
3. **Permanent deletion.** Select two records and choose **Delete permanently**. The button stays off until you type DELETE. Then:
   - Add a new transaction: its reference number is higher, never reused.
   - Use **Select all N records** with more than one page of records.
4. **Empty Recycle Bin** needs DELETE, and the bin is then empty.
5. **Loan entries.** Delete a loan: only the loan is listed, and restoring it brings back its entries.
6. **My activity** (My account → My activity): filter by area, result and dates; see "Changed: …" and the IP address and device; Export → the file is under Exports.
7. **Admin:**
   - As Super Admin, Administration → Activity: filter by event and dates, and Export.
   - Audit: filter, and Export.
   - The dashboard shows the last-7-days panel.
   - Download a document as a user: the activity list shows "Documents downloaded · document.pdf", never the filename.
8. **Admin restrictions.** As an Admin without export grants: no Export button; the activity list shows Regular Users only.
9. **Account deletion.** Delete a test user who has a snapshot: the account is removed (before, it was blocked).
10. **Privacy.** Another user, an Admin or the Super Admin sees nothing of the first user's Recycle Bin or activity.

## Phase 13 status — merged into development

Phase 13 is **Notes, Documents, Reminders & Help Center**, as set by the approved roadmap (MRD Part 34). The owner confirmed this on 16 Dec 2026. The Phase 13 prompt asked for Financial Reports, Monthly Snapshots, the Annual Review, Global Search and Export Management, but reports and the annual review were built in Phase 11 and snapshots in Phase 12.

**Added:**

- **Personal Finance Notes** (`/my/notes`, `notes.*`; MRD Part 20):
  - Rich text in the Quill 2.0.3 editor, cleaned on the server with HTML Purifier (D-18) before it is stored, with a plain-text copy for search.
  - Categories (`/my/notes/categories`), tags (comma-separated, matched ignoring case), pin to top, search, created and updated times.
  - Links to your transactions, goals, loans, EMI plans and accounts by reference, and an "Add note" button on those pages.
  - Recycle Bin. Permanent deletion removes the note's links, tags and attached files. The activity log names the changed fields, never the text.
- **Attachments and Financial Documents** (`/my/documents`, `documents.*`; MRD Parts 14 and 22):
  - PDF, JPEG, PNG and WebP only, checked from the file's content, not its name. The size limit is a new Application Setting (default 10,240 KB).
  - Files are stored on the private disk under a random name and served only through an ownership-checked download (`nosniff`, always as a download; images may be previewed).
  - Standalone documents, with type and date, form the Financial Documents library. Files can also be attached from the page of a transaction, loan, EMI plan, subscription, account, card, goal or note. A SHA-256 hash is stored and duplicates are pointed out.
  - Downloads are written to your activity log (reference only). Deleting a record permanently also deletes the files attached to it (A1-06).
- **Reminder System** (`/my/reminders`, `reminders.*`; MRD Part 14, A1-07, I-8, D-14). It replaces the Phase 9 interim payment reminders, so there is one engine:
  - Reminders are created automatically for EMI installments, subscription charges, lending and borrowing due dates, credit card bills (from the card's payment due day while there is an outstanding amount) and recurring occurrences. You can also add your own.
  - Stages follow the FCR table, in your timezone: Upcoming (due date − lead days), Due today, then Overdue the day after and every overdue-repeat days. A recurring occurrence gets one reminder on its date (R-2).
  - Each reminder goes to Dashboard Notifications and by email, at most once per reminder, stage, channel and day (`reminder_dispatches`).
  - A reminder stops by itself when the payment is recorded (remaining ₹0.00, or a transfer to the card on or after the statement day). You can stop and resume one, mark a custom reminder or card bill done, and give one reminder its own timing.
  - Timing follows D-14 and T-61: the reminder's own timing, then your Preferences, then the system default. The Super Admin now sets the default in Application Settings (default 3 days before, every 3 days while overdue).
- **Help & Guides Center** (`/help`, `help.view`; MRD Part 21, A1-11):
  - Categories, search, articles with steps, examples, tips, common mistakes and FAQs, screenshots, related guides and a "Last updated" date.
  - A reader sees only published articles in visible categories whose permission key they hold. This applies to the list, search, related guides, direct URLs and Help images alike.
  - Super Admin only (`/admin/help`, the Reserved `admin.help.*` keys): create, edit, publish, unpublish, categories (rename, reorder, hide) and screenshots. Articles are never deleted and are not in the Recycle Bin. Every change is in the audit log.
  - `php artisan pmm:help-guides` adds 11 starter guides and 6 categories. It never overwrites edits, and running it again adds nothing.
  - Pages that have a guide show a **Help** button in their header (`config/pmm-help.php`).

**Database:** no migrations; it uses the approved `notes`, `note_categories`, `note_links`, `tags`, `taggables`, `attachments`, `reminders`, `reminder_dispatches`, `help_categories`, `help_articles`, `help_article_links` and `help_media` tables. Account deletion now removes these records and the files; before, they blocked it. **Dependencies:** `ezyang/htmlpurifier` (Composer; you install it) and `quill` 2.0.3 (npm, already in `package.json`). **Permission keys:** the existing ones.

**Verified in the build environment:**

- `php -l` passes; all Blade templates compile; `pint --test`, `npm run lint` and `npm run build` pass.
- `RichTextTest` (5 tests) passes with HTML Purifier 4.19.0, and `ReminderDatesTest` (3 tests) passes.
- On MariaDB with sample rows (49 checks), covering:
  - reminders: syncing all five sources; the upcoming, due today and overdue stages with repeats; nothing sent twice on the same day; stopping on payment; the card statement-day rule; T-61; custom reminders with done, stop and resume
  - permanent deletion: an EMI plan's reminders and their notifications go, while the sending log stays
  - notes: cleaning, tags, categories and link rules, and the purge of links and tags
  - Help: installing the starter guides (once), the publish and permission filters, and search

**Your local run (16 Dec 2026):** `php artisan test` — 297 passed (4148 assertions), after fix 15e27f0 (HTML Purifier line breaks on Windows; the deletion-block test). `composer audit` — no advisories, after `composer update "symfony/*" --with-dependencies` (Symfony 8.2.0 → 8.2.2). **Still pending:** `pint --test` and the checklist below.

## Update a Phase 12 install to Phase 13 (Windows 11 + XAMPP)

```powershell
# GitHub Desktop: fetch, switch to phase-13, pull. Then in the repository folder:
composer require "ezyang/htmlpurifier:^4.19"
php artisan config:clear
npm ci
npm run build
php artisan view:clear
php artisan route:clear
php artisan pmm:help-guides
php artisan test
vendor\bin\pint --test
```

Keep the quotes around the Composer package and its version, so Windows keeps the `^`. Commit the changed `composer.json` and `composer.lock` from GitHub Desktop on `phase-13`. `php artisan pmm:help-guides` adds only Help content (no personal or financial data). There are no migrations. Never run `migrate:fresh`, `db:wipe` or any reset against `pmm_development`.

## Phase 13 manual testing checklist

1. **Note.** Add a note with a heading, a bullet list, bold text and a link, a new category and two tags, pinned. It shows formatted, is first in the list, and search finds it by a word from its text.
2. **Links.** Open a transaction and choose "Add note" under Notes and files. The new note is linked to it, and both pages show the link.
3. **Files.** On the same transaction, upload a PDF. It appears there and under Documents → All files, and downloads. Then rename a `.txt` file to `.pdf` and upload it: it is refused.
4. **Library.** Upload a standalone statement with a type and date. It appears under Financial Documents; an image shows a preview.
5. **Recycle Bin.** Delete the note and the file, restore them, then delete them permanently. The note's tags and links go, and the file is removed from `storage\app\private\documents`.
6. **Reminders.** In Preferences, leave the reminder timing empty. Add a custom reminder due in 2 days, then run `php artisan pmm:obligations-daily`:
   - An "is due on …" notification arrives, plus an email (with `queue:work` running).
   - Running the command again sends nothing more.
   - Mark the reminder done.
7. **Payment reminders.** Reminders lists the reminders for your EMI installments, subscriptions, loans with a due date, credit cards with a payment due day and an outstanding amount, and recurring transactions:
   - Change one reminder's timing, stop it and resume it.
   - Record a payment: the reminder moves to Done at the next run.
8. **System default.** As Super Admin, change "Remind before the due date" in Application Settings. The Reminders page subtitle shows the new value when you have no own setting.
9. **Help.** Open Help & Guides: categories, search ("refund") and an article with related guides and "Last updated". The Help button appears on the Notes, Reminders and Transactions pages.
10. **Help permissions.** Give a test user a role without `loans.view`. That user sees no lending guide in the list or search, and its URL answers "not found".
11. **Help management (Super Admin).** Under Administration → Help articles:
    - Write a draft with a screenshot (the image button) and publish it: users see it.
    - Unpublish it: users no longer see it, and it stays in the list.
    - There is no delete.
12. **Privacy.** As another user or an administrator, you see none of the first user's notes, files or reminders, and their links answer "not found".

## Phase 12 status — merged into development

Phase 12 is **Financial Snapshot & What If Simulator**, as set by the approved roadmap (MRD Part 34). The owner confirmed this on 16 Dec 2026. The Phase 12 prompt asked for "Complete Financial Dashboard & Analytics", but the dashboard was built in Phase 10 and reports in Phase 11.

**Added:**

- **Financial Snapshot Dashboard** (`/my/snapshots`; MRD Part 18, A1-10, D-11, D-20, U-1, U-7):
  - **Monthly only.** One snapshot per user per month, with the reference `SNP-000001`.
  - **What it holds:** activity (income, gross expense, refunds, net expense, savings, savings rate, by category and by payment method); the position at month end (each account, card, loan and EMI line, and net worth); obligations in the month (EMI principal and interest, loan repayments, subscription payments, overdue items); and planning (each budget's period, each goal's saved amount).
  - **Calculation:** the same shared services as everywhere else. Net worth at month end comes from `NetWorth::at()`.
  - **Live Data:** before a month's snapshot exists, the page shows its Live Data, worked out the same way and labelled "Live data — not yet frozen". Nothing is stored for it.
  - **Automatic snapshots:** `pmm:generate-snapshots` runs every 15 minutes and creates last month's snapshot from 02:00 on the 5th in each user's timezone. It is written in one transaction after every figure is calculated. It never replaces an existing snapshot, and a failed run is tried again.
  - **Making one yourself:** you can freeze any completed month that has no snapshot (needs `snapshots.create`).
  - **Changed source data:** the fingerprint of the month's source rows and month-end balances is checked each time you open the snapshot. If they changed, you see "Source data has changed since this snapshot was created".
  - **Controlled recalculation:** owner only, with `snapshots.edit`, after confirming, with an optional reason. The full previous figures go to `snapshot_revisions` (append-only), the version goes up and the activity log records it. You can view earlier versions side by side; they can't be restored or edited.
  - **Permanent deletion (D-20):** permanently deleting an account, card, loan, EMI plan, goal or budget removes the lines that name it from your snapshots. Totals stay as frozen, and a revision is recorded that holds no values.
  - **History and export:** a list of your snapshot history, and an Export button (`snapshots.export`, CSV/Excel/PDF through the Phase 11 exports).
- **What If simulator** (`/my/simulator`; MRD Part 19). It covers saved scenarios with the Recycle Bin, the `simulator.*` keys and export.
  - **Starting point:** the average of the last 3 completed months (income, net expense) plus your current cash, net worth, active EMI plans and active goals.
  - **What you can change:** income and expenses by a percentage and/or a monthly amount, a one-off EMI prepayment (keep the EMI or keep the tenure; the schedule is regenerated), and extra money each month for a goal.
  - **The projection** runs month by month for up to 60 months. It shows savings, cash, net worth, EMI payoff dates and goal dates, side by side with the current path (no changes).
  - **Read only:** the simulator writes only `what_if_scenarios`. It never creates a transaction, reminder, alert or notification, and never changes a balance, goal or net worth.

**Database:** no migrations; it uses the approved `financial_snapshots`, `snapshot_revisions` and `what_if_scenarios` tables. **Dependencies:** none. **Permission keys:** the existing `snapshots.*` and `simulator.*` keys.

**Verified in the build environment:**

- `php -l` passes; all 167 Blade templates compile; `pint --test`, `npm run lint` and `npm run build` pass.
- `SimulatorRulesTest`: 27 of 27. This covers the EMI schedule of the rules example (installment 1: interest ₹3,750.00, principal ₹6,629.18), Scenario L, both prepayment choices, goal timing, and the validation.
- `ReportingRulesTest`: 25 of 25.
- On MariaDB with sample rows:
  - building and fingerprinting a snapshot (the fingerprint is stable)
  - generating once, and returning the existing snapshot on a second try
  - an edit sets the "changed" flag while the frozen figures stay
  - recalculation gives version 2 with a revision
  - D-20 removes the line and keeps the total
  - the current month is refused
  - the scheduled run skips 01:30 IST and creates the snapshot at 02:01 IST on the 5th, then creates nothing more
  - the snapshot export builds

**Merged** into `development` on 16 Dec 2026 (PR #14), after the fixes for the simulator page and the D-20 test. The full `php artisan test` run after those fixes was not reported; it is included in the Phase 13 run below.

## Update a Phase 11 install to Phase 12 (Windows 11 + XAMPP)

```powershell
# GitHub Desktop: fetch, switch to phase-12, pull. Then in the repository folder:
php artisan config:clear
npm ci
npm run build
php artisan view:clear
php artisan route:clear
php artisan test
vendor\bin\pint --test
php artisan schedule:list
```

`schedule:list` should now show `pmm:generate-snapshots` (every 15 minutes). Keep `php artisan schedule:work` and `php artisan queue:work` running in their own terminals; stop either with Ctrl+C. There are no migrations. Never run `migrate:fresh`, `db:wipe` or any reset against `pmm_development`.

## Phase 12 manual testing checklist

1. **Live data.** Open Financial snapshots. Last month shows "Live data — not yet frozen", and its figures match Smart reports for that month.
2. **Freeze.** Click "Freeze … now" for last month. The page shows "Frozen snapshot", SNP-000001, version 1. A second try does not create another.
3. **Source changed.** Edit one of last month's expenses. The snapshot keeps its figures and shows "Source data has changed since this snapshot was created".
4. **Recalculate.** Tick the confirmation, give a reason and recalculate:
   - The snapshot becomes version 2.
   - The Revision history lists the change, with Compare.
   - My activity shows the recalculation.
5. **Older months.** Choose an earlier month from the list. It shows Live data, or the frozen snapshot if one exists.
6. **D-20.** Freeze a month that includes a spare account with no entries. Delete that account permanently. Its line is gone from the snapshot, but the totals are unchanged.
7. **Schedule.** `php artisan pmm:generate-snapshots` prints counts. Last month's snapshot appears only after 02:00 on the 5th in your timezone.
8. **Simulator.** Create a scenario: income +₹25,000 a month, expenses −₹10,000 a month, a prepayment on an EMI plan, and extra money for a goal.
   - The projection, the payoff dates and the goal dates show against the current path.
   - Your transactions, balances, goals and net worth are unchanged.
9. **Scenario actions.** Run the scenario on today's figures, edit it, delete it, restore it, and delete it permanently.
10. **Export.** Export a snapshot and a scenario (CSV, Excel or PDF), with `queue:work` running.
11. **Privacy.** Sign in as another user or an administrator. You see none of the first user's snapshots or scenarios, and their links answer "not found".

## Phase 11 status — merged into development

Phase 11 is **Reports, Analytics & Financial Reviews**, as set by the approved roadmap (MRD Part 34). The owner confirmed this scope on 16 Dec 2026. The Phase 11 prompt asked for central reminders, notifications and escalation, but the roadmap places the Reminder System in Phase 13.

**Main rule: one set of figures.** Every report is built from the shared services that the dashboard and the calendar already use: `PeriodTotals`, `CategoryTotals` and `BalanceService`. On top of them sits one new grouping service, `Breakdown`. The grouped rows of any report always add up to the period's income or net expense. Reports and exports never change a record.

**Added:**

- **Smart reports** (`/my/reports`, `reports.view`):
  - A period can be a month, a quarter, a financial year (your start month), a calendar year or a custom range, with previous and next.
  - Summary: income, expenses (gross − refunds), savings and pending count. It also groups income and expenses by main category, subcategory, account or card, payee or payer, or payment method, each with its share.
  - Statement: the period's completed and pending entries, oldest first.
- **Expense analytics** (`/my/analytics`, `analytics.view`):
  - A month-by-month chart of your top 5 categories, with the figures underneath.
  - Expenses by main category, subcategory, payment method, and account or card.
  - The 10 largest expenses.
- **Month-to-month comparison** (`/my/month-comparison`, `month_comparison.view`). It compares any two months: income, net expense, savings, every category used in either month, and the number of entries by type.
  - Change = this month − comparison month.
  - % change = change ÷ |comparison month| × 100, rounded half up to one decimal. It shows "new" when the comparison month is ₹0.
- **Annual financial review** (`/my/annual-review`, `annual_review.view`). It covers a financial or calendar year and is worked out live:
  - totals and the month-by-month trend
  - top expense and income categories
  - net worth at the start and at the end of the year (or today, while the year is still running)
  - debt paid down, interest and fees paid, and interest received
  - goals: saved by the year end and added during the year
  - every budget period inside the year
- **Net worth on a date:** `NetWorth::at()` reuses the balance formula with an end time. With no opening-balance changes, the change in net worth over the year equals savings.
- **Exports** (`/my/exports`; CSV, Excel and PDF; R-8):
  - Each report page has an Export button, shown only with that report's `*.export` key. The key is checked again when the file is built and when it is downloaded.
  - The file is built in the background by `php artisan queue:work`. You then get one dashboard notification (U-5).
  - The file can be downloaded by you only, for exactly 24 hours. `pmm:expire-exports` then deletes it (hourly, through `schedule:work`).
  - Permanently deleting any record deletes all your unexpired export files. Deleting the account deletes them too.
  - Only the report type, the format and the period are stored, never figures or names.
  - The activity log records `report_exported`, with the report code (for example `smart_report_summary.xlsx`) as its only reference.
  - CSV and Excel text that a spreadsheet would run as a formula is neutralised.
  - PDFs are rendered only from the application's own view, with remote resources, PHP and JavaScript turned off and file access limited to `resources/views/exports` (`config/dompdf.php`).

**Dependencies (D-18, approved):** `barryvdh/laravel-dompdf` ^3.1.2 (the first release that supports Laravel 13) and `openspout/openspout` ^5.16. The build environment cannot reach Packagist, so **you add them with Composer** (see below). OpenSpout needs PHP's `zip` extension.

**Database:** no migrations. The existing `exports` table is used as approved. No new permission keys.

**Verified in the build environment:**

- `php -l` passes; all 163 Blade templates compile; `pint --test`, `npm run lint` and `npm run build` pass.
- `ReportingRulesTest`: 25 of 25. This covers percentage change (including "new"), formula-safe text, the monthly cost and the calendar grid.
- On MariaDB with sample rows:
  - Each of the 5 groupings adds up to income and net expense, for both kinds (10 of 10 checks).
  - The comparison, annual review and analytics figures match.
  - All 5 report types build.
- The CSV and Excel files were written with OpenSpout 5.16 and read back:
  - amounts are numbers with ₹ formatting
  - `=HYPERLINK(...)` stays text
- The PDF view was rendered with DomPDF 3.1.6 using the hardened options:
  - ₹ shows in DejaVu Sans
  - HTML in names is escaped
  - a remote image is not loaded

**Your local run (16 Dec 2026):** `php artisan test` gave 265 passed after the statement-export fix in 9650e55. Merged as PR #13.

## Update a Phase 10 install to Phase 11 (Windows 11 + XAMPP)

```powershell
# GitHub Desktop: fetch, switch to phase-11, pull. Then in the repository folder:
# 1. Make sure C:\xampp\php\php.ini has  extension=zip  (remove the leading ; if present), then restart the terminal.
php -m | findstr /i "zip dom mbstring"
# 2. Add the two approved packages (updates composer.json and composer.lock):
composer require "barryvdh/laravel-dompdf:^3.1.2" "openspout/openspout:^5.16"
# 3. Commit composer.json and composer.lock to phase-11 in GitHub Desktop ("Phase 11: add DomPDF and OpenSpout") and push.
php artisan config:clear
npm ci
npm run build
php artisan view:clear
php artisan route:clear
php artisan test
vendor\bin\pint --test
```

Keep `php artisan queue:work` (it builds the files) and `php artisan schedule:work` (it removes old files) running in their own terminals, as in earlier phases. Stop either one with Ctrl+C. There are no migrations. Never run `migrate:fresh`, `db:wipe` or any reset against `pmm_development`.

## Phase 11 manual testing checklist

1. **Smart report.** Open Smart reports for this month. Income, expenses and savings match the Transactions "Summary for" month. Switch "Group by" through all five choices: each list adds up to the expense total.
2. **Refund and split.** A refund reduces the category, payee and payment method of the expense it refunds. A split expense appears under each of its categories.
3. **Periods.** Try quarter, financial year, calendar year and a custom range, with previous and next. A pending entry is listed on the Statement tab but never counted.
4. **Analytics.** The chart's "Show the figures" rows add up to the net expense card. The largest expenses link to their transactions.
5. **Month-to-month.** Compare this month with last month. Check one category's change and % by hand. Compare with an empty month: the % shows "new".
6. **Annual review.** Open this financial year:
   - The start and end net worth match Net worth (today's figure).
   - Without new accounts or opening-balance changes in the year, the change in net worth equals savings.
   - Switch to a calendar year, and to the previous year.
7. **Exports.** With `queue:work` running, export a report as CSV, Excel and PDF:
   - Each file appears in My exports, and a notification says it is ready.
   - Open the files: amounts are right and ₹ shows.
8. **24 hours and privacy.** Downloads work only for you. A file is gone after 24 hours. Permanently deleting any record removes your export files.
9. **Nothing changes.** Viewing and exporting reports creates no transaction and changes no balance.
10. **Other accounts.** Sign in as another user or an administrator. Their reports show only their own records, and the first user's export links answer "not found".

## Phase 10 status — merged into development

Phase 10 is **Main Dashboard, Net Worth & Financial Calendar**, as set by the approved roadmap (MRD Part 34). The owner confirmed this scope on 16 Dec 2026. Budgets and goals were delivered in Phase 8. The What If simulator belongs to Phase 12.

**Main rule: one shared reporting service.** Every figure on the dashboard, the Net Worth page and the calendar comes from `App\Services\Reporting\*`, which builds on the same `PeriodTotals` rules as every period total. The views only display figures; they never calculate them. Nothing on these pages creates or changes a record.

**Added:**

- **Dashboard** (`/my/dashboard`, MRD Part 13):
  - Lifetime income, expenses and savings, from your first completed transaction to today. The report period never changes them.
  - A lifetime chart by month, calendar year or financial year (your start month). It shows income, net expense and savings, with the figures in a table underneath.
  - Expenses by payment method: lifetime net expense, net of refunds. It always adds up to the lifetime expense figure.
  - Current financial position:
    - cash, bank balances, card outstanding, receivables, payables and EMI principal left
    - remaining EMI, including future interest, so it is kept apart from net worth
    - active subscriptions, with an estimated monthly cost
    - active recurring rules and pending entries
  - Lifetime totals: money lent and borrowed, EMI paid, interest paid, subscription payments and goal contributions.
  - "Waiting and coming up" for the next 30 days, from Phase 9.
  - Budgets this period, each shown on its own, and active goals.
  - Your 10 latest transactions, recent notifications and recent activity.
- **Net worth** (`/my/net-worth`, D-10), shown as "Net Worth (Tracked Accounts)":
  - Assets: bank and cash accounts that count in net worth, prepaid cards, credit cards in credit, and money lent.
  - Liabilities: card outstanding, money borrowed, and EMI principal except card EMI.
  - Liabilities count the principal still owed; future interest is not counted.
  - Each line links to its record. Accounts set not to count are listed apart.
- **Financial calendar** (`/my/calendar`):
  - A month view, Monday first, with day and month totals. On phones it becomes a list of busy days.
  - Dates to watch: EMI installments, subscription charges and expected renewals, recurring entries and expected dates, loan due dates, goal target dates and credit card payment due days.
  - Each date shows its state: overdue, due, expected, done or skipped.
  - A day panel lists that day's dates and transactions.
- **Sidebar:** Net worth and Financial calendar appear as soon as their routes exist, using the existing `net_worth.view` and `calendar.view` keys.

**Database:** no migrations, no table changes, no new permission keys, no new dependencies. Chart.js was already part of the project.

**Verified in the build environment:**

- `php -l` passes on every PHP file, and all 154 Blade templates compile.
- `pint --test` passes.
- `npm run lint` and `npm run build` pass.
- `ReportingRulesTest`: 12 of 12 checks, including the subscription monthly cost (₹811.50) and the calendar grid.
- The reporting queries were run on MariaDB against the schema with sample rows:
  - Net worth gives the T-34 line totals: bank ₹91,800, cash ₹10,000, card ₹3,000 and EMI ₹4,93,370.82. A card EMI and an excluded account are left out.
  - The payment-method breakdown adds up to net expense, with a refund counted under its expense's payment method.
  - The monthly buckets add up to the lifetime totals. A late-evening UTC entry falls on the right local day.

**Your local run (16 Dec 2026):** `php artisan test` gave 255 passed after the test fix in 8a99d55, and `pint --test` passed. Merged as PR #12.

## Update a Phase 9 install to Phase 10 (Windows 11 + XAMPP)

```powershell
# GitHub Desktop: fetch, switch to phase-10, pull. Then in the repository folder:
php artisan config:clear
npm ci
npm run build
php artisan view:clear
php artisan route:clear
php artisan test
vendor\bin\pint --test
```

There are no migrations in this phase. Never run `migrate:fresh`, `db:wipe` or any reset against `pmm_development`.

## Phase 10 manual testing checklist

1. **Dashboard lifetime figures.** Open the Dashboard. Lifetime income, expenses and savings match the sum of your months on the Transactions page ("Summary for" each month).
2. **Chart groupings.** Switch the chart between By month, By calendar year and By financial year. Open "Show the figures": the rows add up to the lifetime cards.
3. **Payment methods.** The payment-method list adds up to Lifetime expenses. A refund reduces the method of the expense it refunds.
4. **Pending entries.** Add a pending expense. The lifetime figures and the balances do not change, and "Pending entries" goes up by one.
5. **Net worth.** Open Net worth:
   - Loan principal still owed is counted, but the EMI's future interest is not.
   - A card EMI plan adds nothing beyond the card outstanding.
   - Edit an account to untick "include in net worth": it moves to "Not included".
6. **Rules example (T-34).** In a test workspace, set up savings ₹91,800, cash ₹10,000, money lent ₹12,000, card outstanding ₹3,000 and an EMI with ₹4,93,370.82 principal left. Net worth shows −₹3,82,570.82.
7. **Calendar.** Open Financial calendar:
   - Installments, renewals, recurring dates, loan due dates and goal target dates appear on their days. Expected ones are marked "Expected".
   - Click a day to see its transactions.
   - Previous and next month work. On a phone, the busy days are listed.
8. **Nothing is recorded.** Browsing the dashboard, net worth and calendar creates no transaction and changes no balance.
9. **Privacy.** Sign in as another user or an administrator. Their dashboard, net worth and calendar show only their own records, never the first user's.

## Phase 9 status — merged into development

Phase 9 is **Lending, EMI, Cards & Subscriptions**, as set by the approved roadmap (MRD Part 34). The owner confirmed this scope on 14 Dec 2026. It covers lending, borrowing, EMI, subscriptions, recurring transactions and their reminders and calculations.

**Main rule: nothing is recorded automatically.** No schedule, reminder, daily job or "renews automatically" setting creates a transaction or moves a balance. A transaction is created only when you record a payment or confirm an occurrence.

**Added:**

- **Lending and borrowing** (`/my/loans`, LND / BRW):
  - Recording money lent or borrowed moves the account balance. It is never income or expense.
  - Repayments are split interest first, unless you enter the split yourself. Partial repayments are allowed, and the repayment that clears the loan is recorded as the settlement.
  - Interest can be none, simple (% a year to the due date) or a fixed amount.
  - Write-off (D-09) records the remaining principal as Loans Written Off (money lent) or Debt Forgiven (money borrowed). No balance moves.
  - A loan's history shows every entry with its principal, interest and fee.
- **EMI** (`/my/emi`):
  - Plans can be a bank loan, another lender or a credit card EMI.
  - The money can be paid into your account, paid straight to the seller (D-07), or already be on the card.
  - The schedule uses the reducing-balance method. The calculated EMI can be overridden with the lender's figure.
  - You can pay an installment in full or in part, and fees count as expense.
  - Prepayment lets you keep the EMI and finish sooner, or keep the tenure and lower the EMI.
  - Foreclosure pays off the remaining principal.
  - A card EMI installment adds only its interest and fees to the card.
- **Subscriptions** (`/my/subscriptions`):
  - The overview shows the expected monthly cost (an estimate), what you paid this month (actual payments only), renewals in the next 30 days and recent payments.
  - A renewal opens the reminder lead time before its date. A payment from an account or a card is recorded as one ordinary expense.
  - You can skip a renewal, and pause, resume or cancel a subscription.
  - A price change affects only later renewals. Month-end dates keep their day.
- **Recurring transactions** (`/my/recurring`):
  - Recurring income, expense and transfer.
  - Each due date waits for you as "Waiting for you". You can confirm it, changing the amount, date, account or category if needed, or skip it.
  - An occurrence can be confirmed only once. The next 30 days are shown as a forecast.
- **Payment reminders:**
  - A dashboard notification and an email are sent for subscription renewals, EMI installments, loan due dates and recurring entries waiting for you.
  - Each reminder is sent once when the date is near, then repeated while it is overdue.
  - Timing comes from Preferences, or the system default of 3 days.
- **Dashboard:** a "Waiting and coming up" panel, with expected amounts kept apart from actual figures.
- **Transactions:**
  - Loan and EMI entries show which loan or plan they belong to, and they are changed from that loan or plan.
  - A confirmed recurring entry shows its rule.
- **Job `pmm:obligations-daily`:** runs hourly (`schedule:work`), is idempotent and never records a transaction.
- **Totals:**
  - Only interest received counts as income, and only interest and fees paid count as expense. Principal never counts.
  - These parts are reported under Interest Paid, Loan Fees and Interest Received.
  - Card outstanding follows the card EMI rule.
- **Account deletion** also purges loans, EMI plans, subscriptions and recurring rules.

**Database:**

- One data-only migration: `2026_12_14_000001_use_schema_value_for_yearly_budgets` renames the Phase 8 budget period value `calendar_year` to the Schema value `yearly`.
- No table changes. No new permission keys: the existing `loans.*`, `emi.*`, `subscriptions.*` and `recurring.*` keys are used.

**Verified in the build environment:**

- `php -l` passes on every PHP file.
- All 151 Blade templates compile.
- `npm run lint` and `npm run build` pass.
- The SQL schema suite passes 189 of 189.
- The schedule and EMI arithmetic matches every Financial Calculation Rules example: the EMI table, the prepayment choices, the card EMI table, the simple-interest loan and the subscription monthly cost. That is 28 of 28 checks, plus Phase 8's 19 of 19.
- The card-outstanding SQL gives ₹50,307.97 for the card EMI example.

**Pending your local run:** the Laravel test suite cannot run in the build environment (it needs PHP 8.4 or later).

- `php artisan test`, which adds `LoansTest`, `EmiTest`, `SubscriptionsTest`, `RecurringTest` and `RecurrenceAndAmortizationTest`
- `pint --test`
- the checklist below

## Update a Phase 8 install to Phase 9 (Windows 11 + XAMPP)

```powershell
# GitHub Desktop: fetch, switch to phase-9, pull. Then in the repository folder:
php artisan config:clear
php artisan migrate          # one small data migration (budget period value)
npm ci
npm run build
php artisan view:clear
php artisan route:clear
php artisan test
vendor\bin\pint --test
php artisan pmm:obligations-daily   # safe to run any time; it never records a transaction
```

Keep `php artisan schedule:work` running, as in earlier phases, so renewals, occurrences and reminders appear on their own. Never run `migrate:fresh`, `db:wipe` or any reset against `pmm_development`.

## Phase 9 manual testing checklist

1. **Lending.** Record that you lent ₹20,000 from your savings. Savings falls by ₹20,000, and income and expenses do not change. Record ₹8,000 received back: outstanding is ₹12,000. Record the rest: the loan shows Settled.
2. **Borrowing.** Borrow ₹50,000 with simple interest and no due date. Repay ₹10,300 entering principal ₹10,000 and interest ₹300: only ₹300 appears as an expense.
3. **Write-off.** On a lent loan, use Write off: the remaining principal becomes an expense in Loans Written Off and no balance changes.
4. **EMI paid into an account.** Create ₹5,00,000 at 9% for 60 months: the EMI is ₹10,379.18 and installment 1 has ₹3,750 interest. Pay installment 1: expenses rise by ₹3,750 only.
5. **Prepayment.** On that plan, prepay ₹50,000 with "Keep the EMI": the schedule now ends after 53 installments in total.
6. **Card EMI.** Buy something for ₹60,000 on a credit card, then add a Credit card EMI plan for it (15%, 6 months). Pay installment 1 with interest ₹750 and fees ₹369.82: the card outstanding rises by ₹1,119.82 only.
7. **Subscription (Scenario A).** Add a ₹499 monthly subscription renewing tomorrow. It shows as waiting, with no transaction and no balance change. Record the payment: one expense of ₹499, and the next renewal moves one month on.
8. **Credit card subscription (Scenario B).** Pay a ₹999 renewal by credit card: the card outstanding rises by ₹999 and your bank does not change. Paying the card bill later adds nothing to expenses.
9. **Price change and cancel (F, G).** Change the price to ₹599: the next renewal asks for ₹599 and the earlier ₹499 payment stays. Cancel: no new renewals open and nothing is refunded.
10. **Recurring salary (C, H).** Add monthly recurring income of ₹50,000 starting tomorrow. Run `php artisan pmm:obligations-daily` twice: one occurrence is waiting, and income and balance are unchanged. Confirm it: income is ₹50,000.
11. **Actual amount and duplicates (D, E).** Confirm a ₹2,000 expected expense as ₹2,350: ₹2,350 is recorded. Try to confirm it again, for example with the browser's back button: it is refused.
12. **Reminders.** The bell shows the renewal, installment and recurring reminders, and you get the emails. Reading them records nothing.
13. **Privacy.** Sign in as another user or an administrator and open a loan, EMI, subscription or recurring URL of the first user: you get "not found".

## Phase 8 status — merged into development

Phase 8 is **Budgets, Goals and Financial Planning**, as set by the approved roadmap (MRD Part 34). The owner confirmed this scope on 13 Dec 2026. Lending, borrowing, loans, EMI, subscriptions and recurring entries stay in Phase 9.

**Added:**

- **Budgets** (`/my/budgets`). A budget can be monthly, quarterly (financial-year quarters), financial-year, calendar-year, or set to custom dates. It has an optional total limit and optional limits per category. A main category's limit includes its subcategories.
  - Spending counts completed expenses in the period, using split parts and minus refunds (T-31).
  - Pending entries, transfers and contributions to goals never count.
  - The remaining amount can go below zero.
  - Budgets are never added together (T-32).
  - Earlier and later periods can be opened from the budget page.
  - Each period that ends is stored as history.
- **Budget alerts** (T-62, D-12). When spending reaches the alert level, a dashboard notification is sent once per period. An email follows unless it is turned off in Preferences. The message gives the percentage only, never amounts.
- **Financial goals** (`/my/goals`). Each goal has a target, an optional date and an optional linked account.
  - You can add money to a goal or take money out. Money taken out cannot exceed what is saved.
  - The goal page shows the saved amount, progress, the remaining amount and the amount needed each month (T-33).
  - Adding money only sets it aside: it is never income or expense.
  - "Also record the money moving" records a real transfer to or from the linked account.
  - Reaching the target marks the goal achieved and sends a notification, plus an email unless it is turned off (T-67).
- **Financial year.** Budgets and the Transactions summary use your start month from Preferences (April by default; labels like "FY 2026-27"). The Transactions page now has a "Summary for" selector: this month, quarter, financial year or calendar year. Preferences shows the current financial year.
- **Notifications page** (`/notifications`, the header bell). It lists your own budget alerts and achieved goals, and lets you mark them all as read.
- **Daily job** `pmm:planning-daily`, run at 00:20 by `schedule:work`. It stores ended budget periods and re-checks alerts.

**Unchanged:**

- No schema change and no new migration.
- No new permission keys: the module uses `budgets.*`, `goals.*` and `notifications.*`, which already exist.
- No new dependency.
- Deleting an account now also purges its budgets and goals.

**Verified in the build environment:**

- `php -l` passes on every PHP file.
- `npm run lint` and `npm run build` succeed.
- The period, progress and months-left rules (`PeriodCalculator`, `BudgetFigures::measure`, `GoalManager::wholeMonthsBetween`) were run directly with PHP: 19 of 19 checks passed.
- The new cards and the notifications list were checked visually with the built CSS.

**Pending your local run:**

- `php artisan test`, which adds `BudgetsTest`, `GoalsTest` and `PeriodCalculatorTest`
- `pint --test`
- the checklist below

## Update a Phase 7 install to Phase 8 (Windows 11 + XAMPP)

```powershell
# GitHub Desktop: fetch, switch to phase-8, pull. Then in the repository folder:
php artisan config:clear
php artisan migrate          # expect "Nothing to migrate" (Phase 8 changes no tables)
npm ci
npm run build
php artisan view:clear
php artisan route:list --path=my/budgets
php artisan test
vendor\bin\pint --test
```

Never run `migrate:fresh`, `db:wipe` or any reset against `pmm_development`.

## Phase 8 manual testing checklist

1. **Budgets → New budget.** Create a monthly budget with Groceries at ₹12,000 and an alert at 80%. Record ₹10,000 of grocery expenses this month: the budget shows ₹10,000 of ₹12,000, 83.3%, ₹2,000 left.
2. **Notification.** That expense crossed 80%: the bell shows 1 and `/notifications` lists the alert. You get one email if budget alert emails are on. Another grocery expense this month sends no second alert.
3. **What doesn't count.** A pending grocery expense and a transfer leave the budget unchanged. A refund of a grocery expense lowers it.
4. **Overspend.** Go over ₹12,000: the remaining amount turns negative and the card says "over the limit".
5. **Subcategories.** A limit on a main category includes spending in its subcategories. Adding a subcategory beside its own main category is refused.
6. **Periods.** On the budget page, use the button with last month’s name to open it. After the day ends, `php artisan pmm:planning-daily` stores it under History.
7. **Goals → New goal.** Create a goal of ₹1,00,000 with a date 11 months away. Add ₹45,000: it shows 45.0%, ₹55,000 to go, and ₹5,000 a month. Your income and expenses do not change.
8. **Transfer.** Link an account to the goal, then add money with "Also record the money moving" from another account. The transfer appears in Transactions and both balances move.
9. **Achieved.** Add the rest: the goal shows Achieved, and you get a notification plus an email. Take money out: it goes back to In progress. Taking out more than is saved is refused.
10. **Financial year.** In Preferences, the help under "Financial year starts in" shows the current FY. On Transactions, "Summary for → This financial year" shows the FY label.
11. **Privacy.** Sign in as another user or an administrator, then open a budget or goal URL of the first user: you get "not found".

## Phase 7 status — merged into development

Phase 7 is **Advanced Transaction Management**, as set by the approved roadmap (MRD Part 34). The owner confirmed this scope on 12 Dec 2026. The roadmap puts credit-card dues, statements and EMI in Phase 9 (decision I-3), so they are not part of Phase 7.

**Added:**

- **Splits.** An income or expense can be shared across two or more categories of its own kind. The parts must add up exactly to the amount. Totals and balances count the amount once; categories use the parts.
- **Refunds.** A refund is recorded from the expense it refunds. It must be dated on or after the expense, and all refunds together cannot exceed the expense. It lowers expenses in the month it is received (D-08), and it can go to any of your accounts or cards. A refund of a split expense is shared across the same categories in the same proportions.
- **Statuses.** Failed and cancelled join completed and pending. Only completed entries count.
- **Duplicate warning.** It appears when an entry has the same type, amount, account or card and payee as an existing one within 24 hours. It is a warning only: "Save anyway" saves the entry and records the override.
- **Correction history.** Every create, edit, delete, restore and permanent delete is recorded, append-only, showing old and new values on the transaction page. Only the owner sees it. A permanent delete clears the values (A1-06), and rows older than 8 years are removed by `pmm:prune-security-records`.
- **Account reconciliation.** Compare an account, or a credit or prepaid card, with its statement by ticking the entries on it. A reconciliation can be completed only when the difference is ₹0.00, and each one starts from the last completed statement balance. A completed reconciliation cannot be changed or deleted.
- **Partial payments.** A shared calculator works out total paid, remaining amount, status and interest-first allocation. Loans, EMI and subscriptions will use it when their Phase 9 screens arrive.

**Unchanged:**

- No schema change and no new migration.
- No new permission keys: the module uses `transactions.*` and `reconciliation.*`.
- No new dependency.

**Verified in the build environment:**

- `php -l` passes on every PHP file.
- `npm run lint` and `npm run build` succeed.
- The new SQL (category totals with splits and refunds, the correction-history triggers and redaction, the reconciliation figures, and the account-deletion order) was run on MariaDB 10.11 against fictional rows and gave the expected figures.
- The split share, partial-payment and money helpers were run directly with PHP.

**Pending your local run:**

- `php artisan test`, which adds the new `SplitsAndRefundsTest`, `DuplicatesAndCorrectionsTest`, `ReconciliationTest` and `ObligationProgressTest`
- `pint --test`
- the checklist below

## Update a Phase 6 install to Phase 7 (Windows 11 + XAMPP)

```powershell
# GitHub Desktop: fetch, switch to phase-7, pull. Then in the repository folder:
php artisan config:clear
php artisan migrate          # expect "Nothing to migrate" (Phase 7 changes no tables)
npm ci
npm run build
php artisan view:clear
php artisan route:list --path=my/reconciliations
php artisan test
vendor\bin\pint --test
```

Never run `migrate:fresh`, `db:wipe` or any reset against `pmm_development`.

## Phase 7 manual testing checklist

Use fictional names and amounts only.

1. **Split.**
   - Add an expense of ₹6,000 and turn on **Split across categories**: Groceries ₹4,500 and Household ₹1,500. The counter shows "Parts add up".
   - Try ₹4,500 and ₹1,499.99: saving is refused.
   - The detail page lists the parts. Filtering the list by Household shows the entry.
2. **Refund.**
   - On a completed expense, click **Record a refund**. It shows the expense, what has been refunded and what can still be refunded.
   - Refund part of it into another account: that account's balance rises, and this month's Expenses card says "After ₹… of refunds".
   - A second refund larger than what is left is refused, and so is a refund dated before the expense.
   - While the refund exists, the expense cannot be deleted, made pending or lowered below the refunded amount.
3. **Refund of a split.** Refund ₹1,000 of the ₹6,000 split: the refund's detail page shows ₹750 and ₹250.
4. **Duplicate warning.**
   - Add the same expense twice (same amount, account and day). The second time a yellow warning lists the first one, and nothing is saved.
   - Click **It's not a duplicate — save anyway**: it is saved, and its detail page says "Saved despite a duplicate warning".
5. **Correction history.**
   - Edit an entry's amount and category. Its detail page shows **Edited**, with the old values struck through and the new values next to them.
   - Delete the entry and restore it: both events are added.
6. **Failed / cancelled.** Mark an entry Cancelled: it stops counting, and the Status filter finds it.
7. **Reconciliation.**
   - From an account page click **Reconcile**. Enter a statement date and closing balance, then tick the entries.
   - The cleared balance and the difference change as you tick. **Complete** works only at ₹0.00.
   - Once complete, try to delete a ticked transaction: it is refused. Its edit page warns about the completed reconciliation.
   - Start the next reconciliation: it starts from the previous statement balance and no longer lists the cleared entries.
   - Delete an in-progress reconciliation and restore it from **Recycle Bin**.
   - A credit card: purchases show as +, and refunds and bill payments as −, against the amount owed.
8. **Privacy.** As a second user, and as an Admin, open a first-user URL such as `/my/reconciliations/<id>` or `/my/transactions/create?refund_of=TXN-000001`: it returns **Not found**.
9. **Mobile width.** Check that the split rows, the refund form and the reconciliation table work on a phone-width screen.

## Phase 6 status — merged into development

Phase 6 adds financial masters, account management and core transactions. It covers:

- banks (BNK), bank and cash accounts (ACC), and credit, debit and prepaid cards (CRD), as basic records
- payees and payers (CON), and income and expense categories with one level of subcategories
- the five system categories every account gets
- the admin payment-method list
- income, expense and transfer transactions (TXN), with balances recalculated inside the same database transaction
- this month's income and expense totals, and the nightly `pmm:verify-balances` check
- delete (Recycle Bin view), restore and permanent delete on each module's own screens

Icons: the app now uses **Lucide** (lucide.dev/icons, bundled locally from `lucide-static`) instead of Bootstrap Icons. Write `<i class="icon-wallet" aria-hidden="true"></i>`; after upgrading `lucide-static`, run `npm run icons`. Icons are drawn as SVG, so their line thickness is one setting: `--pmm-icon-stroke` in `resources/css/tokens.css` (1.5 now; Lucide's default is 2). After pulling, run `npm ci` and `npm run build`.

Like Phase 5, it was written in a build environment that cannot install Composer packages or run Laravel.

**Verified in the build environment:**

- `php -l` passes on every PHP file.
- The new money helpers were run directly with PHP.
- The account and card balance SQL was run on MariaDB 10.11 against fictional rows, and gave the expected figures.
- Every new Blade view has balanced directives and component tags.

**Pending your local run:** `php artisan test`, `run.sh`, `pint --test`, and the Phase 6 checklist below in a browser.

**Deferred by the roadmap:**

- duplicate warnings, correction history, splits and reconciliation → Phase 7
- dashboard figures → Phase 10
- exports → Phase 11
- attachments → Phase 13
- the unified Recycle Bin screen and the 60-day purge → Phase 14
- tags and global search

## Update a Phase 5 install to Phase 6 (Windows 11 + XAMPP)

1. **Get the code.** In GitHub Desktop, fetch, switch to **phase-6** and pull.
2. **Database, assets and caches.** Phase 6 adds no migrations and no new settings. Run these in the repository folder:

   ```powershell
   php artisan config:clear
   php artisan migrate                       # expect "Nothing to migrate"
   php artisan pmm:ensure-system-categories  # gives existing accounts the 5 system categories; safe to repeat
   npm ci
   npm run build
   php artisan route:list --path=my          # the new workspace routes
   ```

   Never run `migrate:fresh`, `db:wipe` or any reset against `pmm_development`.

3. **Run the application.** Use the same terminals as Phase 5: `php artisan serve` and `php artisan queue:work`. `php artisan schedule:work` also runs the nightly `pmm:verify-balances` at 02:15. You can run that check by hand at any time:

   ```powershell
   php artisan pmm:verify-balances --dry-run   # reports differences between cached and recalculated balances
   php artisan pmm:verify-balances             # repairs them; the log shows references only, never amounts
   ```

4. **Automated tests.**

   ```powershell
   php artisan config:clear
   php artisan test                         # includes tests/Feature/Finance (Phase 6)
   vendor\bin\pint --test
   ```

   Also run the Phase 3 SQL regression from Git Bash. Expect `189 / 189` (Phase 6 does not change the schema):

   ```bash
   bash database/sql/tests/run.sh
   ```

   `php artisan test` uses its own temporary `pmm_autotest_*` database. It never touches `pmm_development`.

## Phase 6 manual testing checklist

Use fictional names and amounts only.

1. **Accounts → Banks.** Add a bank, with an IFSC such as `ABCD0123456`. Adding the same name again is refused.
2. **Accounts.**
   - Add a bank account. The last 4 digits are optional, and a full number is refused.
   - Add a cash account with an opening balance and date.
   - Both show in the list and the totals cards.
3. **Cards.**
   - Add a credit card with a limit and an opening outstanding amount. The tile shows the outstanding amount, the progress bar and the available credit.
   - Add a debit card linked to the bank account.
   - Add a prepaid card with an available balance.
4. **Categories.**
   - The five system categories show a lock badge. Rename one; archiving or deleting it is refused.
   - Add an expense category and a subcategory. A sub-subcategory is refused.
5. **Payees and payers.** Add one.
6. **Transactions.**
   - **Expense from the bank account.** Change the type switch and check that the fields change. Check that "Save and add another" returns to the form. The account balance goes down.
   - **Expense on the credit card.** The outstanding amount goes up; the bank balance does not change.
   - **Expense on the debit card.** The linked bank account's balance goes down.
   - **Income into cash.** Choosing a card is not offered, and is refused if forced.
   - **Transfer from bank to credit card (bill payment).** The outstanding amount goes down, and the monthly income and expense totals do not change.
   - **Pending entry.** It shows in the list but does not change any balance until you edit it to Completed.
   - **Date before the opening date.** The entry is refused.
   - **Detail page.** It shows "Happened on" (your local time) and "Recorded on".
7. **Filters.** On Transactions, try search, type, status and "More filters":
   - dates
   - account or card
   - category, including a parent category matching its subcategories
   - payee
   - payment method
   - amount range
   - sorting by date and amount
8. **Delete rules.**
   - Deleting an account, card, category or bank that is in use is refused, with a "close" or "archive" hint.
   - Close the account: it can no longer be chosen for new entries, but its old entries can still be edited.
9. **Recycle Bin views.**
   - Delete a transaction: balances go back. It shows under **Recycle Bin**. Restore it: balances return.
   - Delete it again, then **Delete permanently**: you must type `DELETE`.
   - Restoring a transaction whose account is in the Recycle Bin is refused until the account is restored.
10. **Admin → Payment methods** (Super Admin):
    - Add, rename, reorder and deactivate a method. A deactivated method is no longer offered on the transaction form.
    - Deleting a method that is in use is refused.
    - The page shows only "In use: Yes/No", never amounts or users.
11. **Privacy.** Sign in as a second user, and also as an Admin. Open a first-user URL such as `/my/transactions/TXN-000001`: it returns **Not found**, and none of the first user's records appear in their lists.
12. **Mobile width.** Check that the lists, the card tiles and the transaction form work on a phone-width screen.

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
- [ ] The Super Admin and every Admin land on Administration, a Regular User on the personal dashboard.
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
