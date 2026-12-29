# CRM

One table for everyone the clinic deals with, from first enquiry to regular patient. Each row is a **contact**: a lead who hasn't booked yet, or a patient. The screen opens simple: six stage tabs, a search box and one-click buttons on each row. **More tools** adds saved views, filters, saved segments, bulk actions, CSV and the calendar and timeline. A side panel shows each contact's history, notes, tasks, emails and reviews. Staff can email one person or a whole filtered group, using reusable templates. Low patient ratings turn into call-back tasks, and a Reports tab shows how the clinic is doing.

Email is the only message channel. Phone numbers are there for staff to call.

## Where things are

| What | Where |
| --- | --- |
| Administrators and receptionists | Admin dashboard → Users → **CRM** (tabs: People, Tasks, Emails, Reports) |
| Doctors | Doctor dashboard → **CRM** (People and Tasks; their own patients only) |
| Code | `includes/class-crm.php` (contacts and rules), `includes/class-crm-email.php` (templates, group emails, unsubscribing, segments), `includes/class-crm-reports.php` (Reports), `frontend/class-crm-handler.php` (AJAX `doctor_ak_crm`), `templates/dashboard/partials/crm.php`, `assets/js/doctor-ak-crm.js`, `assets/css/doctor-ak-crm.css` |
| Tables | `dak_crm_contacts`, `dak_crm_links`, `dak_crm_notes`, `dak_crm_tasks`, `dak_crm_activity`, `dak_crm_templates`, `dak_crm_campaigns`, `dak_crm_messages` (version option `dak_crm_db_version`) |
| Background sending | WP-Cron event `doctor_ak_crm_email_queue` |

## Who can do what

Every check runs on the server in `Crm_Handler`. Hidden buttons are a convenience only.

| Action | Admin / receptionist | Doctor |
| --- | --- | --- |
| See contacts | All | Only people who booked or visited them |
| Payment totals and unpaid flags | ✓ | – |
| Mark **Came** / **No-show** on a booking | ✓ | Their own appointments |
| Set a lead's stage (New lead / Not booked), owner, tags, details | ✓ | – |
| Set the next follow-up date, add notes and tasks | ✓ | ✓ |
| Add a contact, bulk actions, merge, delete, CSV import and export | ✓ | – |
| Email people, manage templates, saved segments | ✓ | – |
| See emails in a contact's history | ✓ | – |
| See reviews in a contact's history | All | Only reviews of themselves |
| Reports | ✓ | – |

Receptionists need `crm` in their allowed sections, and the CRM tab can be switched off per role under role permissions. A doctor's history hides other doctors' bookings and visits and shows a one-line "hidden" note in their place.

## Where contacts come from

Contacts are created and updated automatically:

- **Bookings**: created, paid, rescheduled, checked in, completed, cancelled, refund requested or processed.
- **Patient accounts**: when a patient registers or staff add one.
- **Service requests**: when a request is submitted.
- **Check-ins**: when an encounter is opened.

The list's **Source** column (and the **All sources** filter) shows how each person came to the clinic, and under it who made their first booking: "Added by the patient", "Added by admin · name", "Added by receptionist · name" or "Added by Dr. name". A new person whose first booking was made by staff gets the source **Booked by clinic staff** rather than **Online booking**. Walk-ins checked in without a booking get **Walk-in**. People already in the CRM keep their source; the "added by" line shows for them once they're re-checked.

The first time someone opens the CRM, existing patients, appointments and service requests are imported in batches. A progress line shows while this runs, and the import resumes if the page is closed part-way.

### Matching people

- A patient account always has its own contact.
- A guest booking joins an existing contact only when the **name matches and** the phone or email matches. Family members who share one phone number therefore stay separate.
- Phone numbers are compared without the country code or leading zero (`0300…`, `+92300…` and `0092300…` are the same).
- Likely duplicates appear in the side panel under **Possible duplicates**, where staff can merge them. Two patient accounts can't be merged. A merge keeps all emails, and if either record had unsubscribed, the merged one stays unsubscribed.

### Importing from a CSV file

**Import CSV** (next to Export CSV, staff only) adds people from a spreadsheet, for example a list of walk-in enquiries or contacts from another system. Code: `includes/class-crm-import.php`.

1. **Choose the file.** Save the spreadsheet as "CSV UTF-8". Up to 5,000 rows and 5 MB. Commas, semicolons and tabs all work as separators, and older Excel CSV files (not UTF-8) are read correctly too. **Download a sample CSV** shows the layout. The CRM's own **Export CSV** file can be imported back.
2. **Match the columns.** Columns are matched by their names, e.g. "Mobile" → Phone, "Notes" → Note. Change any match, or choose "Don't import". Name, and Phone or Email, are needed.
3. **Options.**
   - The source to use for rows that don't have one.
   - A tag for everyone imported, e.g. "Imported 27 Oct 2026", so the import can be found later.
   - What to do with people already in the CRM:
     - **Skip them** (the default).
     - **Update them**: use the file's source, stage, owner and follow-up, and add its tags and note. Name, phone and email are never changed by an import. Only the lead stages (New lead, Not booked) are taken from a file; the others come from bookings. Old names from earlier exports still work ("Lost" → Not booked).
4. **Check the file.** Nothing is saved yet. The check shows how many people will be added, how many are already in the CRM, how many rows can't be imported, and the row number and reason for every problem.
5. **Import.** Rows are saved in batches of 100 with a progress bar. **Show the imported people** filters the list by the import's tag.

| Column | Accepted values |
| --- | --- |
| Name | Required |
| Phone, Email | At least one. Phone numbers in any format (`0300…`, `+92 300…`). An invalid email stops that row. |
| Source, Stage | The CRM's names ("Phone call", "New lead") or their short codes (`phone`, `new`), in any case. Anything else gets the default source / New lead, with a note. |
| Owner | A staff member's name or email. Anyone else is left unassigned, with a note. |
| Tags | Separated by commas or semicolons |
| Next follow-up | `2026-11-05`, `05/11/2026` (day first), `5-11-2026` or `5 Nov 2026` |
| Note | Added as a note on the person |

"Already in the CRM" uses the same rule as everywhere else: same name **and** same phone or email, so family members sharing a phone stay separate. A person listed twice in the file is added once. Importing the same file again adds nobody. Each imported person's history says which file they came from.

### Editing and deleting from the list

The **Actions** column (staff only) has two buttons on every row. It stays pinned to the right when the table is wider than the screen.

- **Edit** (pencil) opens a dialog with the same fields as the side panel's Details: name, phone, email, source, stage (leads only, with the reason when Not booked), owner, tags and next follow-up. For someone with a patient account, name, phone and email come from the account and can't be changed here.
- **Delete** (bin) removes a contact together with their CRM notes, tasks and history, after a confirmation. It works only for people with **no patient account and no bookings**, for example a lead added by hand, an enquiry that went nowhere or a test entry. Anyone with an account or a booking would be recreated the next time their booking changes, so for them the button is faded and explains why when clicked: mark them **Not booked** instead, or merge duplicates. Service requests a deleted lead made stay in Service Requests, and emails already sent stay in their group email's results.

## Stages

| Stage | When |
| --- | --- |
| **New lead** | No booking yet, first heard of within the last 3 days |
| **Booked** | Has a booking still to come (or started less than 3 hours ago) |
| **Not booked** | Staff clicked **Not booked**, or 3 days passed with no booking |
| **Converted** | Their latest booking was checked in, completed by the doctor, or marked **Came** |
| **Not converted** | Their latest booking is more than 3 hours past its start with no check-in and no mark |
| **No-show** | A doctor, receptionist or admin marked their latest booking **No-show** |

- **The latest booking decides.** An old missed booking never marks someone who has visited since. Cancelled bookings don't count. A walk-in visit after their latest booking makes them Converted.
- **Nothing is called a no-show automatically.** "Not converted" only says no check-in was recorded. A person marks No-show, from the CRM row, the side panel, or the appointment's **More** menu on the Appointments list (admin and doctor dashboards). It can be marked once the appointment time has started, and not if the patient was checked in.
- A no-show appointment is skipped by the hourly auto-complete and gets no "How was your appointment?" email. The appointment's own status isn't changed.
- **Came** records a visit nobody checked in (the patient was seen, the check-in was skipped). Either mark can be undone with **Undo**, and every mark is noted in the person's history with who made it.
- Staff set only the lead stages by hand: **Not booked** (with an optional reason) and **Back to New lead**. The other stages follow the bookings, so the Stage field only shows for people without a booking. A new booking always moves someone to Booked.
- Stages that depend on the clock (a lead's 3 days, a booking's time passing) are re-checked every hour with the appointments' auto-complete.
- Each stage tab has a one-line description. It shows under the tabs for the chosen stage, and as a tooltip on each tab.

### Moving to these stages (once, admins)

Older contacts keep their previous stage (Contacted, Intake, Pending, Patient, Lost) until an admin updates them. Until then they're read as the nearest new stage (Contacted/Intake/Pending → New lead, Patient → Converted, Lost → Not booked), but someone may show Booked after their appointment has passed.

Admins see **Update everyone to the new stages** at the top of the CRM:

1. **Preview the update** checks everyone and lists how many would move from which stage to which. Nothing is saved.
2. **Update N people** re-checks everyone in batches and saves their stages. Each move is noted in the person's history. Notes, tasks and bookings aren't touched.

The hourly re-check starts only after this update. Option: `dak_crm_stages_2`. Code: `Crm::pipeline_stage()`, `includes/class-appointment-outcome.php`.

## Saved views and segments

The tabs are **All** and the six stages, each with a count. (The old Follow-ups due, Unpaid bookings and Inactive patients tabs are gone: follow-ups are on the calendar and the follow-up sort, unpaid online bookings are tagged on the person's row, and "last visit" under More filters finds patients who haven't been back. A saved segment made on one of those tabs opens on All.)

**Simple screen.** Search (name, phone, email) and, for staff, doctor. The table shows name, stage (with the booking or lead line under it), doctor / service and **Next step**: the one-click buttons (**Not booked** for a new lead; **Came** and **No-show** once a booking's time has started; **Undo** after a mark). **More tools** (remembered per browser) adds source, last activity, follow-up, owner and tags columns, row checkboxes for bulk actions, Import / Export CSV, the Doctors chip and the layouts. Turning it off clears the filters the simple screen can't show.

**Filter bar (More tools).** Search, doctor and source, plus sorting on the right. **More filters** opens owner, tag, date added and **last visit date**, and saved segments; its badge counts how many of those are in use. Every filter in use shows as a chip under the bar: click a chip's × to remove it, or **Clear all**.

**Saved segments** store a view together with its filters under a name (e.g. "Diabetic patients, no visit in 6 months"). Under **More filters**, use **Save current filters** and pick a saved segment from the list. Segments are shared by all staff, and there can be up to 50. A segment is re-applied each time it's chosen, so it always shows who matches today.

## List, Calendar and Timeline

With **More tools** on, the switch next to the saved views shows the same people (same view and filters) in three ways. Each browser remembers the last one used.

- **List**: the table, with bulk actions.
- **Calendar**: a month (Monday first) of follow-up dates, tasks due, next appointments, last visits and when people were added. The coloured buttons above it switch each kind on or off; "New contacts" starts off. Up to three items show per day; **+N more** or clicking a day lists everything for that day on the right (below on phones, where days show coloured dots). Overdue follow-ups and tasks are red, finished tasks are crossed out. Click any item to open the person. **Drag a follow-up to another day** to move it, which saves straight away. Up to 400 of each kind are shown per month; a notice says when there are more.
- **Timeline**: one row per person on the current page (25 per page). The bar runs from when they were added to today, or to their latest planned date. The darker end is the time in their current stage. Markers: ◆ visits, ● next appointment, ● follow-up, ■ tasks (green when done, red when overdue). Choose 1 month, 3 months, 6 months or 1 year, and move earlier or later with the arrows. Click a bar or marker to open the person.

Doctors get the same three layouts for their own patients. Their calendar and timeline leave out appointments and visits, because those can be with other doctors.

## Email

### Two kinds of email

| Kind | For | Who gets it |
| --- | --- | --- |
| **Care message** | Their own visits, bookings or follow-up care, e.g. a review-visit reminder or "your report is ready" | Everyone with an email address |
| **Offers & news** | Health camps, new services, offers, clinic news | Only people who haven't unsubscribed. Every email has an unsubscribe link. |

Choose the kind honestly: a care message goes even to people who unsubscribed from offers, so it must not be used for promotions.

### Unsubscribing

- Every offers & news email has an **Unsubscribe** link and `List-Unsubscribe` headers, so mail apps can show their own one-click unsubscribe button.
- Opening the link shows a confirmation page. A person is unsubscribed only when they press the button (or their mail app's one-click unsubscribe does it), so mail scanners that open links can't unsubscribe anyone by accident. The page shows their address masked (`s***@example.com`).
- Unsubscribing also turns off **announcement emails** on their patient account, if they have one. The CRM follows the account setting too: a patient who turns announcements off in their dashboard settings gets no offers & news. This is the same opt-out rule the site already used for its announcement emails.
- Unsubscribing applies to the **email address**. If any record with that address has unsubscribed, nobody at that address gets offers & news.
- Staff can mark someone as not wanting offers & news from the side panel (e.g. they asked at reception). Staff can allow them again only if the person asked. Staff can't change the patient's own account setting.
- Care messages still reach people who unsubscribed.

### Emailing a group

1. On **People**, choose a view, filters or saved segment, or tick people in the table.
2. Click **Email these N people** (above the table) or **Email selected** (in the bulk bar).
3. Pick the kind of email, start from a template if you like, and write the subject and message. A greeting ("Hi Sara,") is added automatically.
4. The panel shows how many people will get it and who is skipped: no email address, unsubscribed, or sharing an address with someone else on the list (each address gets one copy).
5. Use **Preview** to see it as one recipient will, and **Send a test to me** to get a copy in your own inbox. The test isn't logged, and its unsubscribe link goes nowhere.
6. **Send** asks for confirmation, then shows progress.

Emails go out in batches of 10 while the CRM is open. If the page is closed, a background job sends 25 a minute until the rest are done. Everything is recorded, one row per person, including who was skipped and why.

The **Emails** tab lists every group email with its result (sent, failed, skipped, waiting, stopped). Opening one shows the message and every recipient. From there you can:

- **Send the rest now**, if it's still sending;
- **Stop sending** (people not yet emailed won't get it; sent emails can't be called back);
- **Try the failed ones again**.

A group email can go to at most 5,000 people at once.

### Emailing one person

In the side panel, **Email → Write an email** sends one email straight away. It appears in their history with the full message. You can't send offers & news to someone who unsubscribed.

### Templates

**Emails → Templates** holds reusable wording. Three care templates are added the first time the tab is opened: review visit reminder, missed appointment and unpaid booking. They match the saved views and can be edited or archived like any other template. Templates are archived, never deleted, so past emails still make sense.

Merge fields work in the subject, heading and message:

| Field | Becomes |
| --- | --- |
| `{first_name}` | First name ("Mr." / "Dr." etc. removed) |
| `{name}` | Full name |
| `{last_visit}` | e.g. 23 September 2026 |
| `{next_appointment}` | e.g. Thursday 30 October, 10:30 am |
| `{clinic_name}` | The clinic name from the footer settings |

An unknown field (e.g. a typo like `{first_nam}`) is refused when saving or sending. An empty field (e.g. no next appointment) is left out.

### History

A contact's history shows:

- every email sent from the CRM: the kind, who sent it, the group email it was part of, and for one-off emails the full message;
- the other emails the site sends them, such as booking confirmations, reminders and receipts. These are matched by email address and logged by **subject only**.

Doctors don't see emails.

### Sending reliability

- Each email is claimed before it's sent, so the open page and the background job can never send the same email twice.
- If a send is interrupted (for example the server times out), that email is marked **failed** after 15 minutes, with a note that it may or may not have arrived. It's never resent on its own; staff decide whether to try again.
- An email the mail server refuses is marked **failed** and can be retried from the group email's page.

Deliverability depends on the site's mail setup (Settings → Email Notifications sets the From name and address). Sending to large groups through a shared host's mail function can be throttled or land in spam, so a proper SMTP or transactional mail service is recommended before using group emails at scale.

## Patient feedback

Patients rate their doctor (1–5 stars, with an optional comment) on the doctor's profile page, or from the "How was your appointment?" email sent after a completed visit. Those are the same public reviews the site already had; the CRM now uses them too:

- Every review appears in the patient's **history**, marked "Review". A changed review shows its latest rating.
- A rating of **2 stars or fewer** creates a task, "Call back: rated Dr. … 2 of 5". It is due the same day and assigned to the contact's owner, or left unassigned if they have none. It appears in **Tasks** and in the reports.
- While that call-back task is open, changing the review doesn't create another one. After the task is closed, a new low rating creates a new task.
- Doctors see reviews of themselves in their patients' histories, but not reviews of other doctors.

Only patients with an account can leave reviews; that's how the review system already worked.

## Reports

**CRM → Reports** (staff only). Choose a period: last 7, 30 or 90 days, this month, last month, this year, or your own dates (up to two years). Every number is worked out on the spot from existing records. The only extra things recorded are Call / WhatsApp taps and the days a patient opens the portal (see below).

| Section | What it shows |
| --- | --- |
| Headline KPIs | New leads (a week, and the change from the period before), top source, time to first reach-out, time to first booking, time to conversion, high-priority clients |
| New leads over time | People first heard from, per week (or month) |
| Reaching out to new leads | How many were reached, within an hour or a day, the typical wait, and how they were first reached: phone call, WhatsApp, email, follow-up task, in person |
| Time to booking and conversion | How many booked and converted, and the typical time to each; converted by check-in or by payment |
| High-priority clients | Everyone who is high priority now, best first, with the reasons |
| Patients who visited | New vs returning patients per week (per month for periods over about 3 months), as a chart and a table |
| Leads and conversion | People first seen in the period: how many booked, converted (visited) and didn't book, by source, plus the most common reasons given for Not booked |
| By doctor | Appointments dated in the period: converted, not converted, no-shows, no-show rate, cancelled, still to come, and average rating |
| Revenue | Money collected in the period, per paying patient, and how much came from new patients |
| Follow-up tasks | Tasks due in the period: done on time, done late, couldn't reach, cancelled, overdue, by person |
| Emails | Group emails, emails sent, failed and skipped, and unsubscribes |
| Patient feedback | Number of reviews, average, star breakdown, how many review emails were answered, and every low rating with the state of its call-back |

How the numbers are counted:

- **New patient**: their first-ever visit was in the period. **Returning**: they visited in the period and had visited before it.
- A **visit** is a check-in, an appointment marked Checked in or Completed by the doctor, or one marked **Came**. Appointments the system auto-completes don't count, because the patient may not have come.
- **No-show**: marked by a person. **Not converted**: more than 3 hours past the start, not cancelled, no visit, not marked. The no-show rate is no-shows ÷ (visits + not converted + no-shows). Appointments still to come are left out.
- **Leads** are people the clinic first heard of in the period, whether by booking, request, registration or being added by hand. "Booked" means they have a booking at any time since. The funnel describes these people as they are today.
- **Revenue** comes from the same ledger as Earnings and Billing, for the same dates, with refunds already taken off. It includes bills raised during visits, including walk-ins. Money that can't be matched to a CRM contact is counted in the total but not in "per patient", and the report says how much.
- **Review emails answered**: review-request emails sent in the period whose link was used to leave a review.
- **KPI times** are medians (the middle value) for the leads first heard from in the period.
- **First reach-out** is the earliest of these: a call or WhatsApp started from the CRM (a tap on the phone number or **WhatsApp** in the list or side panel; two taps within 10 minutes count once), a personal CRM email, or a follow-up task marked done or "couldn't reach". If the person phoned, messaged on WhatsApp or walked in, the reach-out is the moment they were added. Calls made from a desk phone without tapping in the CRM can't be seen, so log them as a task.
- **Time to first booking**: from when the clinic first heard of them to when their first appointment was booked (zero for people who booked online themselves).
- **Time to conversion**: from first heard of to their first check-in (or **Came**) or their first payment, whichever came first, in days.
- **High priority** means at least 2 of these: paid PKR 15,000 or more in total; nothing owed for visits; 3 or more visits, the last within 12 months; 3 or more follow-ups (tasks done or tried, calls, WhatsApp); signed in to the portal on 4 or more of the last 30 days. 2 or more no-shows take one reason away. These people get a **★ High priority** tag in the list, with the reasons in the side panel. It is updated whenever something changes for the person (a booking, payment, visit, task, call or portal visit). The numbers can be changed with the `doctor_ak_crm_priority_rules` filter.
- **Portal visits** are counted once a day, only for signed-in patients. Website visitors who aren't signed in can't be linked to a person.

The first time the CRM is opened after this update, it re-checks every contact once to fill in their first visit and the date the clinic first heard from them. The import had given older records the import date. A progress line shows while this runs; until it finishes, the report says some numbers may be low.

## Notes on the numbers

- **Visits** counts check-ins and completed appointments.
- **Total paid** is paid appointments minus processed refunds. Bills raised inside an encounter for walk-ins aren't included yet.
- CSV export escapes cells that start with `=`, `+`, `-` or `@` so spreadsheets don't run them as formulas.

## Not built yet

- WhatsApp or SMS.
- Feedback from guests without an account (the review system needs an account).
- Filtering or reporting by city or age (contacts don't store these yet).
- Downloading reports as a file.
