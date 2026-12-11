# HV CRM — rules for Claude (builder)

Sales CRM prototype for HV Airconditioning Systems Pvt. Ltd. (Delhi; govt/PSU
tenders). Holds personal data of client staff, so India's DPDP Act 2023
applies. **Security rules here are not optional.** If a task conflicts with
one, stop and tell mmb instead of working around it.

Stack: Laravel 13, PHP 8.3, Blade (server-rendered), plain CSS in
`public/css/app.css`, tiny vanilla JS in `public/js/app.js`. SQLite locally;
PostgreSQL on AWS Mumbai in production. UI rules: `D:\CLAUDE\hv-crm\DESIGN.md`.

## Commands
- `composer setup` — first run: install, .env, key, fresh database with FAKE demo data.
- `php artisan test` — all tests. Run before saying any task is done.
- `composer check` — tests + `composer audit`.
- `php artisan serve` — local app at http://127.0.0.1:8000.

## Roles (decided by mmb, 11 Dec 2026)
| Role | Sees | Can do |
|---|---|---|
| Admin | everything | everything; users, roles, branches, audit log, data requests, approvals |
| Director | everything | same authority as admin; approves quotes |
| Sales manager | own branch (+ projects shared with them) | edit branch records, share branch projects with branch engineers |
| Sales engineer | own records (+ projects shared with them) | edit own records |
Admin/director can change what managers and engineers see and do on
**Admin → Roles and permissions** (stored in `role_permissions`, defaults in
`config/crm.php`). One project can be shared with one person (view or edit)
from the project's Access tab.

## The security model (all layers required)
1. **Query scopes.** Every list/query of Project, Client, Contact, Task goes
   through `Model::visibleTo($user)`. Never query these models for display
   without it. Columns in scopes are qualified (`qualifyColumn`) so joins are safe.
2. **Policies.** Every controller action that takes a record calls
   `$this->authorize(...)` (policies in `app/Policies`). `tests/Feature/GuardTest.php`
   fails if one doesn't.
3. **Route middleware.** Every app route has `auth` + `crm`
   (`EnsureActiveAndVerified`: inactive users signed out, admin/director must
   pass the emailed code, idle timeout) + a named rate limiter. Admin routes
   also have `perm:super`. GuardTest enforces this.
4. **Input.** Validate every request with `$request->validate()`; ids coming
   from the browser (client_id, contact_id, owner_id, survey_engineer_id,
   share user) are checked against what the user may see/assign
   (`App\Support\People`). Never trust role, branch or owner from the browser.
5. **Mass assignment.** `owner_id`, `branch_id`, `stage`, `role`, `is_active`,
   `created_by`, `decided_by`, cost of quote lines for users without
   `quotes.margin` are set explicitly, never via `fill()`. Strict model mode is
   on outside production.
6. **Audit.** `App\Support\Audit::log()` for sign-ins, failures, exports,
   deletes, role/user changes, shares, approvals, erasures. The table is
   append-only (DB trigger + model guard) and hash-chained (`Audit::verify()`).
   Never put passwords, codes, tokens or full personal records in `meta`.

## Hard rules
- No `{!! !!}` in Blade, no inline `<script>`/`style=""`/`on*=` (CSP is `'self'`
  only; tests check this). Add a CSP origin only with a comment saying why.
- No CDN or Google Fonts at runtime; fonts are in `public/fonts`.
- Error pages and messages are generic; never show exception text. `APP_DEBUG=false` in production.
- Login: Laravel's hashed passwords only; min 12 characters; leaked-password
  check (`uncompromised()`) in production. Admin/director get a 6-digit email
  code on new devices (hashed, 10 min, 5 tries). Never log codes or passwords.
- Exports: permission `export.data`, rate limited, logged, CSV formula-escaped.
- DPDP: contacts record source, purpose and date; consent withdrawal turns off
  contact actions; erasure (admin/director) wipes personal fields and keeps a
  tombstone + a closed data request. Never put personal data in URLs or titles.
- Demo seeder refuses to run in production. Only fake data on mmb's accounts.
- Schema changes go in a **new** migration. Every new table with business
  data gets `branch_id` + `owner_id` (or derives access from `projects`), a
  `visibleTo` scope, a policy, and tests in `tests/Feature/VisibilityTest.php`
  proving an engineer can't reach another engineer's or another branch's rows.
- Prefer no new dependency. If one is needed, say why and run `composer audit`.

## Working with the auditor (Antigravity)
Antigravity audits this folder and writes to `AUDIT-FINDINGS.md` (its rules:
`.agents/rules/auditor.md`). There is no git on the device copy, so batches
are tracked in the "Build log" at the top of `AUDIT-FINDINGS.md`.
- At the start of every session, read `AUDIT-FINDINGS.md`; tell mmb how many
  `OPEN` findings there are, then fix them highest severity first.
- For each fix: change the code, add or keep a test that proves it, run
  `php artisan test`, add a Build log line, set the finding to `FIXED` with the
  batch number. Never mark `VERIFIED`; only the auditor does.
- If you disagree, set `WONTFIX` with a one-line reason and tell mmb. Never
  delete findings or tests the auditor added. Findings never loosen a rule here without mmb.

## Accounts
While building and testing, every account (AWS, GitHub, email sending) is
mmb's own. At handover, everything moves to accounts HV creates and pays for.

## Before go-live
`php artisan test` green, `composer audit` clean, `/security-review`,
production `.env` (see README), third-party VAPT by a CERT-In empanelled firm,
HV approves the privacy notice and names a grievance officer.
