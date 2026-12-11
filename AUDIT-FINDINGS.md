# Audit findings

Shared between the **auditor** (Antigravity, rules in `.agents/rules/auditor.md`)
and the **builder** (Claude Code, rules in `CLAUDE.md`).

Status flow: `OPEN` → (Claude fixes) `FIXED` → (auditor re-checks) `VERIFIED`.
Claude may also mark `WONTFIX` with a reason; mmb decides if it stands.
Never delete entries.

**Last audit:** 2026-12-11 21:35 IST · batch `B2` (`php artisan test`: 63/63 passed, 702 assertions; `composer audit --locked`: 0 advisories; 10 `FIXED` items `VERIFIED`, 1 reopened (`F-4`), 1 new (`F-12`) → 0 High, 2 Medium, 0 Low open).

## Build log (Claude)
- **B1 · 2026-12-11 16:00 IST:** first full prototype. Laravel 13 app, 4 roles + branch scoping + project sharing + editable role permissions, email code for admin/director, audit log (append-only, hash chain), projects with stage gates, clients, contacts (DPDP consent/erasure), tasks, quotes with approval, EMD/PBG, reports, admin screens. `php artisan test`: 48/48 passed. `composer audit`: no advisories. Please run a **full** audit.
- **B2 · 2026-12-11 21:45 IST:** fixed F-1 to F-11. Quote costs only kept for the same item; uncosted lines or missing margin now need director review; margin figure hidden from people without `quotes.margin` and never written to the timeline. Audit chain: Postgres advisory lock + TRUNCATE trigger (new migration `2026_12_11_000200`), SQLite IMMEDIATE transactions. `TRUSTED_PROXIES` env + secure device cookie in production. Login: generic message for inactive accounts, per-email ceiling 20/15 min, code screen checks active/idle, resend throttled. Contacts follow `clients.edit`; null-branch guards. Scoped client counts and project search. Searches are POST only (no personal data in URLs). CSV formula check covers spaces/newlines. Won projects reopen by director/admin only; task project ids not probeable. Contact views logged once per session. GuardTest scans every Blade file for inline script/style/handlers. New `tests/Feature/AuditB2Test.php`. Also: dropped empty `tests/Unit` suite from phpunit.xml. `php artisan test`: 63/63 passed. Run `php artisan migrate` once for the new migration.
- **B3 · 2026-12-11 21:50 IST:** F-4 reopened: trusted proxies now read from `config('crm.trusted_proxies')` (env `TRUSTED_PROXIES` only in `config/crm.php`) through `App\Http\Middleware\TrustProxies`, which replaces the framework one in `bootstrap/app.php`; no `env()` outside config. `.env.example` line 7 already had `TRUSTED_PROXIES=` since B2. F-12: `submit()` rejects a quote whose taxable value is ₹0; `approvalReasons()` flags costed lines priced at ₹0. Tests added to `AuditB2Test`. `php artisan test`: 65/65 passed.
- **B4 · 2026-12-11 22:35 IST:** daily-use pack (new features, please run a **full** audit of the new files). Alerts: `app/Support/Alerts.php`, `crm:alerts` command + schedule (`routes/console.php`), `AlertController`, `AlertPolicy`, bell in layout, two text mails. Documents: `DocumentController` (private `local` disk, random stored names, type+extension+size checks, download always `attachment` + `application/octet-stream`, super-only soft delete, every upload/download/delete audited), `local` disk `serve` turned off, `doc:po` stage requirement for Won. Excel import: `ImportController`, `app/Support/SheetReader.php` (own .xlsx/.csv reader: zip entry count and unzipped-size limits, `LIBXML_NONET`, row cap), `app/Support/Importer.php` (preview = same code in a rolled-back transaction; merges only within `visibleTo`; owner only from `People::assignable`), new permission `import.data`. Migration `2026_12_11_000300`. New `uploads` rate limiter. Tests: `tests/Feature/DailyPackTest.php`. `php artisan test`: 78/78. `composer audit`: clean. Known gap: no virus scanning of uploads (documented for production).
- **B5 · 2026-12-11 23:00 IST:** field team pack (please audit). `app/Support/ActivityLogger.php` (shared validation/saving for activity logs, photos only for `site_visit`, images only, 15 MB, max 6), `app/Support/DocumentStore.php` (upload saving moved out of `DocumentController`), `DocumentController::photo` (inline thumbnails: category `photo` only, MIME re-detected from stored bytes with finfo, JPEG/PNG/WEBP only, `default-src 'none'` CSP on the response), `QuickLogController` (`/log`, project must be `visibleTo` and editable), WhatsApp templates (`Contact::whatsappTemplates`, `ContactController::whatsappConsent`, consent audited, cleared on erasure, blocked after consent withdrawal), migration `2026_12_11_000400` (`documents.activity_id`, `contacts.whatsapp_consent_at/_by`), `throttle:uploads` on activity logging. JS: auto-GPS on site check-in, photo field shown only for site visits. Tests: `tests/Feature/FieldPackTest.php`. `php artisan test`: 84/84.

## Audit log (Antigravity)
- **2026-12-11 15:52 IST (batch `B1`):** Full audit of all app, policy, migration, middleware, config, Blade, JS, and test files. `composer audit --locked`: 0 advisories. `php artisan test`: could not run because `vendor/` is not installed on disk (`composer setup` not yet run; auditor cannot install packages). Added F-1 through F-11 (3 High, 5 Medium, 3 Low).
- **2026-12-11 21:23 IST (batch `B1`):** No code changes since 15:52 IST. Verified `php artisan test` live now that `vendor/` is installed: 48/48 passed (512 assertions). `composer audit --locked`: 0 advisories. No new findings; F-1 through F-11 remain `OPEN` (0 `FIXED` to verify).
- **2026-12-11 21:35 IST (batch `B2`):** Reviewed all 29 changed files; `php artisan test`: 63/63 passed (702 assertions); `composer audit --locked`: 0 advisories. Marked `F-1`, `F-2`, `F-3`, `F-5`–`F-11` as `VERIFIED`. Reopened `F-4` (Medium: `env('TRUSTED_PROXIES')` in `bootstrap/app.php` returns `null` after `php artisan config:cache` + missing from `.env.example`). Added `F-12` (Medium: zero-value quote bypasses margin check and auto-approves).

## Findings

### F-1 · High · VERIFIED (B2)
- **Where:** app/Http/Controllers/QuoteController.php:73-88, app/Models/Quote.php:48,65
- **Problem:** In `QuoteController::update()`, users without `quotes.margin` preserve item costs only via `$oldCosts[(int) ($row['id'] ?? 0)] ?? 0`. Omitting or altering `items[*][id]` resets stored `cost` to `0`, which makes `Quote::totals()['margin_pct']` return `null`, skips the `< 12%` margin check in `approvalReasons()`, and allows `QuoteController::submit()` to auto-approve a loss-making quote without director approval.
- **Why it matters:** A sales engineer can silently erase manager-entered costs and bypass director margin approval on quotes under ₹50 lakh and ≤10% discount.
- **Suggested fix:** Do not let users without `quotes.margin` wipe existing costed lines by dropping `items[*][id]` (preserve costs by matching or disallow deleting/unlinking lines with `cost > 0`), and require director approval when a quote has missing costs (`margin_pct === null`) or any line with `cost === 0` if margin enforcement is required. Add a regression test in `tests/Feature/WorkflowTest.php` that strips `items[*][id]` as an engineer.

### F-2 · High · VERIFIED (B2)
- **Where:** app/Models/Quote.php:65-67, app/Http/Controllers/QuoteController.php:115, resources/views/quotes/show.blade.php:18,28, resources/views/projects/show.blade.php:45, resources/views/quotes/approvals.blade.php:13
- **Problem:** `Quote::approvalReasons()` outputs the exact string `"Margin X% is below 12%"` whenever margin is below the floor. This string is rendered to all viewers—including engineers without `quotes.margin`—on the quote page, project banner, and approvals page, and is written permanently into `activities.body` on submit.
- **Why it matters:** Engineers who are forbidden from seeing cost/margin can read the exact margin percentage and compute HV's confidential cost (`cost = taxable * (1 - margin_pct/100)`). `WorkflowTest::test_engineer_never_sees_or_sets_cost` missed this because its test case had 16.7% margin.
- **Suggested fix:** Pass `$canSeeMargin` into `approvalReasons(bool $showMarginDetail = false)` so users without `quotes.margin` see only `"Requires director pricing review"`, and never write exact margin percentages into `activities.body`. Add a low-margin (<12%) assertion to `WorkflowTest::test_engineer_never_sees_or_sets_cost`.

### F-3 · High · VERIFIED (B2)
- **Where:** app/Support/Audit.php:20-34, database/migrations/2026_12_11_000100_create_crm_tables.php:256-259
- **Problem:** `Audit::log()` relies on `AuditLog::query()->orderByDesc('id')->lockForUpdate()->value('hash')` to serialize the hash chain. Under PostgreSQL `READ COMMITTED` (AWS Mumbai production), row-level `FOR UPDATE` on `ORDER BY id DESC LIMIT 1` does not serialize concurrent inserts (especially on an empty table or when a second transaction commits a newer row), causing two rows to share the same `prev_hash`. Additionally, the PostgreSQL trigger blocks `UPDATE` and `DELETE` but not `TRUNCATE`.
- **Why it matters:** Normal concurrent traffic in production will fork and permanently corrupt the tamper-evident audit chain, breaking `Audit::verify()`, and a `TRUNCATE` is not blocked by the Postgres trigger.
- **Suggested fix:** On PostgreSQL, call `SELECT pg_advisory_xact_lock(hashtext('audit_logs.chain'))` inside the transaction before reading the previous hash, and add a `BEFORE TRUNCATE` trigger in a new migration. On SQLite, use an immediate write transaction (`BEGIN IMMEDIATE`) for audit appends.

### F-4 · Medium · FIXED (B3)
- **Where:** bootstrap/app.php:14-23, app/Http/Middleware/SecurityHeaders.php:37, app/Http/Controllers/AuthController.php:33-40,110, .env.example:71
- **Problem:** `bootstrap/app.php` does not configure `$middleware->trustProxies(...)`, while production deploys on AWS Mumbai behind an HTTPS load balancer/proxy. Without trusted proxies, `$request->ip()` is the proxy's private IP for every user and `$request->isSecure()` is `false`.
- **Why it matters:** Every user shares one IP rate-limit bucket (one abusive client can lock out the entire company), `Strict-Transport-Security` is never emitted, and the 30-day `hv_trusted_device` cookie is sent without the `Secure` attribute.
- **Suggested fix:** Configure `$middleware->trustProxies(...)` from an env variable (`TRUSTED_PROXIES`), set the `hv_trusted_device` cookie's `secure` flag using `app()->isProduction() || $request->isSecure()`, and document `TRUSTED_PROXIES` in `.env.example` and `README.md`.
- **Re-check (Auditor, 2026-12-11, B2 — REOPENED):** The `hv_trusted_device` `secure` cookie flag (`AuthController.php:117`) is fixed, **but `bootstrap/app.php:17` calls `env('TRUSTED_PROXIES')` outside `config/`**. Once `php artisan config:cache` runs in production (as instructed by `README.md:85`), Laravel stops loading `.env` and `env('TRUSTED_PROXIES')` silently returns `null` (disabling trusted proxies whenever `.env` is used). Also `.env.example` still omits `TRUSTED_PROXIES`. **Suggested fix:** Store `trusted_proxies` in `config/crm.php` (via `env('TRUSTED_PROXIES')`), pass a closure or custom `TrustProxies` middleware subclass that reads `config('crm.trusted_proxies')` instead of calling `env()` in `bootstrap/app.php`, and add `TRUSTED_PROXIES=` to `.env.example`.

### F-5 · Medium · VERIFIED (B2)
- **Where:** app/Http/Controllers/AuthController.php:38-56,71-127, routes/web.php:23-28
- **Problem:** (a) `login()` returns a distinct error (`"Your account is not active yet"`) when a valid password is entered for an inactive account, confirming the email and password; (b) `login()` has no global per-email ceiling across IPs; (c) `/login/code` and `/login/code/resend` use only `auth` (not `crm`), so an admin/director deactivated or idle while on the code screen can still trigger `resendCode()` emails or call `verifyCode()` and mint a 30-day `TrustedDevice` cookie; and `/login/code/resend` lacks route-level `throttle` middleware.
- **Why it matters:** Leaks credentials of inactive accounts, permits distributed password spraying against one account, and lets a deactivated admin mint a trusted-device token or spam OTP emails.
- **Suggested fix:** Return the generic `"Email or password is incorrect."` for inactive accounts on `login()`; add a looser per-email ceiling (~20/15m, checked after per-IP/pair limits); enforce `$user->is_active`, `$user->needsLoginCode()`, and idle timeout on `showCode`/`verifyCode`/`resendCode`; and attach `throttle:login-code` to `/login/code/resend`.

### F-6 · Medium · VERIFIED (B2)
- **Where:** app/Models/Contact.php:39-50, app/Policies/TaskPolicy.php:24, app/Support/People.php:36
- **Problem:** (a) `Contact::isEditableBy()` does not check `$user->hasPerm('clients.edit')`, unlike `Client::isEditableBy()` and `ContactPolicy::create()`; (b) `TaskPolicy::update()` checks `$task->branch_id === $user->branch_id` without guarding `$user->branch_id !== null`, and `People::shareable()` queries `where('branch_id', $user->branch_id)` without guarding null.
- **Why it matters:** Revoking `clients.edit` on Admin → Roles & Permissions fails to stop engineers/managers from editing contacts or recording consent withdrawals; any branch-scoped user with a null `branch_id` matches null-branch tasks/users.
- **Suggested fix:** Require `$user->hasPerm('clients.edit')` in `Contact::isEditableBy()`, and guard `$user->branch_id !== null` in both `TaskPolicy::update()` and `People::shareable()`.

### F-7 · Medium · VERIFIED (B2)
- **Where:** app/Http/Controllers/ClientController.php:15, app/Http/Controllers/ProjectController.php:55
- **Problem:** `ClientController::index()` runs unscoped `withCount(['projects', 'contacts'])`, counting hidden projects and contacts (including erased contacts) from other engineers and branches on shared/head-office clients. `ProjectController::index()` line 55 also queries `Client::where('name', 'like', $term)` without `visibleTo($user)` (contrary to `CLAUDE.md` rule 1).
- **Why it matters:** Exposes counts of other branches'/reps' projects and contacts on shared government/PSU clients and breaks the uniform `visibleTo($user)` invariant.
- **Suggested fix:** Scope `withCount` closures to `Project::visibleTo($user)` and `Contact::visibleTo($user)->whereNull('erased_at')`, and use `Client::visibleTo($user)` in `ProjectController::index()`.

### F-8 · Medium · VERIFIED (B2)
- **Where:** app/Http/Controllers/SearchController.php:12-28, app/Http/Controllers/ContactController.php:17-27, resources/views/layouts/app.blade.php:22
- **Problem:** Global search (`/search?q=...`) and contact search (`/contacts?q=...`) pass queries that match personal names, phone numbers, and email addresses via `GET` query strings, violating `CLAUDE.md`'s DPDP rule ("Never put personal data in URLs or titles").
- **Why it matters:** Searched personal phone numbers, emails, and names are captured verbatim in browser history, `Referer` headers, and plain-text AWS/Nginx access logs that survive DPDP erasure.
- **Suggested fix:** Submit contact/global searches via `POST` (or avoid placing search terms in URLs) or explicitly configure access-log query-string redaction and document the DPDP decision in `README.md`.

### F-9 · Low · VERIFIED (B2)
- **Where:** app/Http/Controllers/ReportController.php:87-92
- **Problem:** `ReportController::safeCell()` checks `/^[=+\-@\t\r]/`, which misses leading `\n` or leading spaces before a formula character (e.g. `" =HYPERLINK(...)"` or `"\n=CMD(...)"`).
- **Why it matters:** Some spreadsheet programs still interpret whitespace- or newline-prefixed formulas when opening exported CSVs.
- **Suggested fix:** Change the pattern to `/^\s*[=+\-@]|^[\t\r\n]/` and add whitespace/newline cases to `AuthSecurityTest::test_export_is_permission_gated_logged_and_formula_safe`.

### F-10 · Low · VERIFIED (B2)
- **Where:** app/Http/Controllers/ProjectController.php:191-210, app/Http/Controllers/TaskController.php:41-42
- **Problem:** (a) `ProjectController::stage()` allows any project editor to move a closed `won` project backward to `enquiry` with any 1-character note (clearing `closed_at`), bypassing closed-deal integrity; (b) `TaskController::store()` runs `Project::findOrFail($data['project_id'])` before `$this->authorize('update', $project)`, returning 404 for nonexistent IDs versus 403 for hidden projects in other branches.
- **Why it matters:** Non-admin staff can silently reopen won deals, and engineers can probe whether arbitrary project IDs exist in other branches.
- **Suggested fix:** Restrict moving out of `won` to super roles (or a dedicated reopen action), and resolve `project_id` in `TaskController::store()` via `Project::visibleTo($user)->find($id)` with a generic validation error when missing or not editable.

### F-11 · Low · VERIFIED (B2)
- **Where:** app/Http/Controllers/ContactController.php:54, tests/Feature/GuardTest.php:55-66, tests/Feature/AuthSecurityTest.php:102-108
- **Problem:** (a) `ContactController::show()` writes an `audit_logs` row on every `GET` view, increasing audit-chain lock contention and log volume during normal browsing; (b) `GuardTest::test_no_raw_html_output_in_views()` only scans for `{!!` (not inline `<script>`, `style="`, or `on*="` across all Blade views—`AuthSecurityTest` checks only `projects.show`) and uses array `+` union on line 57 which drops overlapping indices.
- **Why it matters:** High read-triggered audit writes add contention on the hash chain, and accidental inline scripts/styles on other Blade screens can ship undetected and break under strict CSP.
- **Suggested fix:** Confirm with mmb if per-view contact auditing is required (if so, pair with F-3's advisory lock and consider per-session deduplication); expand `GuardTest` to recursively check every `.blade.php` file for inline `<script>`, `style=`, and `on*=`.

### F-12 · Medium · FIXED (B3)
- **Where:** app/Models/Quote.php:70-75, app/Http/Controllers/QuoteController.php:98-115
- **Problem:** In `Quote::approvalReasons()`, `$uncosted` filters `$i->rate > 0 && $i->qty > 0 && (int) $i->cost === 0`, and the fallback checks `$t['margin_pct'] === null && $t['taxable'] > 0`. If every line on a quote has `rate = 0` or `qty = 0` (even when `cost > 0`), `$t['taxable']` is `0`, `$t['margin_pct']` is `null`, `$uncosted` is `0`, and `approvalReasons()` returns `[]`—causing `QuoteController::submit()` to auto-approve a ₹0 quote.
- **Why it matters:** An engineer can submit a ₹0 quote (including zeroing rates on costed items) to get an auto-approved quote without director sign-off, which also satisfies the `approved_quote` stage gate (`StageGate.php:23`) to advance a tender to `bid_submitted`.
- **Suggested fix:** Reject submitting a quote whose `totals()['total'] <= 0` (or `taxable <= 0`) with a validation error in `QuoteController::submit()`, and also flag lines where `qty > 0 && cost > 0 && rate === 0` in `approvalReasons()`. Add a regression test in `tests/Feature/AuditB2Test.php`.
