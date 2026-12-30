<?php
require __DIR__ . '/../app/bootstrap.php';

json_endpoint(function () {
    $action = $_GET['action'] ?? '';
    $now = now();
    $staff = user() !== null && isset($_GET['staff']);
    $lead = $staff ? 0 : 30;

    if ($action === 'dates' || $action === 'slots') {
        $doctor = doctor((int) input('doctor_id')) ?? throw new UserError('Please choose a doctor.');
        if ($action === 'dates') return ['dates' => open_dates($doctor, $now, $lead)];
        $date = input('date');
        if (!valid_date($date)) throw new UserError('Please choose a date.');
        $mine = input('k') ? appointment_by_key(input('k')) : null;
        return ['slots' => array_map(function ($t) {
            $h = (int) $t;
            return ['time' => $t, 'label' => fmt_time($t), 'part' => $h < 12 ? 'Morning' : ($h < 16 ? 'Afternoon' : 'Evening')];
        }, free_slots($doctor, $date, $now, $lead, (int) ($mine['id'] ?? 0)))];
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new UserError('Unknown request.');
    check_csrf();
    $in = array_map(fn($v) => is_string($v) ? $v : '', $_POST);

    if ($action === 'book') {
        $guard = guard_text($in['reason'] ?? '');
        if ($guard === 'emergency') {
            // No booking: the patient is told to call now, and reception is alerted.
            // A mistyped number must not hide the warning, so reception gets it as typed.
            try { $phone = clean_phone($in['phone'] ?? ''); } catch (UserError) { $phone = mb_substr(trim($in['phone'] ?? ''), 0, 20) ?: 'no number'; }
            queue_message('emergency_alert', setting('reception_phone'),
                ['name' => mb_substr($in['name'] ?? '', 0, 100), 'phone' => $phone],
                ['dedupe' => "em:$phone:" . intdiv(time(), 600)]);
            return ['emergency' => true];
        }
        $a = book($in, 'Online', $now);
        remember_appointment($a['manage_key']);
        flash("Your appointment is booked. Your token is {$a['token']}.");
        if ($guard === 'medical') flash('Medicine and treatment questions can only be answered by the doctor. Please ask at your appointment.', 'info');
        return ['url' => path()]; // the home page lists it under Your appointments
    }
    if ($action === 'waitlist') {
        join_waitlist($in, $now);
        return ['waitlisted' => true];
    }
    if ($action === 'reschedule') {
        $a = appointment_by_key($in['k'] ?? '') ?? throw new UserError('Appointment not found.');
        reschedule((int) $a['id'], (int) ($in['doctor_id'] ?? 0), $in['date'] ?? '', $in['time'] ?? '', $now);
        flash('Your appointment has been moved. Please note the new token.');
        return ['ok' => true];
    }
    throw new UserError('Unknown request.');
});
