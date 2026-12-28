<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/jobs.php';

if (!user()) json_out(['error' => 'Please log in again.'], 401);

json_endpoint(function () {
    $action = $_GET['action'] ?? '';
    $today = date('Y-m-d');

    if ($action === 'today') {
        try {
            run_jobs_if_due(now());
        } catch (Throwable $e) {
            error_log((string) $e); // the queue must keep working even if a reminder fails
        }
        $list = rows(APPT_SQL . "WHERE a.appt_date = ? AND a.status <> 'Cancelled' ORDER BY a.appt_time, a.token_no", [$today]);
        $doctors = rows('SELECT d.id, d.name, d.followup_days, d.department_id, p.name AS department,
                EXISTS(SELECT 1 FROM leaves l WHERE l.doctor_id = d.id AND ? BETWEEN l.date_from AND l.date_to) AS on_leave,
                EXISTS(SELECT 1 FROM schedules s WHERE s.doctor_id = d.id AND s.weekday = ?) AS sits
            FROM doctors d JOIN departments p ON p.id = d.department_id WHERE d.active = 1 ORDER BY p.name, d.name', [$today, date('N')]);
        $alerts = rows("SELECT id, params, created_at FROM messages WHERE template = 'emergency_alert' AND status = 'pending' ORDER BY id DESC LIMIT 10");
        return [
            'appointments' => array_map(fn($a) => [
                'id' => $a['id'], 'token' => $a['token'], 'time' => fmt_time($a['appt_time']), 'doctor_id' => $a['doctor_id'],
                'status' => $a['status'], 'patient' => $a['patient'], 'age' => $a['age'], 'reason' => $a['reason'], 'source' => $a['source'],
                'phone' => substr($a['phone'], -4), // last 4 digits only on the shared screen
                'late' => (bool) $a['is_late'],
                'can_noshow' => time() >= strtotime("$today {$a['appt_time']}") + 1800,
                'waiting' => $a['status'] === 'Arrived' ? intdiv(time() - strtotime($a['arrived_at']), 60) : null,
            ], $list),
            'doctors' => $doctors,
            'alerts' => array_map(fn($m) => json_decode($m['params'], true) + ['id' => $m['id'], 'at' => fmt_time($m['created_at'])], $alerts),
            'messages' => (int) val("SELECT COUNT(*) FROM messages WHERE status = 'pending' AND template <> 'emergency_alert'"),
            'followups' => count(followups_due($today)),
        ];
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new UserError('Unknown request.');
    check_csrf();
    if ($action === 'status') {
        $a = set_status((int) input('id'), input('status'), ['followup_date' => input('followup_date')]);
        return ['status' => $a['status']];
    }
    if ($action === 'dismiss_alert') {
        q("UPDATE messages SET status = 'sent', sent_at = ? WHERE id = ? AND template = 'emergency_alert'", [sql_time(now()), (int) input('id')]);
        return ['ok' => true];
    }
    throw new UserError('Unknown request.');
});
