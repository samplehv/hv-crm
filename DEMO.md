# HV CRM demo script (about 20 minutes)

Before the meeting: in `D:\CLAUDE\hv-crm-app` run `php artisan migrate:fresh --seed`, then `php artisan serve`. Open http://127.0.0.1:8000 in two browser windows (one normal, one private) so you can switch users quickly. Every password is `Demo-password-2026`. All names and numbers are made up.

## 1. The engineer's day (Rohit, `rohit@demo.test`), 4 minutes
- **My Day:** "This is what an engineer sees at 9 AM: follow-ups due, bids due this week, quiet projects."
- **Bell icon:** bid due, AMC ending, an overdue service ticket. "Nobody has to remember dates; the CRM nags them, and emails anything urgent."
- **Projects:** Rohit sees only his own projects. Open *OPD block VRF and ventilation*: stage bar, the checklist that blocks a stage until the EMD or the approved quote is in, activity log, documents.
- **Phone:** shrink the window. Tap **+**, then **Site check-in**: GPS and photos from site. Show a WhatsApp template on a contact who gave consent.

## 2. A quote from the price list (Meera, `manager.delhi@demo.test`), 5 minutes
- Open *Tower B VRF – floors 4 to 12*, then the **Quotes** tab, then **BOQ R0**.
- **Add from price list:** pick "Ducted indoor unit 3 TR", then **Add**. "Rates, HSN and GST come from HV's price list. Engineers never see the cost, but the margin check still works."
- Point at the total: over ₹50 lakh, so it goes to the director. **Send for approval**.
- Open an approved quote (*OPD block…*, R0) and click **Download PDF**: letterhead, HSN, CGST + SGST split, GST summary, amount in words. (On a draft, changing *Place of supply* to another state switches it to IGST.)
- **Email PDF** to the client contact straight from the CRM, with a copy to yourself. The quote is marked sent and logged.

## 3. Approvals and control (Dev, `director@demo.test`), 3 minutes
- Sign in. A 6-digit code is needed (it's at the bottom of `storage\logs\laravel.log` on the PC; in the real system it arrives by email).
- **Quotes & approvals:** approve or reject Meera's quote with a note.
- **Admin > Roles and permissions:** "You decide who sees what. For example, untick *See cost and margin* for managers."
- **Admin > Audit log:** every change, who made it and when; the chain can't be edited.

## 4. After-sales (Meera again), 3 minutes
- **Service & AMC:** the critical ticket *Chiller 2 tripping* is overdue, sorted to the top.
- Open the AMC *OPD and ward blocks*: ends in 30 days, PM visits done vs due, one-click **Renew** for next year.
- **Log complaint** from the AMC page: priority sets the response time automatically.

## 5. Management view (Dev), 3 minutes
- **Reports:** pipeline by stage, win rate by sector, competitors who beat us.
- **Targets:** monthly targets vs achieved for the April to March year.
- **Win/loss** by reason and competitor. **Monthly report**: print or save as PDF; it's also emailed on the 1st.

## 6. Close and ask, 2 minutes
"Everything you saw is a working prototype with dummy data. To set it up for HV we need answers to a few questions." Then go through the open questions in the questions doc, sections A to K, starting with the ones marked as assumptions.
