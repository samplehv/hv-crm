# HV CRM (prototype)

Sales CRM for HV Airconditioning Systems Pvt. Ltd.: tenders and direct
projects, clients, contacts, tasks, BOQ quotes with director approval, EMD and
PBG tracking, weekly review and reports. Built in Laravel to the finalised HV
design (`D:\CLAUDE\hv-crm\DESIGN.md`), phone first.

**All data in this prototype is fake.** Never load HV's real customer data on mmb's accounts.

## Run it on your PC (Windows, Laravel Herd)

Open a terminal in this folder (`D:\CLAUDE\hv-crm-app`) and run once:

```powershell
composer setup
```

That installs packages, creates `.env`, and builds a fresh local database
with demo data. Then start it:

```powershell
php artisan serve
```

Open http://127.0.0.1:8000. To reset the demo data at any time: `php artisan migrate:fresh --seed`.

### Demo accounts (password for all: `Demo-password-2026`)

| Email | Role | Branch |
|---|---|---|
| admin@demo.test | Admin | all |
| director@demo.test | Director | all |
| manager.delhi@demo.test | Sales manager | Delhi |
| manager.noida@demo.test | Sales manager | Noida |
| rohit@demo.test, priya@demo.test | Sales engineer | Delhi |
| imran@demo.test | Sales engineer | Noida |

Admin and director get a 6-digit sign-in code by email on a new device. On
your PC no email is sent: the code is written to `storage\logs\laravel.log`
(search for "sign-in code"). Tick "Trust this device" to skip it for 30 days.

### Alerts on your PC
Alerts are made by a scheduled job. To see them, either run it once now:
`php artisan crm:alerts --summary` (the summary email goes to `storage\logs\laravel.log`),
or leave `php artisan schedule:work` running in a second terminal. In production a cron
line runs `php artisan schedule:run` every minute.

### Run the tests
```powershell
php artisan test
composer audit
```

## What's in it
- **My Day:** follow-ups due, bids due this week, approvals waiting, EMD/PBG alerts, stale projects, pipeline numbers with a trend line.
- **Projects:** tender (8 stages) and direct (5 stages) pipelines, card list or board, saved views (mine, bids this week, no activity 14 days, won, lost). Project page: highlights, stage bar, "to move to the next stage, fill…" checklist with inline fields and tips, activity log (call, WhatsApp, visit with GPS, note) with next follow-up, tasks, quotes, EMD/PBG, and access/sharing.
- **Quotes (BOQ):** revisions R0, R1…, sections, HSN codes, GST, discount, margin (managers/admin only), print, and a real PDF download (dompdf) with HV letterhead, CGST+SGST or IGST from the place of supply, a GST summary by rate and the amount in words. Lines can be added from the **price list** (avatar menu or Menu > Price list), which carries the list cost even for people who can't see cost. Approved quotes can be **emailed** as a PDF to one of the client's contacts (only contacts with an email who haven't withdrawn consent; reply-to is the sender; logged; marks the quote sent). Over 10% discount, over ₹50 lakh, or margin under 12% goes to the director; nobody approves their own quote. Approved revisions are locked.
- **Clients:** clients, consultants (projects specified, win rate) and competitors (who beat us).
- **Contacts:** call / WhatsApp / email buttons, consent and source panel, consent withdrawal, erasure (admin/director).
- **Reports:** pipeline by stage, lost reasons, win rate by sector, competitors, consultants, pipeline by owner, "what changed this week" for the Monday review, logged Excel (CSV) export.
- **Alerts (bell icon):** bid due in 3 days, EMD/PBG at 30/15/7/1 days and on the day, no activity for 14 days (escalated to the branch manager after 21), overdue tasks. Urgent ones (bid due within a day, EMD/PBG tomorrow) are emailed at once; the rest arrive in one 9 AM summary email.
- **Documents:** per-project files (tender, BOQ, drawings, quotation, PO/LOA, EMD/PBG, photos; PDF, Excel, Word, images, DWG up to 25 MB). Stored privately, downloaded only by people who can see the project, every download logged. Only admin/director can remove a file (soft delete, logged). "Won" needs a PO / LOA document.
- **Field team:** "Site check-in" on a project (or + > Site check-in on a phone) records GPS and up to 6 site photos, shown as thumbnails in the activity log. One-screen "Log a call or visit" page. WhatsApp message templates (site visit, quote follow-up, pre-bid queries, thank you) open WhatsApp on the engineer's phone with the text filled in; they appear only after the contact's WhatsApp consent is recorded (DPDP), and switch off if consent is withdrawn. Template texts are in `config/crm.php`.
- **Management:** Targets page (avatar menu or Reports): monthly order-value targets per person for the April-March year, set by admin/director, and by managers for their own engineers; progress for this month, last month, quarter or year (everyone sees only their scope; engineers see their own). Win/loss analysis by lost reason, competitor, client sector, requirement type, branch, owner or lead source. Monthly report page (print or save as PDF) and an email to director and admin on the 1st with the headline numbers and the link (`php artisan crm:monthly-report` to send it now).
- **Service & AMC:** AMC contracts per client and site (comprehensive or labour only, value, PM visits a year), PM visits done vs due, one-click renewal for the next year, reminders at 60/30/15/7 days and on the end date to the owner and branch manager. Service tickets (complaints and PM visits) with priority, response target (critical 4 h, high 24 h, normal 48 h, low 96 h), assignee, status, and a note needed to resolve; overdue tickets alert the assignee (critical ones by email at once). Same visibility as projects; the assignee also sees the ticket.
- **Excel import:** clients, contacts and projects from .xlsx or .csv (template provided). Preview first, nothing saved until confirmed; merges existing clients/contacts, skips existing projects. Permission "Import from Excel" (admin/director by default).
- **Admin:** users (activate, role, branch, password reset, forget devices), roles and permissions matrix, branches, audit log with tamper check, DPDP data requests.

## Roles
Admin and director have the same authority. Sales managers see their branch;
sales engineers see their own records. Admin can widen or narrow that per role
and toggle each permission (Admin → Roles and permissions). Admin can share
any project with anyone; a sales manager can share their branch's projects
with their branch engineers (view only or edit).

## Assumptions made before HV confirmed (change in `config/crm.php`)
- Tender stages, required fields and probabilities as drafted for Amit (B4); direct pipeline Enquiry → Site survey → Quote sent → Negotiation → Won (B6).
- Approval: discount over 10% or total over ₹50 lakh (B9); margin floor 12% (C6).
- Lost reasons: Price, Technical, Tender cancelled, No bid, Other (B8).
- Screens say **Project** and **Client** (mmb, 11 Dec 2026).
- Idle sign-out after 30 minutes (E7). Alert rules and timing as in J1-J3; documents J4-J6; import J7-J8.
- Clients (companies) are visible branch-wide; contacts (people) follow the record scope, because they hold personal data.
- Quote PDF uses placeholders for HV's GSTIN, address, phone and email (C4, K1): set `CRM_COMPANY_*` in `.env`. HV's state is Delhi, so Delhi supplies get CGST+SGST and others IGST (K2).
- GST rates offered: 0, 5, 18 and 40% under GST 2.0, plus 12 and 28% for older quotes. Air conditioners (HSN 8415) and services are 18% since 22 Sep 2025.
- AMC and service rules as in K5-K10: response targets by priority, reminder days, engineers can assign tickets only to themselves.

## Not in the prototype yet
Passkeys for the admin, Hindi UI, tender tracker (pre-bid dates, corrigenda) and competitor L1 prices (held off), WhatsApp Business API, virus
scanning of uploads (add ClamAV or an AWS scanner in production).
The monthly report is still a print-friendly page (Save as PDF); quotes use dompdf for real PDFs.

## Production checklist (AWS Mumbai)
`APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=info`,
`SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, HTTPS only,
`TRUSTED_PROXIES` set to the load balancer's subnet (so rate limits see real IPs),
`DB_CONNECTION=pgsql` (managed PostgreSQL; the audit-log trigger is created
for Postgres too), `MAIL_MAILER=ses`, a real `MAIL_FROM_ADDRESS`, never run the
seeder, nightly backups, `composer install --no-dev --optimize-autoloader`,
`php artisan config:cache route:cache view:cache`.
Also: `AWS_DEFAULT_REGION=ap-south-1`, `CRM_DOCUMENTS_DISK=s3` (private bucket in
Mumbai), `DB_SSLMODE=verify-full` with `DB_SSLROOTCERT` set to the RDS CA bundle,
the `CRM_COMPANY_*` letterhead values and `CRM_GRIEVANCE_*` for the privacy page.

**DPDP Rules 2025:** most duties apply from May 2027 (18 months after the Rules
were notified on 14 Nov 2025). Keep logs and the personal data needed to investigate
misuse for **one year** (rule 6). After a personal data breach, tell the affected
people without delay and send the Data Protection Board a full report within
**72 hours** (rule 7). The privacy page lists the rights, the grievance officer and
the Board complaint route (rule 3). Erasure in the CRM also blanks the person's
name, phone and email where they were typed into notes, tasks, tickets and quotes.

**CERT-In Directions (April 2022):** keep logs for 180 days on storage in India
(`LOG_CHANNEL=daily`, `LOG_DAILY_DAYS=365` covers this and the DPDP year, plus
CloudWatch retention of 365 days if logs are shipped there; keep ALB access logs in
an S3 bucket in Mumbai for the same time, as the app stores IPs only as hashes); keep server clocks synced to NTP (Amazon Time Sync, IST
shown in the app); report cyber incidents to CERT-In within 6 hours of noticing
them (incident@cert-in.org.in). Name who at HV does this before go-live.

Before go-live, run free checks: an OWASP ZAP
baseline scan, SSL Labs and Mozilla Observatory, and `composer audit`. A VAPT by
a CERT-In empanelled firm is recommended but not legally required for an
internal CRM; it is HV's call and cost (for example if a PSU client asks). At handover everything moves to HV's own AWS
and GitHub accounts.

Scheduler (one cron line, `php artisan schedule:run` every minute) runs alerts,
the monthly report and `crm:cleanup` (abandoned import files, old sign-in codes,
expired trusted devices). Production must use a real mailer (SES): with
`MAIL_MAILER=log` the admin sign-in codes would be written to the log file.

Searches are sent by POST, so names, phones and emails never appear in URLs,
browser history or access logs (DPDP).
