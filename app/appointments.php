<?php
declare(strict_types=1);

const APPT_SQL = 'SELECT a.*, p.name AS patient, p.phone, p.age, p.gender, p.consent,
    d.name AS doctor, d.department_id, d.phone AS doctor_phone, d.followup_days, dep.name AS department
    FROM appointments a
    JOIN patients p ON p.id = a.patient_id
    JOIN doctors d ON d.id = a.doctor_id
    JOIN departments dep ON dep.id = d.department_id ';

/** Which status changes are allowed. */
const TRANSITIONS = [
    'Booked'     => ['Confirmed', 'Arrived', 'No-show', 'Cancelled'],
    'Confirmed'  => ['Arrived', 'No-show', 'Cancelled'],
    'Arrived'    => ['In consult', 'No-show', 'Cancelled'],
    'In consult' => ['Done'],
    'No-show'    => ['Arrived'],
    'Done'       => [],
    'Cancelled'  => [],
];

function appointment(int $id): ?array { return row(APPT_SQL . 'WHERE a.id = ?', [$id]); }

function appointment_by_key(string $key): ?array
{
    return preg_match('/^[0-9a-f]{32}$/', $key) ? row(APPT_SQL . 'WHERE a.manage_key = ?', [$key]) : null;
}

/** Patients still to be seen before this one, or null if they have not arrived today. */
function patients_ahead(array $a, DateTimeImmutable $now): ?int
{
    $today = $now->format('Y-m-d');
    if ($a['status'] !== 'Arrived' || $a['appt_date'] !== $today) return null;
    return (int) val("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appt_date = ? AND (status = 'In consult' OR (status = 'Arrived' AND (appt_time, token_no) < (?, ?)))",
        [$a['doctor_id'], $today, $a['appt_time'], $a['token_no']]);
}

// ---------- appointments booked on this phone or computer ----------
const MINE_COOKIE = 'hauto_mine';

/** Keep the keys of the last few bookings in this browser. No key clears the list. */
function remember_appointment(string $key = ''): void
{
    $old = is_string($_COOKIE[MINE_COOKIE] ?? null) ? explode('.', $_COOKIE[MINE_COOKIE]) : [];
    $keys = $key === '' ? [] : array_slice(array_unique([$key, ...$old]), 0, 6);
    setcookie(MINE_COOKIE, implode('.', $keys), [
        'expires' => $keys ? time() + 30 * 86400 : 1, 'path' => base_path() . '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
}

/** Upcoming appointments booked in this browser, soonest first. */
function my_appointments(DateTimeImmutable $now): array
{
    $raw = $_COOKIE[MINE_COOKIE] ?? '';
    $keys = is_string($raw) ? array_slice(array_unique(explode('.', $raw)), 0, 6) : [];
    $mine = array_filter(array_map('appointment_by_key', $keys), fn($a) => $a && $a['appt_date'] >= $now->format('Y-m-d')
        && in_array($a['status'], ['Booked', 'Confirmed', 'Arrived', 'In consult'], true));
    usort($mine, fn($a, $b) => [$a['appt_date'], $a['appt_time']] <=> [$b['appt_date'], $b['appt_time']]);
    return $mine;
}

/** Take the doctor's row lock. Everything that hands out slots or tokens does this first, so nobody double-books. */
function lock_doctor(int $id): array
{
    q('SELECT id FROM doctors WHERE id = ? FOR UPDATE', [$id]);
    return doctor($id) ?? throw new UserError('This doctor is not available for booking.');
}

function next_token(array $doctor, string $date): array
{
    // Highest token + 1, not a count: a count would reissue a token after a reschedule.
    $n = 1 + (int) val('SELECT MAX(token_no) FROM appointments WHERE doctor_id = ? AND appt_date = ?', [$doctor['id'], $date]);
    return [$n, sprintf('%s-%02d', $doctor['token_prefix'], $n)];
}

function check_bookable(array $doctor, string $date, string $time, DateTimeImmutable $now, int $lead, int $ignoreAppt = 0): void
{
    $last = $now->modify('+' . (int) setting('book_days_ahead', '7') . ' day')->format('Y-m-d');
    // Staff may book follow-ups further ahead than the public window.
    if (!valid_date($date) || $date < $now->format('Y-m-d') || ($lead > 0 && $date > $last)) {
        throw new UserError('Please choose a date from the list.');
    }
    if (!in_array($time, free_slots($doctor, $date, $now, $lead, $ignoreAppt), true)) {
        throw new UserError('That slot has just been taken. Please choose another one.');
    }
}

function save_patient(array $in, DateTimeImmutable $now): int
{
    $name = trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? '')));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) throw new UserError('Please enter the patient name.');
    $phone = clean_phone($in['phone'] ?? '');
    $age = ($in['age'] ?? '') === '' ? null : filter_var($in['age'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 120]]);
    if ($age === false) throw new UserError('Please enter a valid age.');
    $gender = in_array($in['gender'] ?? '', ['Male', 'Female', 'Other'], true) ? $in['gender'] : null;
    $consent = !empty($in['consent']) ? 1 : 0;
    $ts = sql_time($now);
    // An existing patient keeps their details; blanks are filled in and consent can be added.
    q('INSERT INTO patients (phone, name, age, gender, consent, consent_at, created_at) VALUES (?,?,?,?,?,?,?)
       ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), age = COALESCE(age, VALUES(age)), gender = COALESCE(gender, VALUES(gender)),
       consent_at = COALESCE(consent_at, VALUES(consent_at)), consent = GREATEST(consent, VALUES(consent))',
        [$phone, $name, $age, $gender, $consent, $consent ? $ts : null, $ts]);
    return (int) db()->lastInsertId();
}

function insert_appointment(int $patientId, array $doctor, string $date, string $time, string $status, string $source, string $reason, DateTimeImmutable $now): array
{
    if (val("SELECT 1 FROM appointments WHERE patient_id = ? AND doctor_id = ? AND appt_date = ?
             AND status IN ('Booked','Confirmed','Arrived','In consult') LIMIT 1", [$patientId, $doctor['id'], $date])) {
        throw new UserError('This patient already has an appointment with this doctor on that day.');
    }
    [$no, $token] = next_token($doctor, $date);
    $ts = sql_time($now);
    q('INSERT INTO appointments (patient_id, doctor_id, appt_date, appt_time, token_no, token, status, source, reason, booked_at, arrived_at, manage_key, created_at)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$patientId, $doctor['id'], $date, $time, $no, $token, $status, $source, mb_substr(trim($reason), 0, 150), $ts,
         $status === 'Arrived' ? $ts : null, bin2hex(random_bytes(16)), $ts]);
    return appointment((int) db()->lastInsertId());
}

/** Book a slot. $source is Online for the public page, Phone for reception. */
function book(array $in, string $source, ?DateTimeImmutable $now = null): array
{
    $now ??= now();
    $public = $source === 'Online';
    if ($public && empty($in['consent'])) throw new UserError('Please agree to receive appointment messages.');
    return transaction(function () use ($in, $source, $now, $public) {
        $doctor = lock_doctor((int) ($in['doctor_id'] ?? 0));
        check_bookable($doctor, (string) $in['date'], (string) $in['time'], $now, $public ? 30 : 0);
        if ($public) {
            $open = val("SELECT COUNT(*) FROM appointments a JOIN patients p ON p.id = a.patient_id
                         WHERE p.phone = ? AND a.appt_date >= ? AND a.status IN ('Booked','Confirmed')",
                [clean_phone($in['phone'] ?? ''), $now->format('Y-m-d')]);
            if ($open >= 6) throw new UserError('This number already has several upcoming appointments. Please call the clinic.');
        }
        $a = insert_appointment(save_patient($in, $now), $doctor, $in['date'], $in['time'], 'Booked', $source, (string) ($in['reason'] ?? ''), $now);
        message_patient('appt_confirmed', $a, null, [], $now);
        return $a;
    });
}

/** A patient standing at the desk: next free slot today, or squeezed in at the current time. */
function walk_in(array $in, ?DateTimeImmutable $now = null): array
{
    $now ??= now();
    return transaction(function () use ($in, $now) {
        $doctor = lock_doctor((int) ($in['doctor_id'] ?? 0));
        $today = $now->format('Y-m-d');
        if (on_leave((int) $doctor['id'], $today)) throw new UserError($doctor['name'] . ' is on leave today.');
        $time = free_slots($doctor, $today, $now, 0)[0] ?? $now->format('H:i');
        return insert_appointment(save_patient($in, $now), $doctor, $today, $time, 'Arrived', 'Walk-in', (string) ($in['reason'] ?? ''), $now);
    });
}

function reschedule(int $id, int $doctorId, string $date, string $time, ?DateTimeImmutable $now = null, int $lead = 30): array
{
    $now ??= now();
    return transaction(function () use ($id, $doctorId, $date, $time, $now, $lead) {
        $doctor = lock_doctor($doctorId);
        $old = lock_open_appointment($id, $now);
        check_bookable($doctor, $date, $time, $now, $lead, $id);
        if (val("SELECT 1 FROM appointments WHERE patient_id = ? AND doctor_id = ? AND appt_date = ? AND id <> ?
                 AND status IN ('Booked','Confirmed','Arrived','In consult') LIMIT 1", [$old['patient_id'], $doctorId, $date, $id])) {
            throw new UserError('This patient already has an appointment with this doctor on that day.');
        }
        [$no, $token] = next_token($doctor, $date);
        q("UPDATE appointments SET doctor_id = ?, appt_date = ?, appt_time = ?, token_no = ?, token = ?, status = 'Booked',
           is_late = 0, confirmed_at = NULL, booked_at = ?, reschedules = LEAST(reschedules + 1, 255) WHERE id = ?",
            [$doctorId, $date, $time, $no, $token, sql_time($now), $id]);
        expire_messages($id);
        $a = appointment($id);
        message_patient('appt_confirmed', $a, null, [], $now);
        offer_waitlist($old, $now);
        return $a;
    });
}

/** Lock an appointment the patient can still change. */
function lock_open_appointment(int $id, DateTimeImmutable $now): array
{
    q('SELECT id FROM appointments WHERE id = ? FOR UPDATE', [$id]);
    $a = appointment($id);
    if (!$a || !in_array($a['status'], ['Booked', 'Confirmed'], true) || $a['appt_date'] < $now->format('Y-m-d')) {
        throw new UserError('This appointment can no longer be changed. Please call the clinic.');
    }
    return $a;
}

function set_status(int $id, string $new, array $o = [], ?DateTimeImmutable $now = null): array
{
    $now ??= now();
    $doctorId = (int) val('SELECT doctor_id FROM appointments WHERE id = ?', [$id]);
    return transaction(function () use ($id, $new, $o, $now, $doctorId) {
        q('SELECT id FROM doctors WHERE id = ? FOR UPDATE', [$doctorId]);
        q('SELECT id FROM appointments WHERE id = ? FOR UPDATE', [$id]);
        $a = appointment($id) ?? throw new UserError('Appointment not found.');
        if (!in_array($new, TRANSITIONS[$a['status']], true)) {
            throw new UserError("This appointment is already {$a['status']}. Refresh to see the latest list.");
        }
        $today = $now->format('Y-m-d');
        $ts = sql_time($now);
        $set = ['status' => $new];

        if (in_array($new, ['Arrived', 'In consult'], true) && $a['appt_date'] !== $today) {
            throw new UserError('Only today\'s appointments can be checked in.');
        }
        if ($new === 'Confirmed') $set['confirmed_at'] = $ts;
        if ($new === 'Arrived') $set['arrived_at'] = $ts;
        if ($new === 'In consult') {
            $busy = row("SELECT token FROM appointments WHERE doctor_id = ? AND appt_date = ? AND status = 'In consult'", [$doctorId, $today]);
            if ($busy) throw new UserError("{$a['doctor']} is still with token {$busy['token']}. Mark it Done first.");
            $set['consult_at'] = $ts;
        }
        if ($new === 'No-show' && $now->getTimestamp() < strtotime("{$a['appt_date']} {$a['appt_time']}") + 1800) {
            throw new UserError('No-show can be marked 30 minutes after the slot time.');
        }
        if ($new === 'Done') {
            $set['done_at'] = $ts;
            $f = (string) ($o['followup_date'] ?? '');
            if ($f !== '') {
                if (!valid_date($f) || $f <= $today) throw new UserError('The follow-up date must be after today.');
                $set['followup_date'] = $f;
            }
        }
        $cols = implode(', ', array_map(fn($c) => "$c = ?", array_keys($set)));
        q("UPDATE appointments SET $cols WHERE id = ?", [...array_values($set), $id]);

        if ($new === 'Done') request_feedback($a, $now);
        if ($new === 'Cancelled') {
            expire_messages($id);
            if ("{$a['appt_date']} {$a['appt_time']}" > $ts) {
                message_patient('appt_cancelled', $a, null, [], $now);
                offer_waitlist($a, $now);
            }
        }
        return appointment($id);
    });
}

/** Tell everyone waiting for that doctor and day that a slot opened. First to book gets it. */
function offer_waitlist(array $freed, DateTimeImmutable $now): void
{
    $doctor = doctor((int) $freed['doctor_id']);
    $slot = substr($freed['appt_time'], 0, 5);
    if (!$doctor || !in_array($slot, free_slots($doctor, $freed['appt_date'], $now), true)) return;
    $waiting = rows('SELECT * FROM waitlist WHERE doctor_id = ? AND wait_date = ? AND notified_at IS NULL ORDER BY id', [$doctor['id'], $freed['appt_date']]);
    foreach ($waiting as $w) {
        queue_message('slot_freed', $w['phone'], [
            'doctor' => $doctor['name'], 'date' => fmt_date($freed['appt_date']),
            'link' => full_url("index.php?doctor={$doctor['id']}&date={$freed['appt_date']}"),
        ], ['now' => $now]);
        q('UPDATE waitlist SET notified_at = ? WHERE id = ?', [sql_time($now), $w['id']]);
    }
}

function join_waitlist(array $in, ?DateTimeImmutable $now = null): void
{
    $now ??= now();
    $doctor = doctor((int) ($in['doctor_id'] ?? 0)) ?? throw new UserError('Please choose a doctor.');
    $date = (string) ($in['date'] ?? '');
    if (!in_array($date, array_column(open_dates($doctor, $now), 'date'), true)) throw new UserError('Please choose a date from the list.');
    if (empty($in['consent'])) throw new UserError('Please agree to receive appointment messages.');
    $name = trim((string) ($in['name'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) throw new UserError('Please enter the patient name.');
    q('INSERT INTO waitlist (doctor_id, wait_date, name, phone, created_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE notified_at = NULL',
        [$doctor['id'], $date, $name, clean_phone($in['phone'] ?? ''), sql_time($now)]);
}

/** Add leave and tell everyone already booked in that period. Returns how many were booked. */
function add_leave(int $doctorId, string $from, string $to, string $note, ?DateTimeImmutable $now = null): int
{
    $now ??= now();
    if (!valid_date($from) || !valid_date($to) || $to < $from) throw new UserError('Please enter a valid date range.');
    if ($to < $now->format('Y-m-d')) throw new UserError('That leave is already over.');
    return transaction(function () use ($doctorId, $from, $to, $note, $now) {
        lock_doctor($doctorId);
        q('INSERT INTO leaves (doctor_id, date_from, date_to, note) VALUES (?,?,?,?)', [$doctorId, $from, $to, mb_substr($note, 0, 200)]);
        $booked = rows(APPT_SQL . "WHERE a.doctor_id = ? AND a.appt_date BETWEEN ? AND ? AND a.appt_date >= ? AND a.status IN ('Booked','Confirmed')",
            [$doctorId, $from, $to, $now->format('Y-m-d')]);
        foreach ($booked as $a) {
            expire_messages((int) $a['id']);
            message_patient('doctor_leave', $a, null, [], $now);
        }
        return count($booked);
    });
}

/** Done visits whose follow-up is due by $until and not booked yet. */
function followups_due(string $until): array
{
    return rows(APPT_SQL . "WHERE a.status = 'Done' AND a.followup_closed = 0 AND a.followup_date <= ?
        AND NOT EXISTS (SELECT 1 FROM appointments b WHERE b.patient_id = a.patient_id AND b.doctor_id = a.doctor_id
            AND b.appt_date > a.appt_date AND b.status NOT IN ('Cancelled','No-show'))
        ORDER BY a.followup_date", [$until]);
}
