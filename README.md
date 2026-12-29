# hospital-automation: clinic and hospital appointments

Online booking with live slots and tokens, reminders, a reception queue, follow-ups, feedback, multiple doctors and owner reports.
Built with PHP 8.2, MySQL/MariaDB, Bootstrap 5 and plain JavaScript. No Composer or npm needed.

## Set up

1. Start Apache and MySQL in XAMPP.
2. Run `C:\xampp\php\php.exe database\install.php`. It creates the `hospital_automation` database with sample doctors and prints an admin password.
3. Open `http://localhost/hospital-automation` (patients) or `http://localhost/hospital-automation/admin/login.php` (staff).
4. In Settings, enter the clinic name, address, reception and owner numbers. In Doctors, replace the sample doctors.

To change the database login or web address, copy `app/config.local.example.php` to `app/config.local.php`.
**Set `base_url` to your public address before sending messages**, or the links in them will only open on this computer.

## Reminders

After booking online, patients return to the home page, which lists their upcoming appointments under "Your appointments". The list is kept by a cookie on that device for 30 days.
Patients get a reminder 24 hours and 30 minutes before the appointment, and a feedback request as soon as the visit is marked Done.

While a staff member has the Queue page or the Dashboard open, it prepares reminders, follow-ups, each doctor's daily count and the Monday report.
To prepare them even when no one is logged in (needed once the WhatsApp API sends them), run `cron/run.php` every 5 minutes:

    schtasks /Create /TN "hospital-automation" /SC MINUTE /MO 5 /TR "C:\xampp\php\php.exe C:\xampp\htdocs\hospital-automation\cron\run.php"

It is safe to run more often; nothing is queued twice. Messages wait on the Messages page, where reception opens each one in WhatsApp and sends it.

## Tests

    C:\xampp\php\php.exe tests\run.php

Uses a separate `hospital_automation_test` database, which is deleted and rebuilt every run.

## Where things are

| Path | What |
|---|---|
| `index.php`, `manage.php`, `feedback.php` | Patient pages |
| `admin/` | Staff pages. Dashboard, Doctors, Leave, Reports, Staff and Settings are admin only |
| `api/` | JSON used by the pages |
| `app/slots.php`, `app/appointments.php` | Slots, booking, tokens, status changes |
| `app/messages.php` | Every message text, and the outbox |
| `app/dashboard.php`, `app/reports.php` | Numbers on the Dashboard and Reports pages |
| `assets/js/charts.js` | The dashboard charts |
| `app/jobs.php` | Timed work |
| `database/` | Schema, sample data, installer |

## Next phase: WhatsApp API

Every message is already a row in `messages`, with its template name and parameters (JSON).
To connect Meta's Cloud API: get the templates approved, add a sender that posts `pending` rows and sets `sent` or `failed`, and call it at the end of `cron/run.php`.
Mark old pending rows as `expired` first, so a backlog is not sent. Bookings made in chat can call `book()` with a new source.

## Before going live

- Use HTTPS and a MySQL user with a password, not `root`.
- Agree the emergency word list with the doctors.
- Have the clinic's adviser approve the consent wording and how long patient data is kept (DPDP Rules).
- Back up the database daily.
